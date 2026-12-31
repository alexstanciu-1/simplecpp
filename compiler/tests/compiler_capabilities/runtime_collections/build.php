<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/provider.php';
require_once __DIR__ . '/../../../host/native_build.php';
require_once __DIR__ . '/../../../host/library.php';

// The reference ABI uses its own text provider and error bindings. The production SDK
// would also supply its own collections archive, conflicting with the provider under test.
[, $path, $facts, $generated, $native, $configuration, $backend] = $argv;
$llvm = $backend === 'llvm';
Generic_Policy::select_compact(true);
try {
	$config = Native_Build::configuration($configuration, $llvm);
	$builder = new Library_Build($config, $facts, "$generated/dependencies", $llvm);
	if ($path === 'lib') {
		$report = $builder->publish(collection_fixture($path), $generated, $native);
	} else {
		// Isolate the source provider just as Library_Build does for ordinary dependencies.
		$publish = static function (string $manifest, string $name) use ($builder, $generated): library_package {
			$base = "$generated/dependencies/" . hash('sha256', $manifest);
			$result = $builder->publish(collection_fixture($manifest), "$base/work", "$base/package");
			return library_package::load(realpath("$base/package"), $name, basename(dirname($result['interface'])));
		};
		$session = (new Module_Loader(source_library: $publish))->load($path, $generated);
		if ($llvm) {
			require_once __DIR__ . '/../../../host/llvm_build.php';
			$build = Project_Compiler::llvm_report($path, $facts, $generated, false, [], $session);
			$report = $build->fields(json_changes: true);
			$report['native'] = Llvm_Build::run($generated, $native, $config, $facts, $build->llvm_identity);
		} else {
			Native_Build::check_dependencies($session);
			$build = (new Project_Compiler())->project_report($session, $facts, $generated, false, []);
			$report = $build->with_native(Native_Build::report($generated, $native, $config))->fields(json_changes: true);
		}
	}
	echo json_encode($report, JSON_THROW_ON_ERROR), "\n";
	exit($report['native']['exit_code'] ?? 0);
}
catch (\RuntimeException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
