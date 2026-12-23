<?php

declare(strict_types=1);
namespace scpp\compiler;

// The isolated compiler carries the two extra declarations. No provider, module
// manifest or SDK grant is installed for them by this preflight.
[, $trial] = $argv;
require_once "$trial/compiler/boot.php";
require_once "$trial/compiler/host/sdk.php";
require_once "$trial/compiler/05_backend/lowering/scalars.php";
require_once 'runtime_next/string/resources.php';

[$plan] = sdk_runtime_plan($trial);
$headers = $fields = [];
foreach (['fcgi' => ['fcgi_listener', 'fcgi_exchange', 'fcgi_request'], 'webview' => ['webview']] as $alias => $types) {
	$operations = array_keys($plan['resource_modules'][$alias]['ops']);
	[$files, $keys] = sdk_resource_files($plan, $alias, $types, $operations);
	$profile = Sdk_Modules::profile($alias, $keys);
	$expected = $alias === 'fcgi' ? 12 : 13;
	if (count($profile) !== $expected) throw new \RuntimeException("Check $alias declaration coverage");
	foreach ($files as $name => $bytes) {
		if (!str_starts_with($name, 'public/')) continue;
		$header = substr($name, strlen('public/'));
		$path = "$trial/$name";
		if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
		file_put_contents($path, $bytes);
		$headers[] = "#include <$header>\n";
	}
	if ($alias === 'fcgi') {
		// Isolate the generated wrappers from the native listener/exchange
		// destructors, which require the external FastCGI request state.
		$code = strstr($files['private/fcgi_values.hpp'], '#include "string_list.hpp"');
		if ($code === false) throw new \RuntimeException('Missing request list projections');
		file_put_contents("$trial/projections.inc", $code);
		foreach (['header_names', 'header_values'] as $name) {
			$row = $profile["field:fcgi_request:$name"] ?? null;
			if (($row['slot'] ?? null) !== 'string') throw new \RuntimeException("Missing request field $name");
			$fields[] = "constexpr auto read_$name = &{$row['symbol']};\n";
		}
	}
}
file_put_contents("$trial/declarations.hpp", implode('', $headers));
file_put_contents("$trial/fields.inc", implode('', $fields));
