<?php

declare(strict_types=1);

use scpp\compiler\{Destination_Plan, Library_Build, Lowering_Publication, Native_Target, Program_Frontend, native_toolchain_configuration};

// Observe common lowering using the installed SDK configuration, without publishing product files.
[, $sdk, $project, $work, $variant] = $argv;
$compiler = "$sdk/compiler";
require_once "$compiler/boot.php";
require_once "$compiler/host/native_build.php";
require_once "$compiler/host/library.php";
require_once "$compiler/05_backend/emit_llvm/program.php";

$flags = match ($variant) {'debug' => ['-O0', '-g'], 'release' => ['-O2']};
$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>$flags], default_collections: true);
$facts = "$compiler/metadata/linux-x86_64.json";
$config->bind_sdk($facts, "$work/native");
$result = $config->with_storage(static function () use ($config, $facts, $project, $work): array {
	$libraries = new Library_Build($config, $facts, "$work/generated/dependencies", true, true);
	$session = $libraries->session($project, "$work/generated");
	$program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
	$publication = new Lowering_Publication($program, Destination_Plan::select($program, []));
	$path = basename($project).'/main.phs';
	$unit = $publication->finish()[$path] ?? throw new LogicException('Expected an application source unit');
	$plans = [];
	foreach ($unit->algorithms as $name=>$plan) {
		$plans[$name] = ['symbol'=>'fn_'.$plan->tagged_link_name(), 'record'=>$plan->record !== null,
			'ordered_projections'=>array_keys($plan->projections()), 'destinations'=>(object)$plan->destinations,
			'scratch_places'=>$plan->record?->scratch_places,
			'scratch_limits'=>(object)($plan->record?->limits ?? [])];
	}
	$routes = [];
	foreach ($program->files as $key=>$file) {
		if ($key !== $path) continue;
		foreach ($file->generic_methods() as $method) if (!$method->shared_body) $routes[] = $method->name();
		foreach ($file->functions() as $family) if ($family->is_generic_template()) {
			foreach ($file->generic_implementations($family) as $implementation) {
				if (!$implementation->shared_body) $routes[] = $implementation->name();
			}
		}
	}
	return ['plans'=>(object)$plans, 'concrete'=>$routes];
});
echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
