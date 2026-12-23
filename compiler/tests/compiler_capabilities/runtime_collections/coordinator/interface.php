<?php

declare(strict_types=1);

// Construct a well-pinned but inconsistent local test publication. The loader
// must reject its evidence before attempting a native call.
[, $directory, $case] = $argv;
$manifest = json_decode(file_get_contents("$directory/module.json"), true, flags: JSON_THROW_ON_ERROR);
$original = "$directory/" . $manifest['publication'];
$api = json_decode(file_get_contents("$original/interface.json"), true, flags: JSON_THROW_ON_ERROR);
$record = &$api['records']['RuntimeHash'];
$projection = &$record['methods']['put']['projection'];
switch ($case) {
	case 'field': $record['fields']['hashes'] = 'byte'; break;
	case 'binder': $projection['vectors']['hashes'] = 1; break;
	case 'policy':
		unset($projection['providers']['hash1']);
		$projection['providers']['hash0'] = [0, 'hashing'];
		break;
	case 'slot': $projection['providers']['layoutword'] = ['word']; break;
	default: throw new InvalidArgumentException($case);
}
$bytes = json_encode($api, JSON_THROW_ON_ERROR);
$manifest['publication'] = hash('sha256', $bytes);
$destination = "$directory/" . $manifest['publication'];
mkdir($destination);
foreach ($api['archives'] as $name) link("$original/$name.a", "$destination/$name.a");
file_put_contents("$destination/interface.json", $bytes);
file_put_contents("$directory/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
