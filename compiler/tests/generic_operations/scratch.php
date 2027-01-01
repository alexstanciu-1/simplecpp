<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/shared_generics.php';

// The 2,048-byte frame holds 85 fixed 24-byte slots or 64 aligned 32-byte forwards.
foreach ([[0, 85], [1, 64], [shared_scratch::ALIGNMENT_PADDING, 64]] as [$padding, $limit]) {
	$frame = new shared_scratch();
	$frame->reserve($limit - 1);
	$frame->reserve();
	if ($frame->slots !== $limit || !shared_scratch::fits($frame->slots, $padding)) {
		throw new \RuntimeException("Rejected the last scratch slot at padding $padding");
	}
	$frame->reserve();
	if (shared_scratch::fits($frame->slots, $padding)) {
		throw new \RuntimeException("Accepted excess scratch at padding $padding");
	}
}
if (!shared_generic_plan::fits(85) || shared_generic_plan::fits(86)) {
	throw new \RuntimeException('Installed snapshot validation disagrees with local reservations');
}

// Even a narrow concrete child reserves the full shared stride before binding.
foreach ([false, true] as $wide) {
	foreach ([[0, 1], [1, 2], [84, 85], [85, 86]] as [$inline, $expected]) {
		$buffer = new buffer_type_definition(type_registry::resolve('byte'), $wide, $inline);
		if (shared_scratch::buffer_slots($buffer) !== $expected) {
			throw new \RuntimeException("Incorrect shared reservation for $buffer->name");
		}
	}
}
echo "Shared scratch frame limits and buffer reservations passed\n";
