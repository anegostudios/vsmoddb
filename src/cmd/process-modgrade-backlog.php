<?php

require(__DIR__.'/_preamble.php');

/**
 * @var object $con
 */

if(empty(WH_SECRET_MG_SEND)) {
	exit('Modgrade send secret not configured.');
}

require(SRC_ROOT.'/lib/modgrade.php');

$pendingRequests = $con->getAll('
	SELECT mg.fileId, f.modId, f.cdnPath, f.name, HEX(f.sha256) AS sha256, mpr.modVersion, f.created
	FROM fileModgradeResults mg
	JOIN files f ON f.fileId = mg.fileId
	JOIN modPeekResults mpr ON mpr.fileId = mg.fileId
	WHERE mg.status = '.MODGRADE_STATUS_PENDING_REQUEST.'
	ORDER BY mg.fileId ASC
	LIMIT 5000
');

$count = $pendingRequests->recordCount();
echo "Processing $count pending requests...\n";

foreach($pendingRequests as $request) {
	$info = [
		'fileid'      => $request['fileId'],
		'modid'       => $request['modId'],
		'url'         => formatCdnDownloadUrl($request),
		'sha256'      => $request['sha256'],
		'version'     => $request['modVersion'],
		'filename'    => $request['name'],
		'uploaded_at' => $request['created'],
	];
	$err = modgradeUploadReleaseInfo($info, $modgradeError);
	if($err === MODGRADE_UPLOAD_ERROR_SLOW_DOWN) {
		echo "Was told to slow down.\n";
		break;
	}
}

echo "Done\n";
