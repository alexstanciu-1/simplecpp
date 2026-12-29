<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";


/** Stage the authored regex module and the checked-in Unicode 14 raw pattern as a source literal. */
function runtime_regex_source(string $work): string
{
	$root = __DIR__ . '/regex';
	$manifest = $root . '/' . (inline_box_type_definition::has_private_packed_history()
		? 'module_packed_history.json' : 'module.json');
	$data = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	$pattern = '';
	$rows = file($root . '/grapheme_pattern.inc', FILE_IGNORE_NEW_LINES);
	if (!$rows || !str_contains($rows[0], 'Unicode 14.0.0')) throw new \RuntimeException('Expected the pinned Unicode 14 grapheme pattern');
	foreach ($rows as $line) {
		if (str_starts_with($line, '//')) continue;
		if (!preg_match('/^R"ucd\((.*)\)ucd"$/D', $line, $match)) {
			throw new \RuntimeException('Unrecognized pinned Unicode grapheme pattern literal');
		}
		$pattern .= $match[1];
	}
	if ($pattern === '') throw new \RuntimeException('Empty pinned Unicode grapheme pattern');
	$source = "$work/source";
	if (!is_dir($source) && !mkdir($source, 0777, true)) throw new \RuntimeException('Cannot stage the Regex source package');
	foreach ($data['sources'] as $name) {
		$contents = $name === 'grapheme_pattern.phs'
			? "namespace regex;\nfunction grapheme_pattern(): string { return "
				. json_encode('~' . $pattern, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "; }\n"
			: file_get_contents("$root/$name");
		Library_Build::write("$source/$name", $contents);
	}
	Library_Build::write("$source/module.json", file_get_contents($manifest));
	return "$source/module.json";
}

try {
	if ($argc !== 1) throw new \RuntimeException('Expected the staged Runtime 2 regex publisher without arguments');
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules']['regex'] ?? 'regex') !== 'regex') throw new \RuntimeException('Expected an available staged regex catalog entry');
	Llvm2_Target::regex_pcre2_captures();
	Llvm2_Target::regex_pcre2_names();
	Llvm2_Target::regex_pcre2_repeat();
	Llvm2_Target::regex_pcre2_jit();
	Llvm2_Target::regex_preg_diagnostics();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$found = Native_Build::execute([$clang, "--target=$target", '-print-file-name=libpcre2-8.a'], __DIR__);
	$engine = $found->exit_code === 0 ? realpath(trim($found->stdout)) : false;
	if (!$engine || !is_file($engine)) throw new \RuntimeException('Expected a local PCRE2-8 development archive');
	$work = __DIR__ . '/regex-build';
	if (!is_dir($work) && !@mkdir($work)) throw new \RuntimeException('Cannot stage the regex qualification');
	$engine_bytes = file_get_contents($engine);
	if ($engine_bytes === false) throw new \RuntimeException('Cannot read the local PCRE2-8 development archive');
	$archive = "$work/" . hash('sha256', $engine_bytes) . '.a';
	Library_Build::write($archive, $engine_bytes);
	$probe = "$work/abi";
	$built = Native_Build::execute([$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		__DIR__ . '/regex/abi.c', $archive, '-o', $probe], __DIR__);
	if ($built->exit_code !== 0 || Native_Build::execute([$probe], $work)->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 PCRE2-8 boundary\n" . $built->stderr);
	}
	$output = dirname($catalog) . '/regex';
	$prepared = "$work/package";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = "$root/metadata/linux-x86_64.json";
	$manifest = runtime_regex_source($work);
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $archive, $manifest) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($manifest, $work);
		$session->type_availability->bind_runtime_regex_engine();
		$session->entry->dependencies['runtime-regex-pcre2'] = new module('runtime-regex-pcre2', $work, artifacts: [$archive]);
		return $libraries->publish($session, $work, $prepared);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-regex', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_regex($package);
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || realpath($generation) !== $generation) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 regex generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	Library_Build::write("$generation/LICENSE.unicode.txt", file_get_contents(__DIR__ . '/regex/LICENSE.unicode.txt'));
	library_package::load($output, 'runtime-regex', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['regex'] = 'regex';
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
