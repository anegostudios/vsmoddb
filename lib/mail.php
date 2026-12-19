<?php

require(SRC_ROOT.'/lib/3rdparty/PHPMailer/Exception.php');
require(SRC_ROOT.'/lib/3rdparty/PHPMailer/SMTP.php');
require(SRC_ROOT.'/lib/3rdparty/PHPMailer/PHPMailer.php');

use PHPMailer\PHPMailer;

define('MAIL_OUT_ENABLED', !empty(MAIL_OUT['host']));

/** @return PHPMailer\PHPMailer */
function mailPrepareMailer()
{
	$mailer = new PHPMailer\PHPMailer(false);
	$mailer->Debugoutput = 'error_log';

	$mailer->Host = MAIL_OUT['host'];
	$mailer->Port = MAIL_OUT['port'];

	$mailer->isSMTP();
	$mailer->SMTPDebug = DEBUG ? PHPMailer\SMTP::DEBUG_SERVER : PHPMailer\SMTP::DEBUG_OFF;
	$mailer->SMTPAuth = true;
	$mailer->SMTPSecure = PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
	$mailer->Username = MAIL_OUT['user'];
	$mailer->Password = MAIL_OUT['password'];

	$mailer->setFrom(MAIL_OUT['addrFrom'][0], MAIL_OUT['addrFrom'][1]);
	$mailer->addReplyTo(MAIL_OUT['addrReplyTo'][0], MAIL_OUT['addrReplyTo'][1]);

	return $mailer;
}

/**
 * @param PHPMailer\PHPMailer $mailer
 * @param string $templateName
 * @param array<string, mixed> $placeholderValues
 */
function mailLoadTemplate($mailer, $templateName, $placeholderValues = [])
{
	foreach($placeholderValues as $key => $value)
		$$key = $value;

	ob_start();
	require(SRC_ROOT."/templates/mail/{$templateName}.phtml");
	$message = ob_get_clean();

	if(preg_match('#<title>(.+?)</title>#i', $message, $matches)) {
		$mailer->Subject = $matches[1];
	}
	else {
		$mailer->Subject = 'VS ModDB';
	}

	$mailer->msgHTML($message);
}

/**
 * @param PHPMailer\PHPMailer $mailer
 * @param string $addrTo
 * @param string $nameTo
 * @return bool success
 */
function mailSendTo($mailer, $addrTo, $nameTo)
{
	$mailer->clearAddresses();
	$mailer->addAddress($addrTo, $nameTo);
	return $mailer->send();
}
