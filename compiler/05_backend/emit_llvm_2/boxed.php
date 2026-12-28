<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render the inline scalar boxes and dispatch the optional private table lifecycle. */
trait Llvm2_Inline_Boxes
{
	/** Declare each qualified family independently at the target's slot geometry. */
	private function inline_box_type(string $family): string
	{
		$layout = type_registry::BOXED_STORAGE[$family] ?? null;
		if (!isset(type_registry::INLINE_BOXED_SCALARS['families'][$family])
			|| $layout !== Llvm2_Target::facts()['inline_boxed_scalars']['geometry']) {
			throw new \RuntimeException("runtime_2 missing inline box provider for $family");
		}
		$name = "%r2.box.$family";
		$this->globals[$name] = "$name = type { i64, i64, i64 }\n";
		return $name;
	}

	/** Project the qualified operations from the common lowered box instructions. */
	private function inline_box_instruction(scalar_instruction $step): string
	{
		[$slot] = $step->arguments;
		$type = $this->inline_box_type($slot->type);
		$a = self::operand($slot);
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		if (inline_box_type_definition::has_private_tables()) {
			$table = $this->private_boxed_instruction($step, $a, $tags);
			if ($table !== null) return $table;
		}
		if ($step->op === scalar_opcode::box_to_string) {
			return $this->inline_box_to_string($type, $a, $step->arguments[1], $tags);
		}
		if ($step->op === scalar_opcode::box_extract) {
			return $this->inline_box_to_int($type, $a, '%' . $step->result, $tags);
		}
		$kind = match ($step->op) {
			scalar_opcode::box_null => 'null_t',
			scalar_opcode::box_boolean => 'bool_t',
			scalar_opcode::box_integer => 'int64',
			scalar_opcode::box_floating => 'float64',
			scalar_opcode::box_copy, scalar_opcode::box_assign => null,
			default => throw new \RuntimeException("runtime_2 unsupported inline box operation {$step->op->value}"),
		};
		$id = '%box.' . $this->next++;
		if ($kind === null) {
			$b = self::operand($step->arguments[1]);
			return "  $id = load $type, ptr $b\n  store $type $id, ptr $a\n";
		}
		$b = self::operand($step->arguments[1] ?? 0);
		return "  $id = insertvalue $type {i64 {$tags[$kind]}, i64 0, i64 0}, i64 $b, 1\n"
			. "  store $type $id, ptr $a\n";
	}

	/** Use the normal checked integer conversion after testing the prepared tag actions. @param array<string,int> $tags */
	private function inline_box_to_int(string $type, string $slot, string $id, array $tags /** array<string,int> */, bool $load = true): string
	{
		$actions = type_registry::INLINE_BOXED_SCALARS['casts'];
		$float = array_search('floating_integer', $actions, true);
		$bool = array_search('boolean_integer', $actions, true);
		if (($actions['int64'] ?? null) !== 'identity' || $float === false || $bool === false || count($actions) !== 3) throw new \LogicException('Unqualified inline boxed int actions');
		$value = $load ? "$id.box" : $slot;
		return ($load ? "  $value = load $type, ptr $slot\n" : '')
			. "  $id.tag = extractvalue $type $value, 0\n"
			. "  $id.word = extractvalue $type $value, 1\n"
			. "  $id.float = icmp eq i64 $id.tag, {$tags[$float]}\n"
			. "  $id.int = icmp eq i64 $id.tag, {$tags['int64']}\n"
			. "  $id.bool = icmp eq i64 $id.tag, {$tags[$bool]}\n"
			. "  $id.integral = or i1 $id.int, $id.bool\n"
			. "  $id.admitted = or i1 $id.integral, $id.float\n"
			. $this->guard("$id.admitted", 'boxed_scalar_kind')
			// A nonfloating payload feeds safe zero to the ordinary checked conversion.
			. "  $id.bits = select i1 $id.float, i64 $id.word, i64 0\n"
			. $this->float_to_integer("$id.truncated", "$id.bits", 64, true)
			. "  $id = select i1 $id.float, i64 $id.truncated, i64 $id.word\n";
	}

	/** Format an already selected scalar through the installed canonical text provider. @param array<string,int> $tags */
	private function inline_box_to_string(string $type, string $slot, scalar_place $out, array $tags /** array<string,int> */): string
	{
		if (isset($tags['string'])) $this->private_boxed_tables();
		$id = 'box.text.' . $this->next++;
		$source = "%$id";
		$text = "  $source.box = load $type, ptr $slot\n"
			. "  $source.tag = extractvalue $type $source.box, 0\n"
			. "  $source.word = extractvalue $type $source.box, 1\n"
			. "  switch i64 $source.tag, label %$id.invalid [\n";
		$rendered = [];
		foreach ($tags as $kind => $tag) {
			if (!isset(type_registry::INLINE_BOXED_SCALARS['text'][$kind])) continue;
			$text .= "    i64 $tag, label %$id.$kind\n";
			$rendered[] = "$id.$kind:\n" . match ($kind) {
				'null_t' => $this->fresh_text($out, 'append_text', [$this->text_input('null')]),
				'int64' => $this->fresh_text($out, 'format_decimal', ["$source.word"]),
				'float64' => $this->format_word(new lowered_string_format($out, 'binary64', "$id.word"), "$source.fp"),
				'bool_t' => $this->format_word(new lowered_string_format($out, 'bool', "$id.word"), "$source.bool"),
				'string' => "  $source.owner = inttoptr i64 $source.word to ptr\n"
					. "  $source.text = getelementptr %control, ptr $source.owner, i32 1\n"
					. $this->fresh_text($out, 'append_text', ["$source.text"]),
			} . "  br label %$id.done\n";
		}
		return $text . "  ]\n$id.invalid:\n" . $this->propagate(self::diagnostic('boxed_scalar_kind'))
			. implode('', $rendered) . "$id.done:\n";
	}
}
