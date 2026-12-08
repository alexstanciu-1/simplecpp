<?php

declare(strict_types=1);

use scpp\compiler\{Cpp_Bundle, Module_Loader, Project_Changes, bundle_field_writer, cpp_published_inventory, project_input_snapshot, project_module_inputs};
[$script, $boot, $step, $app, $facts, $out] = $argv;
require $boot;

if ($step === 'shapes') {
	$module = new project_module_inputs('/app', 'application', null, [], [], [], 'generated', 'v1');
	$inputs = new project_input_snapshot('php', 'entry', false, false, false, 'App', ['app' => $module], [], ['reader']);
	$inventory = new cpp_published_inventory('format', 'entry', [], [], [], [], [], [], null, [], []);
	$encode = static fn($record): array => class_exists(bundle_field_writer::class)
		? bundle_field_writer::record($record) : $record->fields();
	echo json_encode([$encode($inputs), $encode($inventory)], JSON_THROW_ON_ERROR);
	return;
}

// Capture real inputs at the producer installation; switching compiler paths is itself a tracked edit.
if ($step === 'capture') {
	$session = (new Module_Loader())->load($app, $out);
	$captured = Project_Changes::capture($session, $facts, $out);
	$baseline = Cpp_Bundle::baseline(Cpp_Bundle::read($out));
	$settled = [];
	$confirmed = Project_Changes::confirm($captured, $baseline, $settled);
	echo json_encode(class_exists(bundle_field_writer::class) ? bundle_field_writer::record($confirmed) : $confirmed->fields(), JSON_THROW_ON_ERROR);
	return;
}

$inputs = project_input_snapshot::restore(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR));
Cpp_Bundle::with_reader($out, static function (bool $present) use ($out, $inputs): void {
	$prior = Cpp_Bundle::snapshot($out);
	$inventory = Cpp_Bundle::reuse($out, $inputs, $prior->manifest);
	if (!$present || $inventory === null) throw new RuntimeException('Candidate rejected unchanged producer inputs');
	echo json_encode(bundle_field_writer::record($inventory), JSON_THROW_ON_ERROR);
});
