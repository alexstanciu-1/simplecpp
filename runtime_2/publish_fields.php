<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";

try {
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	$defaults = $runtime['defaults'] ?? [];
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| !is_array($defaults) || !array_is_list($defaults)
		|| array_any($defaults, static fn($alias) => !is_string($alias) || $alias === '')) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}

	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/fields-build';
	$source = "$work/source";
	$output = "$catalog/fields";
	if (!is_dir($source) && !mkdir($source, 0777, true)) throw new \RuntimeException('Cannot stage the Runtime 2 fields sources');
	foreach (['module.json'=>__DIR__ . '/fields/module.json', 'roles.phs'=>__DIR__ . '/fields/roles.phs',
		'validate_utf8.phs'=>__DIR__ . '/fields/validate_utf8.phs',
		'content_digest.phs'=>__DIR__ . '/fields/content_digest.phs',
		'document_utf8.phs'=>__DIR__ . '/json/document_utf8.phs', 'fields.phs'=>"$catalog/collections/fields.phs"] as $name => $input) {
		$contents = @file_get_contents($input);
		if ($contents === false) throw new \RuntimeException("Missing Runtime 2 fields source $name");
		Library_Build::write("$source/$name", $contents);
	}
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->authorize_field_failures($session->entry->sources['fields.phs']);
		$session->authorize_field_value_error($session->entry->sources['roles.phs']);
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-fields', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_fields($package);
	$runtime['modules']['fields'] = 'fields';
	$runtime['defaults'] = array_values(array_unique([...$defaults, 'fields']));
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
