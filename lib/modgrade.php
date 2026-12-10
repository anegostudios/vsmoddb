<?php

const MODGRADE_SIGNATURE_TIMEOUT_MS = 5 * 60 * 1000;

const MODGRADE_STATUS_PENDING_REQUEST  = 0;
const MODGRADE_STATUS_PENDING_RESPONSE = 1; // queued
const MODGRADE_STATUS_PASSED           = 2; // passed
const MODGRADE_STATUS_WARNING          = 3; // warning
const MODGRADE_STATUS_MALWARE          = 4; // malware
const MODGRADE_STATUS_ERROR            = 5; // not_checked

/**
 * @param string $statusStr
 * @param int    $status
 * @return bool  success
 */
function modgradeParseStatus($statusStr, &$status)
{
	switch($statusStr) {
		case 'queued':      $status = MODGRADE_STATUS_PENDING_RESPONSE; return true;
		case 'passed':      $status = MODGRADE_STATUS_PASSED;           return true;
		case 'warning':     $status = MODGRADE_STATUS_WARNING;          return true;
		case 'malware':     $status = MODGRADE_STATUS_MALWARE;          return true;
		case 'not_checked': $status = MODGRADE_STATUS_ERROR;            return true;
		default: return false;
	}
}

/**
 * @param int $status
 * @return string
 */
function modgradeStringifyStatus($status)
{
	switch($status) {
		case MODGRADE_STATUS_PENDING_REQUEST:  return 'Pending';
		case MODGRADE_STATUS_PENDING_RESPONSE: return 'Queued';
		case MODGRADE_STATUS_PASSED:           return 'Passed';
		case MODGRADE_STATUS_WARNING:          return 'Warning';
		case MODGRADE_STATUS_MALWARE:          return 'Malware';
		case MODGRADE_STATUS_ERROR:            return 'Error';
		default: return strval($status);
	}
}


/**
 * @param int $timestamp
 * @param string $secret
 * @param string $rawRequest binary string of request data
 * @return string lower-case hex hash
 */
function modgradeComputeRequestHashV1($timestamp, #[SensitiveParameter] $secret, $rawRequest)
{
	return hash_hmac('sha256', $timestamp.'.'.$rawRequest, $secret, false);
}

/**
 * https://modgrade.com/developers#reasons
 * @param string $reasonCode - might get echoed if unknown
 * @return string
 */
function modgradeFormatReason($reasonCode)
{
	switch($reasonCode) {
		case 'steals_logins'              : return 'Malware: steals logins, tokens or the game session and sends them away.';
		case 'runs_downloaded_code'       : return 'Malware: downloads hidden code and runs it.';
		case 'installs_program'           : return 'Malware: downloads or carries a program and starts it.';
		case 'remote_control'             : return 'Malware: lets a stranger run commands on the computer or server.';
		case 'miner'                      : return 'Malware: runs a hidden cryptocurrency miner.';
		case 'swaps_crypto_addresses'     : return 'Malware: replaces crypto addresses copied to the clipboard.';
		case 'starts_at_login'            : return 'Malware: installs itself to start each time you log in.';
		case 'known_malware'              : return 'Malware: matches a known malware campaign, or malware Modgrade found when it read its code.';
		case 'reads_login_data'           : return 'Warning: reads the login data of other programs.';
		case 'sends_session_token'        : return 'Warning: sends the Minecraft login token elsewhere than Mojang.';
		case 'names_startup_places'       : return 'Warning: names places that start programs at login.';
		case 'reads_clipboard_crypto'     : return 'Warning: reads the clipboard next to crypto addresses.';
		case 'loads_code_at_start'        : return 'Warning: loads code from a fixed address at start.';
		case 'matches_security_report'    : return 'Warning: matches a public security report.';
		case 'disguised_file'             : return 'Warning: a file is not what its name says.';
		case 'replaced_program'           : return 'Warning: the newest file is another program that hides its addresses.';
		case 'licence_unlocked_code'      : return 'Warning: downloads code that a licence key unlocks and runs it.';
		case 'records_and_clipboard'      : return 'Warning: records the microphone or the screen and replaces the clipboard.';
		case 'downloads_code_http'        : return 'Warning: downloads code without encryption (http).';
		case 'downloads_and_runs_code'    : return 'Warning: downloads code and runs it without a check.';
		case 'sends_ip_address'           : return 'Warning: sends the IP address and location to a Discord webhook.';
		case 'hidden_address'             : return 'Warning: hides a web address in its code.';
		case 'discord_webhook'            : return 'Warning: sends to a Discord webhook written in its code.';
		case 'reads_browser_history'      : return 'Warning: reads the browser history.';
		case 'sends_screenshots'          : return 'Warning: sends pictures of the screen.';
		case 'sends_clipboard'            : return 'Warning: sends the clipboard.';
		case 'sends_computer_id'          : return 'Warning: sends a computer identifier.';
		case 'sends_computer_names'       : return 'Warning: reads the computer account name or the computer name, and sends data to a fixed address.';
		case 'data_collection_site'       : return 'Warning: sends data to a data collection site.';
		case 'sends_hardware_names'       : return 'Warning: sends the name of the processor or graphics card to a fixed address.';
		case 'starts_other_programs'      : return 'Warning: can download and start other programs offered by its server.';
		case 'hidden_address_risky_action': return 'Warning: hides a web address next to a program download, a command window or login data sent.';
		case 'browser_disguised_downloads': return 'Warning: downloads files in the background while posing as a web browser.';
		case 'remote_script_debugger'     : return 'Warning: asks to connect the script debugger to an outside address.';
		case 'checks_test_machine'        : return 'Warning: checks whether it runs on a test machine, a trick malware uses to hide from checks.';
		case 'webcam_and_ip_lookup'       : return 'Warning: has code that reads a webcam, and looks up the public IP address.';
		case 'risky_native_library'       : return 'Warning: a native library Modgrade does not know shows something risky in its calls or texts.';
		default: return 'Unknown reason code: '.$reasonCode;
	}
}


const MODGRADE_UPLOAD_ERROR_NONE      = 0;
const MODGRADE_UPLOAD_ERROR_CRITICAL  = 1;
const MODGRADE_UPLOAD_ERROR_DELAY     = 2;
const MODGRADE_UPLOAD_ERROR_SLOW_DOWN = 3;

/**
 * @param array{
 *   fileid: int,
 *   modid: int,
 *   url: string,
 *   sha256: string,
 *   version: string,
 *   filename: string,
 *   uploaded_at: string,
 * } $info Specific format of the info to be submitted. Do not change.
 * 
 * @param string|null &$errorMsg
 * @param-out string|null $errorMsg
 * 
 * @return int error MODGRADE_UPLOAD_ERROR_*
 */
function modgradeUploadReleaseInfo($info, &$errorMsg = null)
{
	global $con; /** @var object $con */

	$info['version'] = formatSemanticVersion(intval($info['version']));
	$info['uploaded_at'] = DateTimeImmutable::createFromFormat(SQL_DATE_FORMAT, $info['uploaded_at'])->format(DateTime::ATOM);

	$encodedBody = json_encode($info);

	$timestamp = time();

	$hash = modgradeComputeRequestHashV1($timestamp, WH_SECRET_MG_RECEIVE, $encodedBody);

	$curl = curl_init();
	curl_setopt_array($curl, [
		CURLOPT_URL => MODGRADE_BASE_URL.'/api/v1/vintagestory/uploads',
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $encodedBody,
		CURLOPT_HTTPHEADER => [
			'Content-Type: application/json',
			'X-Modgrade-Timestamp: '.$timestamp,
			'X-Modgrade-Signature: v1='.$hash,
		],
		CURLOPT_TIMEOUT_MS => MODGRADE_REQUEST_TIMEOUT_MS,
		CURLOPT_RETURNTRANSFER => true,
	]);

	$response = curl_exec($curl);

	if($response === false) {
		$con->execute(
			'INSERT INTO fileModgradeResults (fileId, `status`, reviewed, reasonCodes, reasonDetails, checkedAt, slug)
				VALUES ('.intval($info['fileid']).', '.MODGRADE_STATUS_PENDING_REQUEST.', 0, NULL, NULL, NOW(), NULL)'
		);

		$errorNumber = curl_errno($curl);
		$errorMsg = curl_error($curl);
		error_log("[Modgrade] [Local Error]: #{$errorNumber} {$errorMsg}");

		curl_close($curl);
		return MODGRADE_UPLOAD_ERROR_DELAY;
	}
	
	$responseCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

	curl_close($curl);

	if(200 <= $responseCode && $responseCode < 300) {
		$con->execute(
			'INSERT INTO fileModgradeResults (fileId, `status`, reviewed, reasonCodes, reasonDetails, checkedAt, slug)
				VALUES ('.intval($info['fileid']).', '.MODGRADE_STATUS_PENDING_RESPONSE.', 0, NULL, NULL, NOW(), NULL)'
		);

		return MODGRADE_UPLOAD_ERROR_NONE;
	}
	else if($responseCode === HTTP_TOO_MANY_REQUESTS && $responseCode === HTTP_SERVICE_UNAVAILABLE) {
		$con->execute(
			'INSERT INTO fileModgradeResults (fileId, `status`, reviewed, reasonCodes, reasonDetails, checkedAt, slug)
				VALUES ('.intval($info['fileid']).', '.MODGRADE_STATUS_PENDING_REQUEST.', 0, NULL, NULL, NOW(), NULL)'
		);

		return MODGRADE_UPLOAD_ERROR_SLOW_DOWN;
	}
	else { // error
		$decodedResponse = json_decode($response, true, 5);
		$errorMsg = $decodedResponse['error'] ?? 'Unknown error.';

		error_log('[Modgrade] [Remote Error]: '.$response);

		return MODGRADE_UPLOAD_ERROR_CRITICAL;
	}
}
