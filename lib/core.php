<?php
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');

global $con, $view;

require(SRC_ROOT.'/lib/ErrorHandler.php');
if(!defined("TESTING")) ErrorHandler::setupErrorHandling(); // TODO(Rennorb) @cleanup: Change this into "detaching" when testing instead of always checking for testing mode.


require(SRC_ROOT.'/lib/timezones.php');
require(SRC_ROOT.'/lib/View.php');
require(SRC_ROOT.'/lib/img.php');
require(SRC_ROOT.'/lib/3rdparty/adodb5/adodb-exceptions.inc.php');
require(SRC_ROOT.'/lib/3rdparty/adodb5/adodb.inc.php');

require(SRC_ROOT.'/lib/fileupload.php');
require(SRC_ROOT.'/lib/version.php');

//mysqli_report(MYSQLI_REPORT_ERROR);
$con = createADOConnection();
$view = new View();

$ADODB_FETCH_MODE = ADODB_FETCH_ASSOC;


const KB = 1024;
const MB = 1024 * KB;
const GB = 1024 * MB;

/** Format 1024 as 1KB, with two significant digits after the dot.
 * @param int $size
 * @return string
 */
function formatByteSize($size)
{
	if($size > 1024 * 1024 * 1024) return round((float)$size / (1024 * 1024 * 1024), 2).' GB';
	if($size > 1024 * 1024) return round((float)$size / (1024 * 1024), 2).' MB';
	if($size > 1024) return round((float)$size / 1024, 2).' KB';
	return $size.' B';
}


function dump($var)
{
	echo "<pre style='background: #fff; color: #000; padding: .5em; border: solid 1px currentcolor;'>";
	var_dump($var);
	echo "</pre>";
}



/** Splits a string at a separator, but at most once.
 * If the separator is not found the left string contains the whole input, and the right string is empty.
 * @param string $string
 * @param string $separator
 * @param string &$out_left
 * @param-out string $out_left
 * @param string &$out_right
 * @param-out string $out_right
 */
function splitOnce($string, $separator, &$out_left, &$out_right)
{
	$seppos = strpos($string, $separator);
	if($seppos === false) {
		$out_left  = $string;
		$out_right = '';
	}
	else {
		$out_left  = substr($string, 0, $seppos);
		$out_right = substr($string, $seppos + strlen($separator));
	}
}

/** Formats the elements of the array into a string in the shape of '1, 2, 3 and 4'.
 * @param array $array 
 * @return string
 */
function formatGrammaticallyCorrectEnumeration($array)
{
	switch(count($array)) {
		case 0:
			return '';

		case 1:
			return $array[0];

		default:
			$str = $array[0];
			for($i = 1; $i < count($array) - 1; $i++) {
				$str .= ', ';
				$str .= $array[$i];
			}
			$str .= ' and ';
			$str .= $array[$i];
			return $str;
	}
}

/** MB compatible.
 * @param string $string
 * @param int $maxLength - length including the ellipsis dots
 * @return string
 */
function formatEllipsis($string, $maxLength)
{
	return (mb_strlen($string) <= $maxLength) ? $string : (mb_substr($string, 0, $maxLength - 3).'...');
}

/** Strips html tags, trailing and leading whitespace and consecutive whitespace, as well as converting html entries to their utf8 counterparts.
 * This is intended to create a searchable, plain-text version of a html string.
 * @remark This is a rather expensive function!
 * @param string $string
 * @return string
 */
function textContent($string)
{
	return preg_replace('/\s+/u', ' ', trim(html_entity_decode(strip_tags($string), ENT_SUBSTITUTE | ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}


function isNumber($val)
{
	return intval($val) . "" == $val;
}

/**
 *  When filter_input doesn't quite do what you need it to.
 * 
 * @param int $type One of <b>INPUT_GET</b>, <b>INPUT_POST</b> or <b>INPUT_REQUEST</b>
 * @param string $varName
 * @return array<int>|false|null  false if element cannot be converted, null if key is missing in given input. Cannot be false if $filterInsteadOfFail is set.
 */
function getInputArrayOfInts($type, $varName, $filterInsteadOfFail = false)
{
	switch($type) {
		case INPUT_GET:     $input = $_GET;     break;
		case INPUT_POST:    $input = $_POST;    break;
		case INPUT_REQUEST: $input = $_REQUEST; break;
	}
	if(!array_key_exists($varName, $input)) return null;
	return forceArrayOfInts($input[$varName], $filterInsteadOfFail);
}

/**
 *  When filter_var doesn't quite do what you need it to.
 * 
 * @param int|string|array<int|string> $var
 * @return array<int>|false
 */
function forceArrayOfInts($var, $filterInsteadOfFail = false)
{
	if(is_int($var))   return [$var];
	else if(is_string($var)) {
		$var = trim($var);
		if(is_numeric($var))  return [intval($var)];
	}
	else if(is_array($var)) {
		$mapped = [];
		foreach($var as $el) {
			if(is_int($el)) {
				$mapped[] = $el;
				continue;
			}
			else if(is_string($el)) {
				$el = trim($el);
				if(is_numeric($el)) {
					$mapped[] = intval($el);
					continue;
				}
			}
			// neither int not numeric string
			if(!$filterInsteadOfFail) return false;
		}
		return $mapped;
	}
	return $filterInsteadOfFail ? [] : false;
}

/** Returns the last element without moving the array internal pointer (unlike end()).
 * @param array $array
 */
function last($array)
{
	return $array[count($array) - 1];
}

/**
 * @param string $text
 * @return string
 */
function sanitizeHtml($text)
{
	include_once(SRC_ROOT.'/lib/3rdparty/htmLawed.php');

	// Extremely rudimentary check to not ingest expanded spoilers after editing a comment, but good enough for that case.
	$text = str_replace('class="spoiler-toggle expanded"', 'class="spoiler-toggle"', $text);

	$text = htmLawed($text, [
		'tidy'           => 0,
		'safe'           => 1, // sets `deny_attribute = on*`
		'elements'       => '* -script -noscript -style -link -meta -object -applet -canvas +iframe -video -audio -embed -form',
		'schemes'        => 'src: http, https, data',
		'hook_tag'       => "_htmLawed_sanitize_node",
	]);

	// Remove inspect-element junk that started to show up:
	//TODO(Rennorb) @cleanup @brittle
	//NOTE(Rennorb): Cant do this in htmllawd, node content will be left over.
	$text = preg_replace('#<div id="inspect-element-top-layer".*?>(?:<div[ >](?:<[^d][^i][^v]|.)*?</div>|.)*?</div>#si', '', $text);
	$text = preg_replace('#<div class="jso-cursor-trail-wrapper".*?>(?:<div[ >](?:<[^d][^i][^v]|.)+?</div>|.)*?</div>#si', '', $text);

	return $text;
}

// https://player.bilibili.com/ documents the external player parameters.
const BILIBILI_URL_PATTERN = '~^(?:https?:)?//(?:(?:www|m|player)\.)?bilibili\.com/\S+$~iD';

function bilibiliEmbedUrl(string $url) : ?string
{
	if(!preg_match(BILIBILI_URL_PATTERN, $url)) return null;

	$parts = parse_url($url);
	parse_str($parts['query'] ?? '', $query);
	if(strtolower($parts['host']) === 'player.bilibili.com') {
		if($parts['path'] !== '/player.html') return null;
		$bvid = $query['bvid'] ?? null;
	}
	elseif(preg_match('~^/video/([^/]+)/?$~D', $parts['path'], $matches)) {
		$bvid = $matches[1];
	}
	else return null;

	if(!is_string($bvid) || !preg_match('/^BV[a-zA-Z0-9]{10}$/D', $bvid)) return null;

	$src = 'https://player.bilibili.com/player.html?bvid='.$bvid.'&autoplay=0';
	// A content ID takes precedence over the part number.
	foreach(['cid', 'p'] as $key) {
		$value = $query[$key] ?? null;
		if(is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value)) return $src.'&'.$key.'='.$value;
	}
	return $src;
}

// TinyMCE media embed:
// <iframe src="//www.youtube.com/embed/AmQV7QwjCac" width="560" height="315" allowfullscreen="allowfullscreen"></iframe>"

// YouTube "share as embed":
// <iframe width="560" height="315" src="https://www.youtube.com/embed/AmQV7QwjCac?si=iJaNM5nzTf4s7FHX" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>

/**
 * @param string $elementName
 * @param array<string, string>|0 $attributes  zero in case of closing tag
 * @return string post-filter html according to the tag. Must produce opening / closing tags according to the attributes param.
 */
function _htmLawed_sanitize_node($elementName, $attributes = 0) {
	// Taken from htmlLawed.
	static $emptyElements = array('area'=>1, 'br'=>1, 'col'=>1, 'command'=>1, 'embed'=>1, 'hr'=>1, 'img'=>1, 'input'=>1, 'isindex'=>1, 'keygen'=>1, 'link'=>1, 'meta'=>1, 'param'=>1, 'source'=>1, 'track'=>1, 'wbr'=>1); // Empty ele

	static $removeDepth = 0;
	if($attributes === 0) {
		if($removeDepth > 0) {
			$removeDepth--;
			return '';
		}
		else {
			return "</$elementName>";
		}
	}
	else if($removeDepth > 0) {
		if(!isset($emptyElements[$elementName])) $removeDepth++;
		return '';
	}

	switch($elementName) {
		case 'iframe': {
			$src = $attributes['src'] ?? '';
			static $allowedKeys = ['width' => 1, 'height' => 1];
			$attributes = array_intersect_key($attributes, $allowedKeys);
			if($embedUrl = bilibiliEmbedUrl(htmlspecialchars_decode($src))) {
				// The official share code omits dimensions.
				$attributes += ['width' => '560', 'height' => '315'];
				$attributes['style'] = 'max-width: 100%;';
				$attributes['src'] = escapeHtml($embedUrl);
				$attributes['allowfullscreen'] = '';
			}
			elseif(preg_match('#//(?:www\.)?youtu(?:be(?:-nocookie)?\.com/(?:embed/|watch\?v=)|\.be/)([\w-]{1,20})#i', $src, $matches)) {
				$attributes['src'] = '//www.youtube-nocookie.com/embed/'.$matches[1];
				$attributes['allowfullscreen'] = '';
				$attributes['allow'] = 'encrypted-media; picture-in-picture; web-share; clipboard-write';
			}
			else {
				$removeDepth = 1;
				return '';
			}
			$attributes['loading'] = 'lazy';
		}
	}

	// Reconstruct the tag. Taken form htmlLawed.
	$foldedAttrs = '';
	foreach($attributes as $k => $v) { $foldedAttrs .= " {$k}=\"{$v}\""; }
	return "<{$elementName}{$foldedAttrs}". (isset($emptyElements[$elementName]) ? ' /' : ''). '>';
}




function createADOConnection()
{
	$con = ADONewConnection("mysqli");

	$con->setConnectionParameter(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, 1);

	$result = $con->NConnect(DB_HOST, DB_USER, DB_PASS, DB_DATABASE);

	if (!$result) {
		throw new Exception("Error connecting to database. " . $con->_errorMsg);
		die();
	}

	$con->execute("SET CHARACTER SET utf8mb4");
	$con->execute("SET NAMES utf8mb4");

	return $con;
}

/** This function forces a location header to the the current uri, as well as status 303.
 * This causes the browser to GET the (same) page again, and prevents "resend with data" on page reloads.
 * This function does not terminate execution. You likely want to exit() after calling this.
 * 
 */
function forceRedirectAfterPOST()
{
	header('Location: '.$_SERVER['REQUEST_URI'], true, 303);
}

/** This function forces a location header to the provided location, as well as status 303.
 * This function does not terminate execution. You likely want to exit() after calling this.
 * 
 * @param string|array $url
 */
function forceRedirect($url)
{
	if(gettype($url) === 'array') $url = buildLocalUri($url);
	header('Location: '.$url, true, 303);
}

/** Constructs a uri from a parse_url result shaped array.
 * 
 * @param array{scheme : string, host : string, port : int, query : string, path : string, fragment : string} $parts
 * @return string
 */
function buildUri($parts)
{
	$uri = "{$parts['scheme']}://{$parts['hostname']}";
	if(!empty($parts['port'])) $uri .= ':'.$parts['port'];
	$uri .= $parts['path'];
	if(!empty($parts['query'])) $uri .= '?'.$parts['query'];
	if(!empty($parts['fragment'])) $uri .= '#'.$parts['fragment'];
	return $uri;
}

/** Constructs a uri from a parse_url result shaped array, does not contain schema, host, port, and auth. User for redirects on the same page
 * 
 * @param array{scheme : string, host : string, port : int, query : string, path : string, fragment : string} $parts
 * @return string
 */
function buildLocalUri($parts)
{
	$uri = $parts['path'];
	if(!empty($parts['query'])) $uri .= '?'.$parts['query'];
	if(!empty($parts['fragment'])) $uri .= '#'.$parts['fragment'];
	return $uri;
}

/** Strips one specific query parameter from the provided query string if it exists.
 * @param string $query
 * @param string $paramname
 * @return string
 */
function stripQueryParam($query, $paramname)
{
	$params = explode('&', $query);
	$s = $paramname.'=';
	$params = array_filter($params, fn($p) => !str_starts_with($p, $s));
	return implode('&', $params);
}

/** Formats the path to a mod page using the urlAlias of the mod if possible.
 * @param array{urlAlias : string, assetId : int} $mod
 * @return string Path to the mod page starting with the root slash.
 */
function formatModPath($mod)
{
	return $mod['urlAlias'] ? ('/'.$mod['urlAlias']) : ("/show/mod/" . $mod['assetId']);
}


function genToken()
{
	return base64_encode(openssl_random_pseudo_bytes(32));
}

function createPasswordHash($password)
{
	// http://php.net/manual/en/function.password-hash.php
	return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPasswordHash($password, $hash)
{
	return password_verify($password, $hash);
}

// NOTE(Rennorb): Mod logos older than this date are considered "legacy" and have to be formatted differently.
// :LegacyModLogos
const SQL_MOD_CARD_TRANSITION_DATE = "2025-03-10 15:50:00";

const AUDIT_LOG_KIND_LEGACY                     =  0;
//
const AUDIT_LOG_KIND_MOD_CREATE                 =  1;
const AUDIT_LOG_KIND_MOD_DELETE                 =  2;
const AUDIT_LOG_KIND_MOD_CHANGE_NAME            =  3;
const AUDIT_LOG_KIND_MOD_CHANGE_SUMMARY         =  4;
const AUDIT_LOG_KIND_MOD_CHANGE_DESCRIPTION     =  5;
const AUDIT_LOG_KIND_MOD_CHANGE_URL_ALIAS       =  6;
const AUDIT_LOG_KIND_MOD_CHANGE_TAGS            =  7;
const AUDIT_LOG_KIND_MOD_CHANGE_IMAGES          =  8;
const AUDIT_LOG_KIND_MOD_CHANGE_THUMBNAIL       =  9;
const AUDIT_LOG_KIND_MOD_CHANGE_THUMBNAIL_WEB   = 10;
const AUDIT_LOG_KIND_MOD_CHANGE_OWNER_INITIATED = 11;
const AUDIT_LOG_KIND_MOD_CHANGE_OWNER_RESOLVED  = 12;
const AUDIT_LOG_KIND_MOD_CHANGE_STATUS          = 13;
const AUDIT_LOG_KIND_MOD_CHANGE_UPLOAD_LIMIT    = 14;
const AUDIT_LOG_KIND_MOD_CHANGE_LINK            = 15;
const AUDIT_LOG_KIND_MOD_CHANGE_CATEGORY        = 16;
//...
const AUDIT_LOG_KIND_MOD_MEMBER_INVITE_INITIATED   = 20;
const AUDIT_LOG_KIND_MOD_MEMBER_INVITE_CHANGED     = 21;
const AUDIT_LOG_KIND_MOD_MEMBER_INVITE_RESOLVED    = 22;
const AUDIT_LOG_KIND_MOD_MEMBER_PERMISSION_CHANGED = 23;
const AUDIT_LOG_KIND_MOD_MEMBER_REMOVED            = 24;
//...
const AUDIT_LOG_KIND_RELEASE_CREATE             = 25;
const AUDIT_LOG_KIND_RELEASE_RETRACT            = 26;
const AUDIT_LOG_KIND_RELEASE_CHANGE_IDENTIFIER  = 27;
const AUDIT_LOG_KIND_RELEASE_CHANGE_VERSION     = 28;
const AUDIT_LOG_KIND_RELEASE_CHANGE_COMPAT      = 29;
const AUDIT_LOG_KIND_RELEASE_CHANGE_FILE        = 30; // legacy
const AUDIT_LOG_KIND_RELEASE_CHANGE_CHANGELOG   = 31;
const AUDIT_LOG_KIND_RELEASE_CHANGE_RETRACTION  = 32;
//...
const AUDIT_LOG_KIND_COMMENT_CREATE      = 40;
const AUDIT_LOG_KIND_COMMENT_DELETE      = 41;
const AUDIT_LOG_KIND_COMMENT_EDIT        = 42;
//...
const AUDIT_LOG_KIND_USER_CHANGE_BIO     = 50;
//...
const AUDIT_LOG_KIND_USER_WARN           = 55;
const AUDIT_LOG_KIND_USER_BAN            = 56;
const AUDIT_LOG_KIND_USER_REDEEM         = 57;
//...
const AUDIT_LOG_KIND_FILE_CREATE        = 65;
const AUDIT_LOG_KIND_FILE_DELETE        = 66;
//...
const AUDIT_LOG_KIND_REPORT_CREATE        = 70;
const AUDIT_LOG_KIND_REPORT_RESOLVE       = 71;
//...
// AUDIT_LOG_KIND_MAX = 256

// general:
const AUDIT_LOG_FLAG_MODACTION             = 1 << 0; // moderator initiated actions hide the specific moderator for normal users.
// Invitations can be accepted rejected or aborted:
const AUDIT_LOG_FLAG_ACCEPTED              = 0b00 << 1;
const AUDIT_LOG_FLAG_REJECTED              = 0b01 << 1;
const AUDIT_LOG_FLAG_ABORTED               = 0b10 << 1;
const AUDIT_LOG_FLAGS_MASK_RESOLUTION      = 0b11 << 1;
// invites:
const AUDIT_LOG_FLAG_WITH_EDIT_PERMISSIONS = 1 << 7;
// mod link change:
const AUDIT_LOG_FLAG_LINK_CHANGE_HOMEPAGE = 0b000 << 5;
const AUDIT_LOG_FLAG_LINK_CHANGE_SOURCE   = 0b001 << 5;
const AUDIT_LOG_FLAG_LINK_CHANGE_TRAILER  = 0b010 << 5;
const AUDIT_LOG_FLAG_LINK_CHANGE_ISSUES   = 0b011 << 5;
const AUDIT_LOG_FLAG_LINK_CHANGE_WIKI     = 0b100 << 5;
const AUDIT_LOG_FLAG_LINK_CHANGE_DONATE   = 0b101 << 5;
const AUDIT_LOG_FLAGS_MASK_LINK_CHANGES   = 0b111 << 5;
// moderation requests:
const AUDIT_LOG_FLAG_SOLVED              = 0b00 << 1;
const AUDIT_LOG_FLAG_WONT_FIX            = 0b01 << 1;
const AUDIT_LOG_FLAG_SPAM                = 0b10 << 1;

/**
 * @param int $kind AUDIT_LOG kind
 * @param int $referenceId the id of the entry in the relevant table this this log entry is referencing
 * @param string|null $info
 */
function logAuditEvent($kind, $referenceId, $info = null, $flags = 0)
{
	global $con, $user;

	$con->execute('INSERT INTO auditLogs (kind, flags, referenceId, initiatorUserId, info) VALUES (?, ?, ?, ?, ?)',
		[$kind, $flags, $referenceId, $user['userId'], $info]
	);
}

/**
 * @param string $old
 * @param string $new
 * @return string
 */
function createAuditLogDiff($old, $new)
{
	//NOTE(Rennorb): The last newline here is xdiff specific to get the last line to also properly diff.
	$diff = xdiff_string_diff($old."\n", $new."\n", 1, true);
	return $diff;
}

/**
 * @param string $raw
 * @param bool $escapeContent
 * @return string formatted html
 */
function formatAuditLogDiff($raw, $escapeContent = true)
{
	$lines = explode("\n", $raw);
	array_shift($lines);

	foreach($lines as &$line) {
		$content = $escapeContent ? escapeHtml(substr($line, 1)) : substr($line, 1);
		if(str_starts_with($line, '+')) $line = "<span class='added'>{$content}</span>";
		else if(str_starts_with($line, '-')) $line = "<span class='removed'>{$content}</span>";
		else $line = $content;
	}
	unset($line);

	return implode("\n", $lines);
}


const MODACTION_KIND_BAN    = 1;
const MODACTION_KIND_DELETE = 2;
const MODACTION_KIND_EDIT   = 3;
const MODACTION_KIND_REDEEM = 4;
const MODACTION_KIND_LOCK   = 5;
const MODACTION_KIND_WARN   = 6;


/**
 * @param int kind
 * @return string
 */
function stringifyModactionKind($kind)
{
	switch($kind) {
		case MODACTION_KIND_BAN   : return "Ban";
		case MODACTION_KIND_DELETE: return "Delete";
		case MODACTION_KIND_EDIT  : return "Edit";
		case MODACTION_KIND_REDEEM: return "Redeem";
		case MODACTION_KIND_LOCK  : return "Lock Mod";
		case MODACTION_KIND_WARN  : return "Warning";
		default: return strval($kind);
	}
}

const SQL_DATE_FOREVER = "9999-12-31";
const SQL_DATE_FORMAT = "Y-m-d H:i:s";


/**
 * @param int            $targetUserId
 * @param int            $moderatorUserId
 * @param MODACTION_KIND $kind
 * @param int            $recordId The id of the related record in the kind-specific table.
 * @param string         $until
 * @param string|null    $reason
 * @return int generated modaction id
 */
function logModeratorAction($targetUserId, $moderatorUserId, $kind, $recordId, $until, $reason)
{
	global $con;
	$con->Execute('INSERT INTO moderationRecords (targetUserId, moderatorId, kind, recordId, until, reason) VALUES (?,?,?,?,?,?)',
		[$targetUserId, $moderatorUserId, $kind, $recordId, $until, $reason]
	);
	return $con->Insert_ID();
}


function fullDate($sqldate)
{
	return date("M jS Y, H:i:s", strtotime($sqldate));
}

function timelessDate($sqldate)
{
	return date("M jS Y", strtotime($sqldate));
}

/**
 * @param string $str
 * @return DateTimeImmutable|false
 * 
 * Expects the string to be in current timezone, SQL_DATE_FORMAT.
 */
function parseSqlDateTime($str)
{
	return DateTimeImmutable::createFromFormat(SQL_DATE_FORMAT, $str);
}

/**
 * @param DateTimeInterface $date
 * @param string $format
 * @param string $forevertext
 * @return string
 * 
 * Used for formatting moderation related dates. a user might be banned "forever" which is represented as the year 9999.
 */
function formatDateWhichMightBeForever($date, $format = "M jS Y, H:i:s", $forevertext = "forever")
{
	$year = $date->format("Y"); // unfortunately no way to get the year directly.
	return str_starts_with($year, "9999") ? $forevertext : $date->format($format);
}

/**
 * @param string $date
 * @return string
 */
function formatDateRelative($sqldate)
{
	$diff = date_diff(parseSqlDateTime($sqldate), date_create_immutable());

	     if($diff->y > 0) $fmt = $diff->y === 1 ? '1 year'   : $diff->y.' years';
	else if($diff->m > 0) $fmt = $diff->m === 1 ? '1 month'  : $diff->m.' months';
	else if($diff->d > 0) $fmt = $diff->d === 1 ? '1 day'    : $diff->d.' days';
	else if($diff->h > 0) $fmt = $diff->h === 1 ? '1 hour'   : $diff->h.' hours';
	else if($diff->i > 0) $fmt = $diff->i === 1 ? '1 minute' : $diff->i.' minutes';
	else                  $fmt = $diff->s === 1 ? '1 second' : $diff->s.' seconds';

	return $diff->invert ? 'in '.$fmt : $fmt.' ago';
}

/** @obsolete */
function fancyDate($sqldate) //TODO(Rennorb): support for future dates
{
	if (empty($sqldate)) return "-";
	$timestamp = strtotime($sqldate);
	$localtimestamp = getLocalTimeStamp($timestamp);

	$seconds = time() - $timestamp;
	$strdate = date("M jS Y, H:i:s", $localtimestamp);

	if ($seconds >= 0 && $seconds < 7 * 24 * 3600) {
		$minutes = intval($seconds / 60);
		$hours = intval($seconds / 3600);
		$days = intval($seconds / 3600 / 24);

		if ($days < 1) {
			if ($seconds <= 60) {
				return '<span title="' . $strdate . '">' . $seconds . " seconds ago</span>";
			}
			if ($hours < 1) {
				if ($minutes == 1) return '<span title="' . $strdate . '">1 minute ago</span>';
				return '<span title="' . $strdate . '">' . $minutes . ' minutes ago</span>';
			}

			if ($hours == 1) return '<span title="' . $strdate . '">1 hour ago</span>';
			return '<span title="' . $strdate . '">' . $hours . " hours ago</span>";
		} else {
			if ($days == 1) return '<span title="' . $strdate . '">1 day ago</span>';
			return '<span title="' . $strdate . '">' . $days . " days ago</span>";
		}
	}

	if (date("Y", $localtimestamp) != date("Y")) {
		return '<span title="' . $strdate . '">' . date("M jS Y \\a\\t g:i A", $localtimestamp) . '</span>';
	} else {
		return '<span title="' . $strdate . '">' . date("M jS \\a\\t g:i A", $localtimestamp) . '</span>';
	}
}


function getLocalTimeStamp($timestamp)
{
	global $user, $timezones;

	$local_tz = new DateTimeZone(date_default_timezone_get());
	$localtime = new DateTime('now', $local_tz);

	//NY is 3 hours ahead, so it is 2am, 02:00
	$userzone = date_default_timezone_get();

	if ($user && !empty($timezones[$user["timezone"]])) {
		$userzone = $timezones[$user["timezone"]];
	}

	$user_tz = new DateTimeZone($userzone);
	$usertime = new DateTime('now', $user_tz);

	$local_offset = $localtime->getOffset() / 3600;
	$user_offset = $usertime->getOffset() / 3600;

	$hourdiff = $user_offset - $local_offset;

	return $timestamp + 3600 * $hourdiff;
}

/**
 * @param string $str
 * @return string
 */
function escapeStringForLikeQuery($str)
{
	return str_replace(['_', '%'], ['\_', '\%'], $str);
}

/**
 * Formats words as `+word*`, but preserves user-provided + and - prefixes, as well as quoted sections.
 * @param string $input Raw user search input.
 * @return string Boolean mode expression.
 */
function preprocessStringForFulltextQuery($input)
{
	$input = trim($input);
	if(!$input) return '';

	// https://dev.mysql.com/doc/refman/8.4/en/fulltext-stopwords.html
	// These should not be marked as required in a query. As a matter of fact, well remove them from queries as they are ignored by fulltext search.
	static $INNODB_STOPWORDS = ["a", "about", "an", "are", "as", "at", "be", "by", "com", "de", "en", "for", "from", "how", "i", "in", "is", "it", "la", "of", "on", "or", "that", "the", "this", "to", "was", "what", "when", "where", "who", "will", "with", "und", "the", "www"];

	// Split into words and quoted sections:
	$parts = preg_split('/("[^"]*")|\s+/', $input, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
	// Manually filter out "", as that  will not be filtered out by PREG_SPLIT_NO_EMPTY because it is not "empty":
	$parts = array_filter($parts, fn($p) => $p !== '""' && !in_array($p, $INNODB_STOPWORDS, true));

	foreach($parts as &$part) {
		if($part[0] === '"') continue; // don't touch quoted sections

		switch($part[0]) {
			case '+': case '-': // acceptable prefix
				if(strlen($part) === 1) $part = '"'.$part.'"';
				else {
					$end = str_ends_with($part, '*') ? -1 : null;
					$word = substr($part, 1, $end);

					$needsEscape = strpbrk($word, '+-~<>()*') !== false;
					if($needsEscape) {
						$part = $part[0].'"'.$word.'"'; // cannot *-extend a quoted string
					}
					else {
						$part = $part[0].$word.'*';
					}
				}
				break;

			case '*':
				if(strlen($part) === 1) $part = '"*"';
				break;

			default:
				$word = str_ends_with($part, '*') ? substr($part, 0, -1) : $part;

				$needsEscape = strpbrk($word, '+-~<>()*') !== false;
				if($needsEscape) {
					if(strlen($word) === 1) $part = '"'.$word.'"';
					else  $part = '+"'.$word.'"'; break; // cannot *-extend a quoted string
				}
				else {
					$part = '+'.$word.'*';
				}
				break;
		}
	}
	unset($part);

	return implode(' ', $parts);
}

/** egres encoding
 * @param string $rawHtml
 * @return string html-safe encoded version
 */
function escapeHtml($rawHtml)
{
	return htmlspecialchars($rawHtml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Inflates links and creates spoiler elements.
 * @param string $html
 */
function postprocessCommentHtml($html) //TODO(Rennorb) @cleanup: move this to ingest.
{
	// http:///..... => Create a link from it
	$html = inflateLinks($html);

	$html = preg_replace(
		[
			'#\[spoiler\]\s*(.*)\s*\[/spoiler\]#Us', // [spoiler] ... [/spoiler]  to proper html tags
			'#^\s*(?:<p>\s*</p>)+#', // strip empty leading paragraphs @brittle
			'#(?:<p>\s*</p>)+\s*$#', // strip empty trailing paragraphs @brittle
		],
		[
			'<div class="spoiler"><div class="spoiler-toggle">Spoiler!</div><div style="display: none;">\1</div></div>',
			'',
			'',
		],
		$html
	);

	return $html;
}

/** Strips leading/trailing visually-empty block elements from html using DOM.
 * @param string $html Sanitized HTML (post-htmLawed).
 * @return string
 */
function trimHtml($html)
{
	$html = trim($html);
	if(!$html) return '';

	$html = str_replace("\r\n", "\n", $html); // normalize line endings

	$doc = \Dom\HTMLDocument::createFromString('<body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR, 'UTF-8'); // :WrapUnwrapForDomParser
	$body = $doc->getElementsByTagName('body')->item(0);
	if(!$body) return '';

	$trimmed  = _trimEmptyEdgeNodes($body, true);
	$trimmed |= _trimEmptyEdgeNodes($body, false);

	if(!$trimmed) return $html;

	$result = $doc->saveHtml($body);
	return $result ? substr($result, 6, -7) : ''; // :WrapUnwrapForDomParser
}

/** Removes visually-empty nodes from one end of a container.
 * @param \Dom\Node $node
 * @param bool $fromStart true = trim leading, false = trim trailing.
 * @return bool true if anything was removed.
 */
function _trimEmptyEdgeNodes($node, $fromStart)
{
	$trimmed = false;
	while($node->hasChildNodes()) {
		$child = $fromStart ? $node->firstChild : $node->lastChild;

		if(_isVisuallyEmpty($child)) {
			$node->removeChild($child);
			$trimmed = true;
			continue;
		}

		$trimmed |= _trimEmptyEdgeNodes($child, $fromStart);

		break;
	}
	return $trimmed;
}

/**
 * @param \Dom\Node $node
 * @return bool
 */
function _isVisuallyEmpty($node)
{
	switch($node->nodeType) {
		case XML_TEXT_NODE:
			return preg_match('/^[\s\pC]*$/u', $node->textContent);

		case XML_ELEMENT_NODE:
			switch($node->nodeName) {
				// "empty" nodes that are not visually empty:
				case 'IMG': case 'IFRAME': case 'HR':
					return false;

				default:
					if(!$node->hasChildNodes()) return true;

					foreach($node->childNodes as $child) {
						if(!_isVisuallyEmpty($child)) return false;
					}

					return true;
			}

		default:
			return false;
	}
}

/** Inflates links in text and anchor tags into iframes, images and/or anchor tags depending on the url.
 * @param string $html
 */
function inflateLinks($html)
{
	$doc = \Dom\HTMLDocument::createFromString('<body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR, 'UTF-8'); // :WrapUnwrapForDomParser
	$body = $doc->getElementsByTagName('body')->item(0);
	if(!$body) return $html;

	_inflateWalker($body);
	$result = $doc->saveHtml($body);
	return $result ? substr($result, 6, -7) : ''; // :WrapUnwrapForDomParser
}

const URL_REGEX = '|https?://[\w.@:/\[\]!$&\'"()*+\-,;%=#?]+|';

/** @param \Dom\Node $node */
function _inflateWalker($node)
{
	$toReplace = [];

	foreach($node->childNodes as $child) {
		if($child->nodeType === XML_TEXT_NODE) {

			$didMatch = false;
			$newHtml = '';
			$text = $child->textContent; // this is decoded, so we need to re-encode all the parts that are not part of the detected url.
			for($offset = 0; $offset < strlen($text); ) {
				if(preg_match(URL_REGEX, $text, $matches, PREG_OFFSET_CAPTURE, $offset)) {
					$prefixLen = $matches[0][1] - $offset;
					if($prefixLen > 0)  $newHtml .= escapeHtml(substr($text, $offset, $prefixLen));

					$newHtml  .= _inflateLink($matches[0][0], true);
					$offset = $matches[0][1] + strlen($matches[0][0]);

					$didMatch = true;
				}
				else {
					break;
				}
			}
			if($offset < strlen($text) && $didMatch) { // Only need to do this if there were actual matches, otherwise don't bother.
				$newHtml .= escapeHtml(substr($text, $offset));
			}

			if($didMatch) {
				$d = \Dom\HTMLDocument::createFromString($newHtml, LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR, 'UTF-8');

				$frag = $node->ownerDocument->createDocumentFragment();
				foreach($d->childNodes as $c) {
					$frag->appendChild($frag->ownerDocument->importNode($c, true));
				}
				//NOTE(Rennorb): Since we might turn the text node into multiple other nodes we cannot directly insert these new nodes while itterating.
				// That would likely invalidate the iterator and/or skip children. We store the replacements instead and itterate over them after we inspected all children.
				// We also cannot loop over the nodes in reverse, because that apparently doesnt work for DOMNodeList's.
				$toReplace[] = [$child, $frag];
			}
			continue;
		}

		if($child->nodeType === XML_ELEMENT_NODE) {
			if($child->nodeName === 'A') {
				if(count($child->childNodes) < 2) {
					$link = $child->attributes->getNamedItem('href');
					if($link) $link = $link->textContent;

					if(!$link) {
						if(preg_match(URL_REGEX, $child->textContent, $matches))
							$link = $matches[0];
					}

					if($link) {
						$newHtml = _inflateLink($link, false);
						if($newHtml) {
							$d = \Dom\HTMLDocument::createFromString($newHtml, LIBXML_HTML_NOIMPLIED | LIBXML_NOERROR, 'UTF-8');
							// This is always one-to-one, so we can directly replace it.
							$node->replaceChild($node->ownerDocument->importNode($d->firstChild, true), $child);
						}
					}
				}
				continue;
			}
			else if(($userHash = $child->attributes->getNamedItem('data-user-hash')) && preg_match('/[a-z0-9]{20}/', $userHash->value)) {
				//NOTE(Rennorb): unfortunately, we cant just rename the node, so we have to copy the data onto another one.
				$replacement = $child->ownerDocument->createElement('a');
				$replacement->setAttribute('class', $child->attributes->getNamedItem('class')->value);
				$replacement->setAttribute('data-user-hash', $userHash->value);
				$replacement->setAttribute('href', '/show/user/'.$userHash->value);
				$replacement->textContent = $child->textContent;
				$toReplace[] = [$child, $replacement];
				continue;
			}
		}

		_inflateWalker($child); // recurse
	}

	foreach($toReplace as [$n, $r]) {
		$n->parentNode->replaceChild($r, $n);
	}
}

//TODO(Rennorb): Transform this into a preprocessing + migration function for the old data. Having to run this on every render is quite bad.
/** Inflates a link into html. Always wrapped in a singular node.
 * @param string $link
 * @param bool   $wrapUnmatchedLink Wrap links that do not have special treatment with anchor tags.
 * @return string|false
 */
function _inflateLink($link, $wrapUnmatchedLink)
{
	if($embedUrl = bilibiliEmbedUrl($link)) {
		return '<iframe width="100%" height="315" src="'.escapeHtml($embedUrl).'" allowfullscreen loading="lazy"></iframe>';
	}

	// https://youtu.be/XNV8SaaDi0o?si=ecgbd8PE_vfFKSDi
	// https://www.youtube.com/watch?v=vkSP1pNpfEQ&list=PLMWVmegrv0fqF7kQGkQU-d_SBffJUjWIhyou
	// https://youtu.be/fo1-OcWmJDM
	if(preg_match('#youtu(?:be.\w+/.+?v=|\.be/)([\w\-]+)#', $link, $matches)) {
		$ytid = $matches[1]; // @security: The id is alphanumeric and therefore inert
		return "<iframe width='100%' height='315' src='https://www.youtube.com/embed/{$ytid}?rel=0&amp;showinfo=0&amp;color=orange&amp;iv_load_policy=3' frameborder='0' allowfullscreen loading='lazy' allow='encrypted-media; picture-in-picture; web-share; clipboard-write'></iframe>";
	}

	$urlParts = parse_url($link);
	$path = $urlParts['path'] ?? '';
	$relAttr = empty($urlParts['host']) || str_ends_with($urlParts['host'], 'vintagestory.at') ? '' : ' rel="nofollow external"';

	$lastDot = strrpos($path, '.');
	if($lastDot !== false && $lastDot + 1 < strlen($path)) {
		if(in_array(substr($path, $lastDot + 1), ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'])) {
			$safeLink = str_replace("'", "%27", $link); // @security: We escape the single quote to prevent the link form being able to escape the href in the anchor tag.
			return "<a target='_blank'{$relAttr} href='$safeLink'><img src='$safeLink' alt='' /></a>";
		}
	}

	if(!$wrapUnmatchedLink) return false;

	$safeLink = str_replace("'", "%27", $link); // @security: We escape the single quote to prevent the link form being able to escape the href in the anchor tag, but we cannot use htmlspecialchars since we need an actual link.
	$content = escapeHtml($link);
	return "<a target='_blank'{$relAttr} href='$safeLink'>$content</a>";
}


/**
 * Splits of the last extension from a path, gives back the whole path without extension and the extension.
 * More light-weight than pathinfo.
 * 
 * @param string $path
 * @param string &$out_noext
 * @param-out string $out_noext
 * @param string &$out_ext
 * @param-out string $out_ext
 */
function splitOffExtension($path, &$out_noext, &$out_ext)
{
	$lastdot = strrpos($path, '.');
	if($lastdot === false) {
		$out_noext = $path;
		$out_ext = '';
	}

	$out_noext = substr($path, 0, $lastdot);
	$out_ext = substr($path, $lastdot + 1);
}


// Loads after other function deffinitions so we can use them during global userstate init.
require(SRC_ROOT.'/lib/user.php');


if(CDN == 'bunny') {
	require(SRC_ROOT.'/lib/cdn/bunny.php');
}
else {
	require(SRC_ROOT.'/lib/cdn/none.php');
}


/**
 * Formats a download tracking link to the file.
 * This url is meant to enforce that the enduser gets prompted to download the file, as compared to a "normal" link which might just display the file in browser as well as tracking that download (-attempt).
 * 
 * @param array{name:string, fileId:int} $file
 * @return string
 */
function formatDownloadTrackingUrl($file)
{
	$escapedName = urlencode($file['name']);
	return "https://{$_SERVER['SERVER_NAME']}/download/{$file['fileId']}/{$escapedName}";
}

/**
 * Formats a local download tracking slug to the file.
 * This url slug is meant to enforce that the enduser gets prompted to download the file, as compared to a "normal" link which might just display the file in browser as well as tracking that download (-attempt).
 * 
 * @param array{name:string, fileId:int} $file
 * @return string
 */
function formatDownloadTrackingSlug($file)
{
	$escapedName = urlencode($file['name']);
	return "/download/{$file['fileId']}/{$escapedName}";
}

/**
 * Formats a download tracking link to the file if the extension is not one of the image types we support.
 * In that case this url is meant to enforce that the enduser gets prompted to download the file, as compared to a "normal" link which might just display the file in browser as well as tracking that download (-attempt).
 * Otherwise this just returns the cdn download url without tracking.
 * This is meant specifically for the purpose of the asset file attachement; open images in browser, download everything else and track the download.
 * 
 * @param array{name:string, fileId:int, ext:string, cdnPath:string} $file
 * @return string
 */
function maybeFormatDownloadTrackingUrlDependingOnFileExt($file)
{
	switch($file['ext']) {
		case 'png': case 'jpg': case 'gif': case 'webp':
			return formatCdnDownloadUrl($file);

		default:
			return formatDownloadTrackingSlug($file);
	}
}

const HTTP_CREATED               = 201;
const HTTP_FOUND                 = 302;
const HTTP_BAD_REQUEST           = 400;
const HTTP_UNAUTHORIZED          = 401;
const HTTP_FORBIDDEN             = 403;
const HTTP_NOT_FOUND             = 404;
const HTTP_WRONG_METHOD          = 405;
const HTTP_CONFLICT              = 409;
const HTTP_GONE                  = 410;
const HTTP_TOO_MANY_REQUESTS     = 429;
const HTTP_INTERNAL_ERROR        = 500;
const HTTP_NOT_IMPLEMENTED       = 501;
const HTTP_SERVICE_UNAVAILABLE   = 503;

/** Shows an error page based on the http error code and reason message. 
 * This function terminates execution.
 * @param int $errorCode
 * @param string $reason
 * @param bool|null $goBugRennorb Use `null` to pick a default based on the `$errorCode`, `bool` to overwrite the default.
 * @param bool $rawReason If set to `true` prevents htmlescaping the reason. Only use if neccesary and never with user input.
 */
function showErrorPage($errorCode, $reason = '', $goBugRennorb = null, $rawReason = false)
{
	global $view;

	switch($errorCode) {
		case HTTP_BAD_REQUEST:
			$statusMessage = '400 - The request was malformed.';
			if($goBugRennorb === null) $goBugRennorb = true;
			break;
		case HTTP_UNAUTHORIZED:
			$statusMessage = '401 - You need to log in.';
			break;
		case HTTP_FORBIDDEN:
			$statusMessage = '403 - You do not have sufficient permissions to perform this action.';
			break;
		case HTTP_NOT_FOUND:
			$statusMessage = '404 - Requested page was not found.';
			break;
		case HTTP_GONE:
			$statusMessage = '410 - Gone.';
			break;
		case HTTP_INTERNAL_ERROR:
			$statusMessage = '500 - Internal server error.';
			if($goBugRennorb === null) $goBugRennorb = true;
			break;
		case HTTP_NOT_IMPLEMENTED:
			$statusMessage = '501 - This is not (yet) implemented.';
			break;
		case HTTP_SERVICE_UNAVAILABLE:
			$statusMessage = '503 - Service currently unavailable.';
			break;

		default:
			$statusMessage = $errorCode.' - Unknown error.';
			if($goBugRennorb === null) $goBugRennorb = true;
	}

	http_response_code($errorCode);

	$view->assign('headerHighlight', null, null, true);
	$view->assign('goBugRennorb', $goBugRennorb);
	$view->assign('statusMessage', $statusMessage);
	$view->assign('reason', $reason, null, $rawReason);
	$view->display('error');
	exit();
}

/** Terminates execution. */
function showReadonlyPage()
{
	global $view;

	header('Retry-After: 1800', true, HTTP_SERVICE_UNAVAILABLE); // 30 min

	$view->assign('headerHighlight', null, null, true);
	$view->assign('goBugRennorb', false, null, true);
	$view->assign('statusMessage', "Service Unavailable", null, true);
	$view->assign('reason', "We are currently in readonly mode.", null, true);
	$view->display('error');
	exit();
}


const FOLLOW_FLAG_CREATE_NOTIFICATIONS = 1 << 0;
//const FOLLOW_FLAG_SEND_MAIL          = 1 << 1; // @unused, for later mail sending feature



const HEADER_HIGHLIGHT_HOME          = 1;
const HEADER_HIGHLIGHT_MODS          = 2;
const HEADER_HIGHLIGHT_TWEAKS        = 3;
const HEADER_HIGHLIGHT_SUBMIT_MOD    = 4;
const HEADER_HIGHLIGHT_NOTIFICATIONS = 5;
const HEADER_HIGHLIGHT_ADMIN_TOOLS   = 6;
const HEADER_HIGHLIGHT_CURRENT_USER  = 7;


const TAG_KIND_PREDEFINED   = 2;
const TAG_KIND_USER_DEFINED = 3;

// A game mod and server tweak share a lot of logic.
// CATEGORY_GAME_MOD & CATEGORY__MASK === CATEGORY_SERVER_TWEAK & CATEGORY__MASK
const CATEGORY__MASK = 0b01111111;

const CATEGORY_NOT_SPECIFIED = 0; // Used to force the user to select something, not a valid value in the db.
const CATEGORY_GAME_MOD      = 1;
const CATEGORY_EXTERNAL_TOOL = 2;
const CATEGORY_OTHER         = 3;
const CATEGORY_SERVER_TWEAK  = CATEGORY_GAME_MOD | (1 << 7);


/**
 * @param int $category
 * @return string
 */
function stringifyCategory($category)
{
	switch($category) {
		case CATEGORY_GAME_MOD:      return 'Mod';
		case CATEGORY_EXTERNAL_TOOL: return 'External Tool';
		case CATEGORY_OTHER:         return 'Other';
		case CATEGORY_SERVER_TWEAK:  return 'Server Tweak';
		default: return strval($category);
	}
}

const ASSETTYPE_MOD = 1;
const ASSETTYPE_RELEASE = 2;

const STATUS_DRAFT                  = 1;
const STATUS_RELEASED               = 2;
const STATUS_LOCKED                 = 4;
const STATUS_LOCKED_KEEP_API_ACCESS = 5;

/**
 * @param int $status
 * @return string
 */
function stringifyStatus($status)
{
	switch($status) {
		case STATUS_DRAFT:                  return 'Draft';
		case STATUS_RELEASED:               return 'Releasesd';
		case STATUS_LOCKED:                 return 'Locked';
		case STATUS_LOCKED_KEEP_API_ACCESS: return 'Locked';
		default: return strval($status);
	}
}


if(!defined('INPUT_REQUEST')) define('INPUT_REQUEST', 99);

require(SRC_ROOT.'/lib/upload-limits.php');

/** @return bool */
function isTouchPlatform()
{
	return preg_match('/i(?:phone|pod|pad)|android|blackberry|mobile/i', $_SERVER['HTTP_USER_AGENT']);
}

/** @return bool */
function isTVPlatform()
{
	return preg_match('/webos|apple(?:tv| tv)|aft|roku|smart(?:tv|-tv| tv)/i', $_SERVER['HTTP_USER_AGENT']);
}
