<?php

/**
 * @var array<string> $urlparts
 * @var object $con
 */

require(SRC_ROOT.'/lib/modgrade.php');
require(SRC_ROOT.'/lib/mail.php');

/**
 * @param int $statusCode HTTP_*
 * @param string|mixed $data
 * @return never
 */
function terminate($statusCode, $data = null)
{
	http_response_code($statusCode);
	if($data !== null) {
		header('Content-Type: application/json', true);
		echo(is_string($data) ? json_encode(['reason' => $data]) : json_encode($data));
	}
	exit();
}

if(!defined('WH_SECRET_MG_RECEIVE') || empty(WH_SECRET_MG_RECEIVE)) {
	terminate(HTTP_INTERNAL_ERROR, 'Webhook not configured.');
}

if(count($urlparts) !== 0) {
	terminate(HTTP_BAD_REQUEST, 'Bad request path.');
}

if($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST', true);
	terminate(HTTP_WRONG_METHOD, 'Bad method.');
}

if($_SERVER['HTTP_CONTENT_TYPE'] !== 'application/json') {
	terminate(HTTP_BAD_REQUEST, 'Bad content type.');
}

if(empty($_providedTimestamp = $_SERVER['HTTP_X_MODGRADE_TIMESTAMP'] ?? null) || ($providedTimestamp = intval($_providedTimestamp)) != $_providedTimestamp) {
	terminate(HTTP_BAD_REQUEST, 'Bad timestamp.');
}
$now = time();
if($providedTimestamp < ($now - MODGRADE_SIGNATURE_TIMEOUT_MS) || $providedTimestamp > $now) {
	terminate(HTTP_BAD_REQUEST, 'Bad timestamp.');
}

if(empty($providedSignature = $_SERVER['HTTP_X_MODGRADE_SIGNATURE'] ?? null)) {
	terminate(HTTP_UNAUTHORIZED, 'Bad signature.');
}

if(!str_starts_with($providedSignature, 'v1=')) {
	terminate(HTTP_UNAUTHORIZED, 'Bad signature.');
}
$providedSignature = substr($providedSignature, 3); // cut off 'v1='
if(strlen($providedSignature) !== 64 || !ctype_xdigit($providedSignature)) {
	terminate(HTTP_UNAUTHORIZED, 'Bad signature.');
}

$rawRequest = file_get_contents('php://input');

$computedSignature = modgradeComputeRequestHashV1($providedTimestamp, WH_SECRET_MG_RECEIVE, $rawRequest);
if($providedSignature !== $computedSignature) {
	terminate(HTTP_FORBIDDEN, 'Bad signature.');
}

$response = json_decode($rawRequest, true, 5);
/**
 * @var array{
 *   fileid: int,
 *   modid: int,
 *   sha256: string,
 *   result: 'passed'|'warning'|'malware'|'not_checked',
 *   reasons: array<int, string>,
 *   reason_texts: array<string, string>,
 *   details: array<string, string>,
 *   reviewed: bool,
 *   checked_at: string,
 *   url: string|null,
 * } $response
 */

if(!($fileId = filter_var($response['fileid'], FILTER_VALIDATE_INT))) {
	terminate(HTTP_BAD_REQUEST, 'Bad fileid.');
}

if(!str_starts_with($response['url'], MODGRADE_BASE_URL) || filter_var($response['url'], FILTER_VALIDATE_URL) === false) {
	terminate(HTTP_BAD_REQUEST, 'Bad base url.');
}
$slug = substr($response['url'], strlen(MODGRADE_BASE_URL));

if(!modgradeParseStatus($response['result'], $status)) {
	terminate(HTTP_BAD_REQUEST, 'Bad result.');
}

if(!($checkedAt = DateTimeImmutable::createFromFormat(DateTime::ATOM, $response['checked_at']))) {
	terminate(HTTP_BAD_REQUEST, 'Bad checked_at.');
}

foreach($response['reasons'] as $r) {
	if(preg_match('/^[a-z_]+$/', $r) !== 1) {
		terminate(HTTP_BAD_REQUEST, "Bad reason code '{$r}'.");
	}
}

$oldData = $con->getRow("
	SELECT mg.fileId, mg.`status`, mg.reviewed, mg.reasonCodes, mg.reasonDetails, mg.checkedAt, mg.slug, 
		r.releaseId, r.status AS releaseStatus, r.assetId AS releaseAssetId, r.version,
		mr.requestId, mr.stateFlags AS requestStateFlags,
		ma.name AS modName, m.assetId AS modAssetId,
		f.cdnPath, f.name AS fileName
	FROM fileModgradeResults mg
	JOIN files f ON f.fileId = mg.fileId
	JOIN modReleases r ON r.assetId = f.assetId
	JOIN mods m ON m.modId = r.modId
	JOIN assets ma ON ma.assetId = m.assetId
	LEFT JOIN moderationRequests mr ON mr.kind = ".MOD_REQUEST_KIND_MANUAL_REVIEW." AND mr.referenceId = r.releaseId
	WHERE mg.fileId = $fileId
	ORDER BY mr.created DESC
	LIMIT 1
");

if(!$oldData) { // Target file was deleted before review was completed.
	terminate(HTTP_GONE, 'File does not exist (anymore).');
}

$auditLogs = [];

switch($oldData['status']) {
	case MODGRADE_STATUS_PENDING_REQUEST: // Should not happen.
	case MODGRADE_STATUS_PENDING_RESPONSE:
		array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_RECEIVE, $status, 0);
		break;

	default:
		if($oldData['status'] !== $status) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_STATUS, $status, 0);
		if($oldData['reviewed'] != $response['reviewed']) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_REVIEWED, null, $response['reviewed'] ? 1 : 0);
		if($diff = createAuditLogDiff(str_replace(',', "\n", $oldData['reasonCodes']), implode("\n", $response['reasons']))) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_REASONS, $diff, 0);
		if($diff = createAuditLogDiff(print_r(json_decode($oldData['reasonDetails'], false, 1), true), print_r($response['details'], true))) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_DETAILS, $diff, 0);
		if(DateTimeImmutable::createFromFormat(SQL_DATE_FORMAT, $oldData['checkedAt']) !== $checkedAt) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_CHECKED_AT, $checkedAt->format(SQL_DATE_FORMAT), 0);
		if($diff = createAuditLogDiff($oldData['slug'], $slug)) array_push($auditLogs, $fileId, AUDIT_LOG_KIND_MODGRADE_CHANGE_SLUG, $diff, 0);

		if(!$auditLogs) terminate(HTTP_OK, 'No change.');
		break;
}

$con->startTrans();

$con->execute(
	"UPDATE fileModgradeResults SET `status` = $status, reviewed = ?, reasonCodes = ?, reasonDetails = ?, checkedAt = ?, slug = ? WHERE fileId = $fileId",
	[
		$response['reviewed'] ? 1 : 0,
		implode(',', $response['reasons']),
		json_encode($response['details'], 0, 5),
		$checkedAt->format(SQL_DATE_FORMAT),
		$slug,
	]
);

$requestId = $oldData['requestId'];
$requestWasReopened = false;

switch($status) {
	case MODGRADE_STATUS_PASSED:
		if(MODGRADE_RELEASE_BLOCKING && ($oldData['releaseStatus'] & RELEASE_STATUS__MASK_STATUS) === RELEASE_STATUS_IN_REVIEW && ($oldData['releaseStatus'] & RELEASE_STATUS__BIT_ACCEPTED_MANUAL)) {
			$con->execute('UPDATE modReleases SET `status` = '.RELEASE_STATUS_RELEASED.' WHERE releaseId = '.$oldData['releaseId']);
			array_push($auditLogs, $oldData['releaseId'], AUDIT_LOG_KIND_RELEASE_CHANGE_STATUS, null, RELEASE_STATUS_RELEASED << 1);
		}
		break;

	case MODGRADE_STATUS_MALWARE:
		$con->execute('UPDATE modReleases SET `status` = '.RELEASE_STATUS_NOT_ACCEPTABLE.' WHERE releaseId = '.$oldData['releaseId']);
		if($con->affected_rows()) {
			array_push($auditLogs, $oldData['releaseId'], AUDIT_LOG_KIND_RELEASE_CHANGE_STATUS, null, RELEASE_STATUS_NOT_ACCEPTABLE << 1);
		}

		if($requestId) {
			// Only reopen if the moderator did not also agree that tis is malicious:
			if(($oldData['requestStateFlags'] & (MOD_REQUEST_FLAG_CLOSED | MOD_REQUEST_FLAG_WONTFIX)) === MOD_REQUEST_FLAG_CLOSED) {
				$con->execute('UPDATE moderationRequests SET statusFlags = statusFlags & ~'.MOD_REQUEST_FLAG_CLOSED.' WHERE requestId = '.$requestId);
				$requestWasReopened = true;
			}
		}
		else { // Create a new manual review ticket in case we didn't detect this as requiring review before:
			$con->execute(
				"INSERT INTO moderationRequests (referenceId, kind, category, initiatorUserId)
				 VALUES ({$oldData['releaseId']}, ".MOD_REQUEST_KIND_MANUAL_REVIEW.", 0, 0)",
			);
			$requestId = intval($con->insert_ID());
		}
		
		if(MAIL_OUT_ENABLED) {
			$mailer = mailPrepareMailer();
			mailLoadTemplate($mailer, 'modgrade-detection', [
			 'modAssetId'     => $oldData['modAssetId'],
			 'modName'        => $oldData['modName'],
			 'releaseAssetId' => $oldData['releaseAssetId'],
			 'releaseVersion' => $oldData['version'],
			 'file'           => ['name' => $oldData['fileName'], 'cndPath' => $oldData['cdnPath']],
			 'modgrade'       => ['slug' => $slug, 'reasonCodes' => $response['reasons']],
			 'requestId'      => $requestId,
			]);
			mailSendTo($mailer, TMP_MODGRADE_MAIL_TARGET[0], TMP_MODGRADE_MAIL_TARGET[1]);
		}
		break;
}

if($requestId) {
	$con->execute("INSERT INTO moderationRequestEvents (requestId, userId, kind, `data`) VALUES ($requestId, 0, ".REPORT_EVENT_MODGRADE_STATUS_CHANGE.", $status)");
	if($requestWasReopened) { // enqueue the event down here so the order makes more sense in the timeline
		$newStateFlags = $oldData['requestStateFlags'] & ~MOD_REQUEST_FLAG_CLOSED;
		$con->execute("INSERT INTO moderationRequestEvents (requestId, userId, kind, `data`) VALUES ($requestId, 0, ".REPORT_EVENT_CHANGE_STAUS.", {$newStateFlags})");
	}
}

$logPlaceholders = substr(str_repeat("(?, 0, ?, ?, ?),", count($auditLogs) / 4), 0, -1);
$con->execute('INSERT INTO auditLogs (referenceId, initiatorUserId, kind, info, flags) VALUES '.$logPlaceholders, $auditLogs);

$con->completeTrans();
