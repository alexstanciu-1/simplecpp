<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';

/** The layout that acquires each cell must also own replacement, range transfer and final release. */
function check_nullable_buffer(bool $projected, bool $inline): void
{
	Generic_Policy::select_projected_locals($projected);
	$declaration = $inline ? '$slots buffer<?string,128>;' : '$slots buffer<?string>; $slots->grow_to(1);';
	$source = $declaration . <<<'PHS'
		$word ?string = "stored across the inline to heap transition";
		$slots->construct_next($word);
		$slots->grow_to(130);
		$slots->replace_initialized(0, $word);
		$slots->copy_from(1, $slots, 0, 1);
		$copy ?string = $slots->read_initialized(1);
		$slots->erase(0);
		$slots->clear();
		return 0;
		PHS;
	$prepared = (new Source_Frontend())->prepare(new source_file('main.phs', $source, flavor::php), new entry_target(31));
	$units = (new Lowering_Publication($prepared))->finish();
	$body = reset($units)->symbols['func:main']->body;
	$cell = $inline && $projected ? 'shared' : 'nullable_string';
	$expected = 'buffer_' . $cell;
	$seen = [];
	foreach ($body->instructions as $step)
	{
		if ($step instanceof lowered_cleanup_edge) {
			$step = $step->step;
		}
		if ($step instanceof lowered_cleanup_local && $step->receiver->buffer !== null) {
			if (compact_buffer::child($step->receiver->buffer) !== $cell) {
				throw new \RuntimeException("Wrong cleanup storage for $cell");
			}
			$seen['cleanup'] = true;
		}
		if ($step instanceof lowered_sequence_op && $step->action === sequence_action::select) {
			if ($step->element !== $cell) {
				throw new \RuntimeException("Wrong read storage for $cell");
			}
			$seen['select'] = true;
		}
		if ($step instanceof lowered_buffer_range) {
			if ($step->layout !== $expected) {
				throw new \RuntimeException("Wrong range layout for $cell");
			}
			$seen['range'] = true;
		}
		if ($step instanceof collection_leaf) {
			if ($step->buffer !== $expected || compact_buffer::child($step->receiver->buffer) !== $cell) {
				throw new \RuntimeException("Wrong $step->op layout for $cell");
			}
			$seen[$step->op] = true;
		}
	}
	$access = $inline && $projected ? ['append_compact_text', 'replace_compact_text', 'read_compact_text'] : ['append', 'replace', 'select'];
	foreach (['cleanup', 'range', 'reserve', 'buffer_index', 'erase', 'clear', ...$access] as $op) {
		if (!isset($seen[$op])) {
			throw new \RuntimeException("Missing $op for $cell");
		}
	}
}

$compact = Generic_Policy::select_compact(true);
$projected = Generic_Policy::projected_locals();
try {
	foreach ([false, true] as $policy) {
		check_nullable_buffer($policy, false);
		check_nullable_buffer($policy, true);
	}
}
finally {
	Generic_Policy::select_projected_locals($projected);
	Generic_Policy::select_compact($compact);
}
