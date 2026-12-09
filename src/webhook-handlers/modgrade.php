<?php

/**
 * @var array<string> $urlparts
 * @var object $con
 */

require(SRC_ROOT.'/lib/modgrade.php');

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

if(count($urlparts) !== 0) {
	header('Allow: POST', true, HTTP_WRONG_METHOD);
	header('Content-Type: application/json');
	exit('{"reason" => "Bad method."}');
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
	if(preg_match('^[a-z_]+$', $r) !== 1) {
		terminate(HTTP_BAD_REQUEST, "Bad reason code '{$r}'.");
	}
}

$oldData = $con->getRow('SELECT fileId, `status`, reviewed, reasonCodes, reasonDetails, checkedAt, slug FROM fileModgradeResults WHERE fileId = '.$fileId);

if(!$oldData) { // Target file was deleted before review was completed.
	terminate(HTTP_GONE, 'File has already been deleted.');
}

$auditLogs = [];

if($oldData['status'] === MODGRADE_STATUS_PENDING_REQUEST /* Should not happen. */ || $oldData['status'] === MODGRADE_STATUS_PENDING_RESPONSE) {
	array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_RECEIVE, $status);
}
else {
	if($oldData['status'] !== $status) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_STATUS, $status);
	if($oldData['reviewed'] != $response['reviewed']) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_REVIEWED, $response['reviewed'] ? 'true' : 'false');
	if($diff = createAuditLogDiff(str_replace(',', "\n", $oldData['reasonCodes']), implode("\n", $response['reasons']))) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_REASONS, $diff);
	if($diff = createAuditLogDiff(print_r(json_decode($oldData['reasonDetails'], false, 1), true), print_r($response['details'], true))) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_DETAILS, $diff);
	if(DateTimeImmutable::createFromFormat(SQL_DATE_FORMAT, $oldData['checkedAt']) !== $checkedAt) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_CHECKED_AT, $checkedAt->format(SQL_DATE_FORMAT));
	if($diff = createAuditLogDiff($oldData['slug'], $slug)) array_push($auditLogs, AUDIT_LOG_KIND_MODGRADE_CHANGE_SLUG, $diff);

	if(!$auditLogs) terminate(HTTP_OK, 'No change.');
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

$logPlaceholders = substr(str_repeat("({$fileId}, 0, ?, ?, 0),", count($auditLogs) / 2), 0, -1);
$con->execute('INSERT INTO auditLogs (referenceId, initiatorUserId, kind, info, flags) VALUES '.$logPlaceholders, $auditLogs);

$con->completeTrans();
