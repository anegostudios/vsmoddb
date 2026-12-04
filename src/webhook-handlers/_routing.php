<?php
/**
 * @var array<string> $urlparts
 * @var object $con
 */

if(count($urlparts) < 1) {
	exit(http_response_code(HTTP_BAD_REQUEST));
}


switch($wh = array_shift($urlparts)) {
	case 'game-tag':
	case 'modgrade':
		exit(require(__DIR__."/{$wh}.php"));

	default:
		exit(http_response_code(HTTP_NOT_FOUND));
}
