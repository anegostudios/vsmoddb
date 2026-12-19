<?php

/**
 * @var array|null $user
 * @var object $con
 * @var object $view
 */

if(DB_READONLY) showReadonlyPage();

if (empty($user))   showErrorPage(HTTP_UNAUTHORIZED);
validateUserNotBanned();

require(SRC_ROOT.'/lib/modinfo.php');
require(SRC_ROOT.'/lib/edit-release.php');
require(SRC_ROOT.'/lib/file.php');
require(SRC_ROOT.'/lib/modgrade.php');

$targetMod = null;

// /edit/release/?assetid=32 (edit existing release)
if(!empty($_REQUEST['assetid'])) {
	$release = $con->getRow("
		SELECT a.assetId, a.text, a.numSaved, r.*,
			createdBy.name AS createdByUsername,
			lastEditedBy.name AS lastEditedByUsername,
			rr.reason AS retractionReason,
			lastRetractedBy.roleId IN (?,?) AS retractedByModerator,
			mr.requestId
		FROM modReleases r
		JOIN assets a ON a.assetId = r.assetId
		LEFT JOIN modReleaseRetractions rr ON rr.releaseId = r.releaseId
		LEFT JOIN users createdBy ON createdBy.userId = a.createdbyuserid
		LEFT JOIN users lastEditedBy ON lastEditedBy.userId = a.editedbyuserid
		LEFT JOIN users lastRetractedBy ON lastRetractedBy.userId = rr.lastModifiedBy
		LEFT JOIN moderationRequests mr ON mr.kind = ".MOD_REQUEST_KIND_MANUAL_REVIEW." AND mr.referenceId = r.releaseId
		WHERE r.assetId = ?
		ORDER BY mr.created DESC
	", [ROLE_ADMIN, ROLE_MODERATOR, $_REQUEST['assetid']]);

	if($release) {
		$targetMod = $con->getRow(<<<SQL
			SELECT a.assetId, a.createdByUserId, a.name, m.modId, m.category, m.uploadLimitOverwrite, m.urlAlias
			FROM mods m
			JOIN assets a ON a.assetId = m.assetId
			WHERE m.modId = ?
		SQL, [$release['modId']]);
	}
}
// /edit/release/?modid=32  (add new release)
else if(!empty($_REQUEST['modid'])) {
	$release = [
		'releaseId' => 0,
		'assetId'   => 0,
		'status'    => RELEASE_STATUS_DRAFT,
		'numSaved'  => 0,
		'compatibleGameVersions' => [],
		'retractionReason' => null,
		'identifier' => '',
		'version'    => null,
		'text'       => '',
	];

	$targetMod = $con->getRow(<<<SQL
		SELECT a.assetId, a.createdByUserId, a.name, m.modId, m.category, m.uploadLimitOverwrite, m.urlAlias
		FROM mods m
		JOIN assets a ON a.assetId = m.assetId
		WHERE m.modId = ?
	SQL, [$_REQUEST['modid']]);
}

//NOTE(Rennorb): Do as little work as possible before this permission check, but don't unnecessarily split queries.
if(!$targetMod)   showErrorPage(HTTP_NOT_FOUND, 'Target mod was not found.');
if(!canEditMod($targetMod, $user))   showErrorPage(HTTP_FORBIDDEN);

if($release['releaseId']) {
	$attachedFilesInOrder = $con->getAssoc(<<<SQL
		SELECT f.fileId, f.assetId, f.assetTypeId, f.name, f.created, f.size, f.cdnPath, HEX(f.sha256) AS sha256,
			mpr.modIdentifier, mpr.modVersion, mpr.capabilities, mpr.rawDependencies,
			f.userId, `owner`.name AS ownerName
		FROM files f
		JOIN users `owner` ON `owner`.userId = f.userId
		LEFT JOIN modPeekResults mpr ON mpr.fileId = f.fileId
		WHERE f.assetId = ?
	SQL, [$release['assetId']]);
}
else {
	$attachedFilesInOrder = [];
}

// hovering files
$foldedTypes = implode(',', UPLOAD_LIMITS[ASSETTYPE_RELEASE]['allowedTypes']);
$hoveringFiles = $con->getAssoc(<<<SQL
	SELECT f.fileId, f.assetId, f.name, f.created, f.size, f.cdnPath, HEX(f.sha256) AS sha256,
		mpr.modIdentifier, mpr.modVersion, mpr.capabilities, mpr.errors, mpr.rawDependencies,
		f.userId, `owner`.name AS ownerName
	FROM files f
	JOIN users `owner` ON `owner`.userId = f.userId
	LEFT JOIN modPeekResults mpr ON mpr.fileId = f.fileId
	WHERE f.assetId IS NULL AND f.type IN ($foldedTypes) AND f.userId = ?
SQL, [$user['userId']]);

$mergedFiles = [];
foreach($attachedFilesInOrder as $fileId => &$file) {
	$file['fileId'] = $fileId;
	$file['gameVersionDep'] = findMinCompatibleGameVersion($file['rawDependencies']);
	$mergedFiles[$fileId] = &$file;
}
unset($file);
foreach($hoveringFiles as $fileId => &$file) {
	$file['fileId'] = $fileId;
	$file['gameVersionDep'] = findMinCompatibleGameVersion($file['rawDependencies']);
	$mergedFiles[$fileId] = &$file;
}
unset($file);

$firstAttachedFile = null;

//
// Actions
//

if(!empty($_POST['save'])) {
	validateActionToken();

	$oldReleaseData = $release;

	$msgsValidationStart = messagesCreateReferencePoint();

	//
	// Validate
	//

	if(isset($_POST['text'])) {
		$newText = null;
		if($release['status'] === RELEASE_STATUS_DRAFT || ($newText = trimHtml(sanitizeHtml($_POST['text']))) != $release['text']) {
			if($release['status'] !== RELEASE_STATUS_DRAFT && ((time() - DateTimeImmutable::createFromFormat(SQL_DATE_FORMAT, $release['created'])->getTimestamp()) > MOD_RELEASE_TEXT_EDIT_DEADLINE_MINS * 60)) {
				addMessage(MSG_CLASS_ERROR, 'You can only edit the changelog of releases for the first '.MOD_RELEASE_TEXT_EDIT_DEADLINE_MINS.' minutes. It has been reset.');
			}
			else {
				$release['text'] = $newText ?? trimHtml(sanitizeHtml($_POST['text']));

				$textLen = strlen($release['text']);
				if($textLen > 65535) { // TEXT column max length in assets.text
					$sizeKb = floor($textLen / 1024);
					$reason = "Excessive size ({$sizeKb}KB).";
					if(str_contains($release['text'], 'src="data:image')) $reason .= " You cannot paste large images directly. If you need a large image, upload it to an external site and link to that.";
					addMessage(MSG_CLASS_ERROR, $reason);
				}
			}
		}
	}

	// Files:
	$oldReleaseData['attachedFile'] = reset($attachedFilesInOrder);

	if($release['status'] === RELEASE_STATUS_DRAFT || ($release['status'] & RELEASE_STATUS__BIT_AWAITING_CHANGES)) {
		// assetId = -1 : Needs to be fake, releases currently being created do not have a assetid to attach to.
		processFileChanges($mergedFiles, $attachedFilesInOrder, ASSETTYPE_RELEASE, $release['assetId'] ?: -1, $filesToDelete);
	}
	else {
		$filesToAttach = getInputArrayOfInts(INPUT_POST, 'attachedFileIds') ?? [];
		if(array_diff(array_keys($attachedFilesInOrder), $filesToAttach)) {
			addMessage(MSG_CLASS_ERROR, 'This release is public and its files cannot be edited.');
		}
		else {
			// Might still want to delete hovering files, that's ok:
			processFileChanges($mergedFiles, $attachedFilesInOrder, ASSETTYPE_RELEASE, $release['assetId'] ?: -1, $filesToDelete);
		}
	}

	assert(UPLOAD_LIMITS[ASSETTYPE_RELEASE]['attachmentCount'] === 1);
	if (!$attachedFilesInOrder) {
		addMessage(MSG_CLASS_ERROR, "Missing release file. Upload / attach a file to this release.");
	}

	$firstAttachedFile = reset($attachedFilesInOrder);

	$newCompatibleGameVersions = null;

	if(($targetMod['category'] & CATEGORY__MASK) === CATEGORY_GAME_MOD) {
		// Mods take modid and version from the attached file. We no longer allow manual entry.
		if($attachedFilesInOrder) {
			$release['identifier'] = $firstAttachedFile['modIdentifier'];
			$release['version']    = $firstAttachedFile['modVersion'];

			if (in_array($release['identifier'], ["game", "creative", "survival"])) { // Reserve special mod ids
				addMessage(MSG_CLASS_ERROR, "This modid ('{$release['identifier']}') is reserved.");
			}
			else {
				$sqlIgnoreExistingRelease = $release ? "r.releaseId != {$release['releaseId']} AND" : ''; // @security $release['releaseId'] comes from the database and is numeric, therefore sql inert.
				$inUseBy = $con->getRow(<<<SQL
					SELECT a.assetId, r.modId, r.version, m.assetId as modAssetId, m.urlAlias
					FROM modReleases r
					JOIN assets a ON a.assetId = r.assetId
					JOIN mods m ON m.modId = r.modId
					WHERE $sqlIgnoreExistingRelease r.identifier = ? AND (r.modId != ? || r.version = ?)
					LIMIT 1
				SQL, [$release['identifier'], $targetMod['modId'], $release['version']]);

				if ($inUseBy) {
					if($inUseBy['modId'] == $targetMod['modId'] && $inUseBy['version'] == $release['version']) {
						$rv = formatSemanticVersion(intval($release['version']));
						addMessage(MSG_CLASS_ERROR, "This version ($rv) of the mod has already been released (<a href='/edit/release/?assetid={$inUseBy['assetId']}'>link</a>).");
					}
					else {
						$mid = escapeHtml($release['identifier']);
						$mpath = formatModPath(['urlAlias' => $inUseBy['urlAlias'], 'assetId' => $inUseBy['modAssetId']]);
						addMessage(MSG_CLASS_ERROR, "This modid ('$mid') is already in use by another mod (<a href='$mpath' target='_blank'>link</a>).");
					}
				}
			}
		}

		// modversion is already validated by the ModPeek wrapper.

		if(!empty($_POST['cgvs'])) {
			$newCompatibleGameVersions = array_filter(array_map('compileSemanticVersion', $_POST['cgvs']));
		}
		if(!$newCompatibleGameVersions) {
			addMessage(MSG_CLASS_ERROR, 'Missing compatible game versions.');
		}

		if(!empty(WH_SECRET_MG_SEND) && messagesNoneSoFar($msgsValidationStart) && (!$release['releaseId'] || ($firstAttachedFile['fileId'] !== $oldReleaseData['attachedFile']['fileId']))) {
			$info = [
				'fileid'      => $firstAttachedFile['fileId'],
				'modid'       => $targetMod['modId'],
				'url'         => formatCdnDownloadUrl($firstAttachedFile),
				'sha256'      => $firstAttachedFile['sha256'],
				'version'     => $release['version'],
				'filename'    => $firstAttachedFile['name'],
				'uploaded_at' => $firstAttachedFile['created'],
			];
			if(modgradeUploadReleaseInfo($info, $modgradeError) === MODGRADE_UPLOAD_ERROR_CRITICAL) { // This writes to the db, but that is ok since its the last thing we are doing here before saving the release data.
				addMessage(MSG_CLASS_ERROR, 'Modgrade error: '.$modgradeError, true);
			}

			if(MODGRADE_RELEASE_BLOCKING) {
				$release['status'] = RELEASE_STATUS_IN_REVIEW;
			}
		}

		// If the release itself is ok, but the caps are extensive, hold the release for review:
		if(messagesNoneSoFar($msgsValidationStart) && (!$release['releaseId'] || $oldReleaseData['attachedFile']['fileId'] !== $firstAttachedFile['fileId'])) {
			if($firstAttachedFile['capabilities'] & MOD_CAPS_REQUIRING_REVIEW) {
				$release['status'] = RELEASE_STATUS_IN_REVIEW;
			}
		}
	}
	else {
		// Non-mods must have their version manually entered.
		if(empty($_POST['modversion'])) {
			addMessage(MSG_CLASS_ERROR, 'Missing version field.');
		}
		else {
			$version = compileSemanticVersion($_POST['modversion']);
			if($version === false) {
				addMessage(MSG_CLASS_ERROR, 'Malformed version.<br/>Version numbers must follow semantic versioning, formatted as <code>n.n.n[-{rc|pre|dev}.n]</code><br/>Examples: <code>1.0.1</code> or <code>1.5.2-rc.1</code>');
			}
			else {
				$release['version'] = $version;
			}
		}
	}

	if($release['status'] === RELEASE_STATUS_DRAFT && messagesNoneSoFar($msgsValidationStart)) {
		$release['status'] = RELEASE_STATUS_RELEASED;
	}

	if(messagesNoneSoFar($msgsValidationStart)) { // no errors occurred
		//
		// Save
		//

		if($filesToDelete) {
			foreach($filesToDelete as &$file)
				$file['hasThumbnail'] = false; // required for deletion
			unset($file);
			tryDeleteFiles($filesToDelete);
		}

		if($oldReleaseData['releaseId']) {
			$ok = updateRelease($targetMod, $oldReleaseData, $release, $firstAttachedFile, $newCompatibleGameVersions);
			if($ok) {
				if(!empty($_POST['saveandback'])) forceRedirect(formatModPath($targetMod).'#tab-files');
				else                              forceRedirectAfterPOST();
				exit();
			}
		}
		else {
			$assetId = createNewRelease($targetMod, $release, $newCompatibleGameVersions, $firstAttachedFile);
			if($assetId) {
				if(!empty($_POST['saveandback'])) forceRedirect(formatModPath($targetMod).'#tab-files');
				else                              forceRedirect('/edit/release/?assetid='.$assetId);
				exit();
			}
		}
	}
}


//
// Prepare data for display
//

if($release['releaseId']) {
	if($release['status'] === RELEASE_STATUS_IN_REVIEW) {
		addMessage(MSG_CLASS_WARN.' permanent', <<<HTML
			<h3 style='text-align: center;'>Currently being reviewed.</h3>
			<p>Because this release uses potentially dangerous APIs it needs to be reviewed before it will be made public.</p>
		HTML, escapeMessage: false);
	}
	else if($release['status'] & RELEASE_STATUS__BIT_AWAITING_CHANGES) {
		$reviewInfo = $con->getRow("
			SELECT msg.text
			FROM moderationRequestEvents evt
			LEFT JOIN moderationRequestMessages msg ON msg.eventId = evt.eventId - 1 -- :MessageBeforeStateChange
			WHERE evt.requestId = {$release['requestId']}
				AND evt.kind = ".REPORT_EVENT_CHANGE_STAUS." AND (evt.data & ".MOD_REQUEST_FLAG_USER_ACTION_REQUIRED.")
			ORDER BY evt.created DESC
		");

		addMessage(MSG_CLASS_WARN.' permanent', <<<HTML
			<h3 style='text-align: center;'>The reviewer has requested changes to this release.</h3>
			<p>
				<h4 style='margin-bottom: 0.25em;'>Requested Changes (<a href="/t/{$release['requestId']}">#{$release['requestId']}</a>):</h4>
				<blockquote>{$reviewInfo['text']}</blockquote>
			</p>
			<p>Address the request and submit for a review to get your release published.</p>
		HTML, escapeMessage: false);
	}

	$compatibleGameVersions = $con->getCol('SELECT gameVersion FROM modReleaseCompatibleGameVersions WHERE releaseId = ?', $release['releaseId']);
	$release['compatibleGameVersions'] = array_flip(array_map('intval', $compatibleGameVersions));
}
else { // new release
	// Pre-select values from hovering file, but only if we only have one file:
	if(!$firstAttachedFile && count($mergedFiles) === 1) {
		$firstAttachedFile = &$mergedFiles[array_key_first($mergedFiles)];
		$firstAttachedFile['assetId'] = -1;
	}

	if($firstAttachedFile) {
		if(!empty($firstAttachedFile['errors'])) {
			addMessage(MSG_CLASS_ERROR, 'There are issues with the current file: '.$firstAttachedFile['errors'], true);
		}

		if(isset($newCompatibleGameVersions)) {  // for post bounce
			$release['compatibleGameVersions'] = array_flip($newCompatibleGameVersions);
		}
	}
}

if($release['releaseId'] && $release['status'] !== '') {
	$mergedFiles = array_filter($mergedFiles, fn($file) => $file['assetId']); // hide hovering files if we cannot't edit the release
}

foreach($mergedFiles as &$file) {
	$file['created'] = date('M jS Y, H:i:s', strtotime($file['created']));

	$file['ext'] = substr($file['name'], strrpos($file['name'], '.')+1); // no clue why pathinfo doesnt work here
	$file['url'] = maybeFormatDownloadTrackingUrlDependingOnFileExt($file);
}
unset($file);



$allGameVersions = $con->getAll('SELECT version FROM gameVersions ORDER BY version DESC');
foreach($allGameVersions as &$gameVersion) {
	$gameVersion['version'] = intval($gameVersion['version']);
	$gameVersion['name'] = formatSemanticVersion($gameVersion['version']);
}
unset($gameVersion);


$auditLogs = $release ? $con->getAll(<<<SQL
	SELECT l.kind, l.info, l.created, u.name AS username, l.flags
	FROM auditLogs l
	JOIN users u ON u.userId = l.initiatorUserId
	WHERE l.referenceId = {$release['releaseId']}
	ORDER BY l.created DESC, l.logId DESC
	LIMIT 20
SQL) : [];



if(!$release['releaseId']) {
	if(($targetMod['category'] & CATEGORY__MASK) === CATEGORY_GAME_MOD) {
		if($firstAttachedFile) {
			if($firstAttachedFile['capabilities'] & MOD_CAPS_REQUIRING_REVIEW) {
				addMessage(MSG_CLASS_WARN.' msg-require-review', 'This mod uses potentially dangerous features of the dotnet runtime and will require manual review.<br>A request for review will be submitted for you automatically after completing the release.', false);
			}

			$release['identifier'] = $firstAttachedFile['modIdentifier'];
			$release['version']    = intval($firstAttachedFile['modVersion']);

			if(!$release['compatibleGameVersions'] && ($minCompat = findMinCompatibleGameVersion($firstAttachedFile['rawDependencies'])) && $minCompat !== null) {
				$detectedCompat = [];
				foreach($allGameVersions as $version) { // Order is descending, so the filter is trivial.
					if($version['version'] >= $minCompat) $detectedCompat[] = $version['version'];
					else break;
				}
				$release['compatibleGameVersions'] = array_flip($detectedCompat);
			}
		}
	}
}

if($release['version'] !== null) $release['version'] = formatSemanticVersion($release['version']);

$allGameVersionsTree = [];
foreach($allGameVersions as $gameVersion) {
	$num = $gameVersion['version'];

	$major = ($num & VERSION_MASK_MAJOR) >> 48;
	$minor = ($num & VERSION_MASK_MINOR) >> 32;
	$patch = ($num & VERSION_MASK_PATCH) >> 16;
	$prerelease = $num & VERSION_MASK_PRERELEASE;
	$allGameVersionsTree[$major][$minor][$patch][$prerelease] = $gameVersion;
}

$maxUploadSizeLimit = parseMaxUploadSizeFromIni();
$uploadSizeLimitOfThisMod = $targetMod['uploadLimitOverwrite'] !== null ? $targetMod['uploadLimitOverwrite'] : UPLOAD_LIMITS[ASSETTYPE_RELEASE]['individualSize'];
$view->assign('uploadSizeLimit', min($maxUploadSizeLimit, $uploadSizeLimitOfThisMod), null, true);


cspAllowTinyMceFull();
cspPushAllowedInlineHandlerHash('sha256-nTlTeikEEupAQmSPlHWFcoJvMdPCIBu+Zu+G64E7uC4='); // javascript:submitForm(0)
cspPushAllowedInlineHandlerHash('sha256-XKuSPEJjbu3T+mAY9wlP6dgYQ4xJL1rP4m3GrDwZ68c='); // javascript:submitForm(1)
cspReplaceAllowedFetchSources("{$_SERVER['HTTP_HOST']}/api/v2/files {$_SERVER['HTTP_HOST']}/api/v2/files/ {$_SERVER['HTTP_HOST']}/api/v2/mods/{$targetMod['modId']}/releases/{$release['releaseId']}/retraction");


$view->assign('allGameVersionsTree', $allGameVersionsTree, null, true);

$view->assign('mod', $targetMod);
$view->assign('doFileValidation', ($targetMod["category"] & CATEGORY__MASK) === CATEGORY_GAME_MOD, null, true);
$view->assign('attachedFileRequiresReview', $firstAttachedFile && $firstAttachedFile['capabilities'] & MOD_CAPS_REQUIRING_REVIEW, null, true);
$view->assign('release', $release);
$view->assign('files', $mergedFiles);

$view->assign('auditLogs', $auditLogs, null, true);

$view->display('edit-release');
