<?php
declare(strict_types=1);

namespace scpp\coverage;

// R03 uses the reviewed source and outcome tables independently of the compiler.
$rules = 'compiler/tests/compiler_capabilities/scalar_writes';
foreach (['cases', 'plain', 'native', 'carriers', 'states'] as $file) require_once "$rules/$file.php";

$states = state_table();
$cases = [];
foreach (PLACES as $place) {
	foreach (['before', 'overflow', 'same-width', 'divide', 'extract-byte'] as $kind) {
		$id = "$kind.$place";
		$cases["H01.$id"] = $states[$id];
	}
	foreach (['present.bool', 'empty.int', 'signed-overflow.int8', 'active.result<?int>.absent',
		'active.result_or_false<int>.false', 'active.result_or_bool<int>.true'] as $key) {
		[$kind, $type] = explode('.', $key, 2);
		$id = "$kind.$place.$type";
		$cases["H01.$id"] = $states[$id];
	}
}
foreach ($states as $id => $case) {
	if (str_starts_with($id, 'alias.') || str_starts_with($id, 'owner.')) $cases["H02.$id"] = $case;
}
check(count($cases) === 106, 'Missing write or alias coverage');
module($cases, $argv[1], 'numeric');
$restricted = restricted_cases();
$rejections = [];
foreach (PROTOCOLS as $protocol) {
	foreach (['struct', 'class', 'static', 'ref', 'global'] as $place) {
		$id = "$place.$protocol<?int>";
		$rejections["H04.$id"] = $restricted[$id];
	}
	$id = "result.$protocol<int>.=";
	$rejections["H04.$id"] = $restricted[$id];
}
echo json_encode([$cases, $rejections], JSON_THROW_ON_ERROR);
