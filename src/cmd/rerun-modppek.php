<?php

require(__DIR__.'/_preamble.php');
/**
 * @var object $con
 */

set_time_limit(0);

require(SRC_ROOT.'/lib/modinfo.php');

set_error_handler( // Promote 404 warnings to errors so they can be caught.
	function($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); },
	E_WARNING
);

$skipToModId = 0;
$reuseOneFile = false;


echo "Running modpeek on the latest releases of each mod...\n";
echo "Fetching Rows...\n";

$sqlWhere = $skipToModId ? "AND r1.modId >= $skipToModId" : '';

$latestReleases = $con->execute(<<<SQL
	SELECT r1.releaseId, r1.version, r1.identifier, f.fileId, f.size, f.cdnPath, f.name, r1.modId
	FROM modReleases r1
	LEFT JOIN modReleases r2 ON r2.identifier = r1.identifier AND r2.`version` < r1.`version`
	JOIN mods m ON m.modId = r1.modId
	JOIN files f ON r1.assetId = f.assetId AND f.cdnPath IS NOT NULL
	WHERE (m.category & 0b01111111) = 1 AND r2.releaseId IS NULL AND r1.status = 3 -- 1 = CATEGORY_MOD, 3 = RELEASE_STATUS_RELEASED
		$sqlWhere
	ORDER BY r1.ModId ASC
SQL);


$tmpPath = sys_get_temp_dir().'/moddb_files';
$tmpFilePath = tempnam($tmpPath, '');

echo "Processing...\n";

$i = 1;
$count = $latestReleases->recordCount();
foreach($latestReleases as $release) {
	$url = formatCdnUrlFromCdnPath($release['cdnPath']);

	echo "\t M#{$release['modId']} R#{$release['releaseId']} ($i / $count): {$release['identifier']}: Downloading... ";

	try {
		$stream = fopen($url, 'rb');
	}
	catch(Exception $ex) {
		echo $ex->getMessage();
		continue;
	}

	if(!$reuseOneFile) {
		$tmpFilePath = tempnam($tmpPath, '');
		splitOffExtension($release['name'], $_, $ext);
		$tmpFilePath .= '.'.$ext;
	}
	file_put_contents($tmpFilePath, $stream);

	fclose($stream);

	if($release['size'] === 0) {
		echo "Updating Size... ";
		$con->execute('UPDATE files SET `size` = '.filesize($tmpFilePath).' WHERE fileId = '.$release['fileId']);
	}

	echo "Peeking... ";

	
	$ok = modpeek($tmpFilePath, $modInfo);
	$con->execute(
		'UPDATE modPeekResults
			SET errors = ?, modIdentifier = ?, modVersion = ?, type = ?, side = ?, requiredOnClient = ?, requiredOnServer = ?, networkVersion = ?, capabilities = ?, description = ?, website = ?, iconPath = ?, rawAuthors = ?, rawContributors = ?, rawBackgroundPaths = ?, rawDependencies = ?, rawReflections = ?
			WHERE fileId = '.$release['fileId'],
		[$modInfo['errors'], $modInfo['id'], $modInfo['version'], $modInfo['type'], $modInfo['side'], $modInfo['requiredOnClient'], $modInfo['requiredOnServer'], $modInfo['networkVersion'], $modInfo['capabilities'], $modInfo['description'], $modInfo['website'], $modInfo['iconPath'], $modInfo['rawAuthors'], $modInfo['rawContributors'], $modInfo['rawBackgroundPaths'], $modInfo['rawDependencies'], $modInfo['rawReflections']]
	);

	echo "Done.\n";

	$i++;
}

echo "All Done.\n";
