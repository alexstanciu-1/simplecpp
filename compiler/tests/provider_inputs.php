<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/requirements.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/target.php';

$entry = new source_file('main.phs', 'return 0;', flavor::php);
$session = Program_Loader::memory($entry->path, [$entry->path=>$entry]);
$unit = $session->entry->entry;
$initial = $session->binding_digest();
if (library_package::value_contract($session->value_abi()) !== library_package::VALUE_ABIS) throw new \LogicException('Default archive ABI changed');
$session->bind_value_abi(library_package::NO_STRING);
if ($session->binding_digest() === $initial) throw new \LogicException('Missing provider did not invalidate the binding');
$session->bind_value_abi(library_package::DEFAULT_VALUE_ABI);
if ($session->binding_digest() !== $initial || $session->availability_for($unit)->buffer_operations) {
	throw new \LogicException('Restoring an ABI must reproduce a fresh session without private grants');
}
$session->authorize_buffer_operations($unit);
if (!$session->availability_for($unit)->buffer_operations || $session->availability_for(clone $unit)->buffer_operations
	|| $session->binding_digest() === $initial) {
	throw new \LogicException('Host grants must belong to the selected source object');
}

// Only the standalone publication installs the Runtime 2 source providers.
if (!is_file(__DIR__ . '/../generated/fundamentals.json')) return;
foreach ([false, true] as $explicit) {
	$session = Program_Loader::memory($entry->path, [$entry->path=>$entry]);
	$session->select_scalar_target();
	$generation = compilation_session::runtime_collections_generation($explicit);
	$session->attach_collections(explicit: $explicit);
	if ($session->runtime_collections_generation !== $generation || $session->value_abi() !== Llvm2_Target::abi()) {
		throw new \LogicException('Input selection changed the target or collection generation');
	}
	foreach (compilation_session::RUNTIME_COLLECTIONS as $family => $alias) {
		$unit = $session->modules['r2_collections']->sources["$family.phs"];
		$source = Program_Loader::load($unit);
		$grant = $session->availability_for($unit);
		$copy = $session->availability_for(clone $unit);
		if ($unit->content_digest !== hash('sha256', $source->content) || !$grant->buffer_operations || $grant->source_collection !== $family
			|| $grant->source_collection_alias($alias) !== ($explicit ? $family : null)
			|| $copy->buffer_operations || $copy->source_collection !== null) {
			throw new \LogicException('Collection grant lost its pinned source identity');
		}
		$stale = new source_unit($unit->module, $unit->path, $unit->flavor, true, hash('sha256', $source->content . ' '));
		try {
			Program_Loader::load($stale);
			throw new \LogicException('A changed collection source was loaded');
		} catch (\RuntimeException $error) {
			if (!str_starts_with($error->getMessage(), 'Installed source changed during compilation: ')) throw $error;
		}
	}
}
