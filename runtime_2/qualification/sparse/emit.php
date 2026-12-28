<?php

declare(strict_types=1);
namespace scpp\compiler;

[, $stage, $project, $out, $mode] = $argv;
$root = "$stage/compiler";
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/lowering/scalars.php";
require_once "$root/05_backend/emit_llvm_2/renderer.php";

$provider = dirname(__DIR__, 3) . '/compiler/tests/compiler_capabilities/rt2/provider/table.phs';
$exact = str_replace('export data struct SparseProbe', 'data struct SparseProbe', file_get_contents($provider));
$cursor = in_array($mode, ['cursor', 'cursor-denied', 'cursor-no-storage'], true);
if ($cursor) $exact = str_replace('    public function next_live(', file_get_contents(__DIR__ . '/capacity.phs') . '    public function next_live(', $exact);
if ((!$cursor && $mode !== 'trusted' && $mode !== 'denied') || file_get_contents("$project/table.phs") !== $exact) {
	throw new \RuntimeException('Expected the checked-in private SparseProbe qualification source');
}

$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']]);
$facts = "$root/metadata/linux-x86_64.json";
$config->bind_sdk($facts, $out);
try {
	$config->with_storage(static function () use ($config, $facts, $project, $out, $mode) {
		$libraries = new Library_Build($config, $facts, "$out/dependencies", true);
		$session = $libraries->session($project, $out);
		$provider = $session->entry->sources['table.phs'];
		$session->authorize_buffer_operations($provider);
		if (in_array($mode, ['cursor', 'cursor-no-storage'], true)) $session->authorize_sparse_cursor($provider);
		$program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
		$units = (new Lowering_Publication($program))->finish();
		$sparse = in_array($mode, ['trusted', 'cursor'], true) ? new llvm2_sparse_scope($units) : null;
		$emitted /** array<string,string> */ = [];
		foreach ($units as $source => $unit) {
			$emitted[basename($source)] = (new Llvm2_Renderer(trusted_sparse: $sparse))->render($unit, $source);
		}
		foreach ($emitted as $name => $ir) {
			Library_Build::write("$out/$name.ll", $ir);
		}
	});
}
catch (\RuntimeException|diagnostic $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
