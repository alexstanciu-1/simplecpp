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
			return $this->inline_box_to_string($type, $a, $step->arguments[1], $tags, $step->arguments[2] ?? null);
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

	/** Dispatch supported pairs before reading boxed text or writing a Boolean. */
	private function private_boxed_comparison(lowered_runtime_call $step, string $id): string
	{
		$this->private_boxed_tables();
		$out = self::operand($step->result);
		$label = substr($id, 1);
		$op = $step->box_plan->comparison;
		$catalog = type_registry::INLINE_BOXED_SCALARS;
		$tags = $catalog['tags'];
		[$word_predicate, $float_predicate] = match ($op) {
			binary_operator::equal, binary_operator::not_equal => ['eq', 'oeq'],
			binary_operator::less => ['slt', 'olt'],
			binary_operator::less_equal => ['sle', 'ole'],
			binary_operator::greater => ['sgt', 'ogt'],
			binary_operator::greater_equal => ['sge', 'oge'],
		};
		$negate = $op === binary_operator::not_equal;
		$equal = $negate ? 0 : 1;
		$different = 1 - $equal;
		$operands = '';
		$values = [];
		foreach ($step->arguments as $i => $argument) {
			$side = $i === 0 ? "$id.left" : "$id.right";
			$value = self::operand($argument->value);
			if (isset($tags[$argument->kind])) {
				$plain_text = $argument->kind === 'string';
				$values[] = [$tags[$argument->kind], $plain_text ? '0' : $value, $plain_text ? $value : null];
				continue;
			}
			$operands .= "  $side = load %boxed.value, ptr $value\n"
				. "  $side.tag = extractvalue %boxed.value $side, 0\n"
				. "  $side.word = extractvalue %boxed.value $side, 1\n";
			$values[] = ["$side.tag", "$side.word", null];
		}
		[[$left_tag, $left, $left_text], [$right_tag, $right, $right_text]] = $values;
		$cases = '';
		$actions = [];
		foreach ($catalog['comparisons'][$negate ? 'equal' : $op->name]['cases'] as $pair => $action) {
			if ((is_int($left_tag) && $left_tag !== ($pair >> 8))
				|| (is_int($right_tag) && $right_tag !== ($pair & 255))) continue;
			$cases .= "    i64 $pair, label %$label.$action\n";
			$actions[$action] = true;
		}
		$body = $this->propagate(self::diagnostic('boxed_scalar_kind'));
		if (isset($actions['word'])) {
			$body .= <<<IR
$label.word:
  $id.word.test = icmp $word_predicate i64 $left, $right
  br i1 $id.word.test, label %$label.yes, label %$label.no

IR;
		}
		if (isset($actions['floating'])) {
			$integer = $tags['int64'];
			$body .= <<<IR
$label.floating:
  $id.left.int = icmp eq i64 $left_tag, $integer
  $id.right.int = icmp eq i64 $right_tag, $integer
  $id.left.converted = sitofp i64 $left to double
  $id.right.converted = sitofp i64 $right to double
  $id.left.float = bitcast i64 $left to double
  $id.right.float = bitcast i64 $right to double
  $id.left.number = select i1 $id.left.int, double $id.left.converted, double $id.left.float
  $id.right.number = select i1 $id.right.int, double $id.right.converted, double $id.right.float
  $id.float.test = fcmp $float_predicate double $id.left.number, $id.right.number
  br i1 $id.float.test, label %$label.yes, label %$label.no

IR;
		}
		if (isset($actions['string'])) {
			$body .= "$label.string:\n";
			$strings = [];
			foreach ([[$left, $left_text], [$right, $right_text]] as $i => [$word, $plain]) {
				$side = $i === 0 ? "$id.left" : "$id.right";
				if ($plain === null) {
					$body .= "  $side.owner = inttoptr i64 $word to ptr\n"
						. "  $side.text = getelementptr %control, ptr $side.owner, i32 1\n";
				}
				$strings[] = $plain ?? "$side.text";
			}
			$body .= $this->text_call('compare_bytes', $strings, "$label.text.order")
				. "  $id.text.test = icmp $word_predicate i64 $id.text.order, 0\n"
				. "  br i1 $id.text.test, label %$label.yes, label %$label.no\n";
		}
		if (isset($actions['equal'])) $body .= "$label.equal:\n  br label %$label.yes\n";
		if (isset($actions['different'])) $body .= "$label.different:\n  br label %$label.no\n";
		return <<<IR
$operands  $id.high = shl i64 $left_tag, 8
  $id.pair = or i64 $id.high, $right_tag
  switch i64 $id.pair, label %$label.invalid [
$cases  ]
$label.invalid:
$body$label.yes:
  br label %$label.done
$label.no:
  br label %$label.done
$label.done:
  $id.answer = phi i64 [$equal, %$label.yes], [$different, %$label.no]
  store i64 $id.answer, ptr $out

IR;
	}

	/** Dispatch the reached payload kinds to the existing scalar operations before write-back. */
	private function private_boxed_calculation(lowered_inline_box_calculation $step, string $id): string
	{
		$plan = $step->plan;
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		$label = substr($id, 1);
		$out = self::operand($step->result);
		$text = '';
		foreach (['left', 'right'] as $side) {
			$operand = $step->$side;
			if ($operand->type === 'string') {
				$text .= "  $id.$side.tag = add i64 0, {$tags['string']}\n";
				continue;
			}
			$address = self::operand($operand);
			$text .= "  $id.$side = load %boxed.value, ptr $address\n"
				. "  $id.$side.tag = extractvalue %boxed.value $id.$side, 0\n  $id.$side.word = extractvalue %boxed.value $id.$side, 1\n";
		}
		if ($plan->text) {
			$encoded = $this->private_boxed_concat($step, $out, $id, $tags['string']);
			if (!$plan->integer && !$plan->floating) return $text . $encoded;
			$text .= "  $id.text = icmp eq i64 $id.left.tag, {$tags['string']}\n"
				. "  br i1 $id.text, label %$label.concat, label %$label.numeric\n$label.concat:\n"
				. $encoded . "  br label %$label.done\n$label.numeric:\n";
		}
		$text .= "  $id.left.int = icmp eq i64 $id.left.tag, {$tags['int64']}\n"
			. "  $id.right.int = icmp eq i64 $id.right.tag, {$tags['int64']}\n"
			. "  $id.both.int = and i1 $id.left.int, $id.right.int\n";
		if ($plan->floating) {
			if ($plan->integer) {
				$text .= "  br i1 $id.both.int, label %$label.word, label %$label.real\n$label.word:\n"
					. $this->private_boxed_integer_calculation($plan->operator, $id, $out, $tags['int64'])
					. "  br label %$label.done\n$label.real:\n";
			}
			$text .= $this->private_boxed_float_calculation($plan->operator, $id, $out, $tags['float64'], $step->preserve_kind);
		} else {
			$text .= $this->guard("$id.both.int", 'boxed_scalar_kind')
				. $this->private_boxed_integer_calculation($plan->operator, $id, $out, $tags['int64']);
		}
		return $plan->text || ($plan->integer && $plan->floating)
			? $text . "  br label %$label.done\n$label.done:\n" : $text;
	}

	/** Apply the qualified signed-word operator and preserve its tag. */
	private function private_boxed_integer_calculation(binary_operator $op, string $id, string $out, int $tag /** uint8 */): string
	{
		$name = substr($id, 1);
		$args = ["$name.left.word", "$name.right.word"];
		if ($op === binary_operator::remainder || $op === binary_operator::divide) {
			$text = $this->quotient("$id.integer", "$id.left.word", "$id.right.word", $op === binary_operator::remainder, false);
		} else {
			$instruction = match ($op) {
				binary_operator::add => scalar_opcode::add,
				binary_operator::subtract => scalar_opcode::subtract,
				binary_operator::multiply => scalar_opcode::multiply,
				binary_operator::bit_and => scalar_opcode::bit_and,
				binary_operator::bit_or => scalar_opcode::bit_or,
				binary_operator::bit_xor => scalar_opcode::bit_xor,
				binary_operator::shift_left => scalar_opcode::shift_left,
				binary_operator::shift_right => scalar_opcode::shift_right,
				binary_operator::power => scalar_opcode::integer_power,
				default => throw new LogicException('Unqualified boxed integer calculation'),
			};
			if ($op === binary_operator::shift_left || $op === binary_operator::shift_right) {
				$args = [$args[0], 64, 1, $args[1]];
			} elseif ($op === binary_operator::power) $this->requirements->need('checked-power');
			$text = $this->instruction(new scalar_instruction($instruction, "$name.integer", $args, null));
		}
		return $text . self::private_boxed_pack("$id.int.result", "$id.integer", $tag, $out);
	}

	/** Box the promoted floating result and apply the write-back kind check when requested. */
	private function private_boxed_float_calculation(binary_operator $op, string $id, string $out, int $tag /** uint8 */, bool $preserve_kind): string
	{
		$this->requirements->need('binary64-arithmetic', $op->name);
		$name = substr($id, 1);
		$text = "  $id.left.float = icmp eq i64 $id.left.tag, $tag\n"
			. "  $id.right.float = icmp eq i64 $id.right.tag, $tag\n"
			. "  $id.left.numeric = or i1 $id.left.int, $id.left.float\n"
			. "  $id.right.numeric = or i1 $id.right.int, $id.right.float\n"
			. "  $id.both.numeric = and i1 $id.left.numeric, $id.right.numeric\n"
			. $this->guard("$id.both.numeric", 'boxed_scalar_kind');
		foreach (['left', 'right'] as $side) {
			$text .= $this->instruction(new scalar_instruction(scalar_opcode::integer_to_float,
				"$name.$side.converted", ["$name.$side.word"], null))
				. "  $id.$side.bits = select i1 $id.$side.int, i64 $id.$side.converted, i64 $id.$side.word\n";
		}
		$instruction = match ($op) {
			binary_operator::add => scalar_opcode::float_add,
			binary_operator::subtract => scalar_opcode::float_subtract,
			binary_operator::multiply => scalar_opcode::float_multiply,
			binary_operator::divide => scalar_opcode::float_divide,
			default => throw new LogicException('Unqualified boxed binary64 calculation'),
		};
		return $text . $this->instruction(new scalar_instruction($instruction, "$name.real.value", ["$name.left.bits", "$name.right.bits"], null))
			. ($preserve_kind ? $this->guard("$id.left.float", 'boxed_scalar_kind') : '')
			. self::private_boxed_pack("$id.float.result", "$id.real.value", $tag, $out);
	}

	/** Concatenate in lexical text storage. Acquire a boxed owner only for a boxed result. */
	private function private_boxed_concat(lowered_inline_box_calculation $step, string $out, string $id, int $tag /** uint8 */): string
	{
		$slot = self::operand($step->text);
		$body = "  $id.left.text = icmp eq i64 $id.left.tag, $tag\n"
			. "  $id.right.text = icmp eq i64 $id.right.tag, $tag\n"
			. "  $id.both.text = and i1 $id.left.text, $id.right.text\n"
			. $this->guard("$id.both.text", 'boxed_scalar_kind');
		foreach (['left', 'right'] as $side) {
			if ($step->$side->type === 'string') {
				$body .= $this->text_call('append_text', [$slot, self::operand($step->$side)]);
				continue;
			}
			$body .= "  $id.$side.owner = inttoptr i64 $id.$side.word to ptr\n"
				. "  $id.$side.text.slot = getelementptr %control, ptr $id.$side.owner, i32 1\n"
				. $this->text_call('append_text', [$slot, "$id.$side.text.slot"]);
		}
		if ($step->result->type === 'string') return $body;
		return $body . "  $id.text.owner = call ptr @boxed.text.make(ptr $slot)\n"
			. "  $id.text.ok = icmp ne ptr $id.text.owner, null\n"
			. $this->guard("$id.text.ok", 'allocation_failed')
			. "  $id.text.word = ptrtoint ptr $id.text.owner to i64\n"
			. self::private_boxed_pack("$id.text.result", "$id.text.word", $tag, $out);
	}

	private static function private_boxed_pack(string $id, string $word, int $tag /** uint8 */, string $out): string
	{
		return "  $id = insertvalue %boxed.value {i64 $tag, i64 0, i64 0}, i64 $word, 1\n"
			. "  store %boxed.value $id, ptr $out\n";
	}

	/** Cross-family casts copy only scalar slots and retain immutable text. */
	private function private_boxed_cross_family(lowered_runtime_call $step, string $id, scalar_place $source): string
	{
		$families = type_registry::INLINE_BOXED_SCALARS['families'];
		if (!inline_box_type_definition::has_private_packed_history() || $step->result === null
			|| $source->type === $step->result->type || !isset($families[$source->type], $families[$step->result->type])) {
			throw new \LogicException('Unqualified Runtime 2 boxed family conversion');
		}
		$this->requirements->need(Runtime_Requirements::BOXED_FAMILY_CONVERSION);
		$this->private_boxed_tables();
		$from = self::operand($source);
		$to = self::operand($step->result);
		$label = substr($id, 1);
		$text = "  $id.value = load %boxed.value, ptr $from\n  $id.tag = extractvalue %boxed.value $id.value, 0\n"
			. "  switch i64 $id.tag, label %$label.container [\n";
		foreach (type_registry::INLINE_BOXED_SCALARS['tags'] as $tag) $text .= "    i64 $tag, label %$label.scalar\n";
		return $text . "  ]\n$label.container:\n" . $this->propagate(self::diagnostic('boxed_container_family_conversion'))
			. "$label.scalar:\n  call void @boxed.assign(ptr $to, ptr $from)\n";
	}

	/** Checked conversion accepts numeric peers where preparation permits them. */
	private function private_boxed_extract(lowered_runtime_call $step, string $id, scalar_place $source): string
	{
		$complement = $step->operation === 'boxed.require-integer';
		$context = $complement ? conversion_context::assignment : $step->box_plan?->extraction;
		$target = match ($complement ? value_kind::integer : $step->box_plan?->kind) {
			value_kind::integer => 'int64',
			value_kind::floating => 'float64',
			value_kind::boolean => 'bool_t',
			value_kind::string => 'string',
			default => throw new \LogicException('Unqualified Runtime 2 boxed extraction type'),
		};
		if (!inline_box_type_definition::has_private_packed_history() || $context === null || $step->result === null) {
			throw new \LogicException('Unqualified Runtime 2 boxed extraction');
		}
		$slot = self::operand($source);
		$convert_numeric = $context !== conversion_context::assignment;
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		$this->private_boxed_tables();
		$out = self::operand($step->result);
		if ($convert_numeric && $target === 'int64') {
			return $this->inline_box_to_int('%boxed.value', $slot, $id, $tags) . "  store i64 $id, ptr $out\n";
		}
		$text = "  $id.value = load %boxed.value, ptr $slot\n"
			. "  $id.tag = extractvalue %boxed.value $id.value, 0\n"
			. "  $id.word = extractvalue %boxed.value $id.value, 1\n"
			. "  $id.same = icmp eq i64 $id.tag, {$tags[$target]}\n";
		if ($convert_numeric && ($target === 'float64' || $target === 'bool_t')) {
			$logical = $target === 'bool_t';
			$peer = $logical ? 'float64' : 'bool_t';
			$text .= "  $id.integer = icmp eq i64 $id.tag, {$tags['int64']}\n"
				. "  $id.peer = icmp eq i64 $id.tag, {$tags[$peer]}\n"
				. "  $id.numeric = or i1 $id.integer, $id.peer\n  $id.accepted = or i1 $id.same, $id.numeric\n"
				. $this->guard("$id.accepted", 'boxed_scalar_kind');
			if ($logical) {
				return $text . "  $id.magnitude = and i64 $id.word, " . PHP_INT_MAX . "\n"
					. "  $id.truth.word = select i1 $id.peer, i64 $id.magnitude, i64 $id.word\n"
					. "  $id.truth = icmp ne i64 $id.truth.word, 0\n  $id.result = zext i1 $id.truth to i64\n"
					. "  store i64 $id.result, ptr $out\n";
			}
			return $text . "  $id.real = sitofp i64 $id.word to double\n  $id.bits = bitcast double $id.real to i64\n"
				. "  $id.result = select i1 $id.same, i64 $id.word, i64 $id.bits\n  store i64 $id.result, ptr $out\n";
		}
		if ($complement) $this->requirements->need('boxed-integer-complement-v1');
		$text .= $this->guard("$id.same", $complement ? 'boxed_expected_integer' : 'boxed_scalar_kind');
		if ($target !== 'string') return $text . "  store i64 $id.word, ptr $out\n";
		return $text . "  $id.owner = inttoptr i64 $id.word to ptr\n"
			. "  $id.payload = getelementptr %control, ptr $id.owner, i32 1\n"
			. $this->fresh_text($step->result, 'append_text', ["$id.payload"]);
	}

	/** Use the normal checked integer conversion after testing the prepared tag actions. @param array<string,int> $tags */
	private function inline_box_to_int(string $type, string $slot, string $id, array $tags /** array<string,int> */, bool $load = true,
		?\Closure $guard = null): string
	{
		$guard ??= $this->guard(...);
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
			. $guard("$id.admitted", 'boxed_scalar_kind')
			// A nonfloating payload feeds safe zero to the ordinary checked conversion.
			. "  $id.bits = select i1 $id.float, i64 $id.word, i64 0\n"
			. $this->float_to_integer("$id.truncated", "$id.bits", 64, true, $guard)
			. "  $id = select i1 $id.float, i64 $id.truncated, i64 $id.word\n";
	}

	/** Format a selected scalar, or the container label supplied by the echo operation. @param array<string,int> $tags */
	private function inline_box_to_string(string $type, string $slot, scalar_place $out,
		array $tags /** array<string,int> */, ?string $container_label): string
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
		if ($container_label !== null) {
			$text .= "    i64 4, label %$id.container\n";
			$rendered[] = "$id.container:\n" . $this->fresh_text($out, 'append_text', [$this->text_input($container_label)])
				. "  br label %$id.done\n";
		}
		return $text . "  ]\n$id.invalid:\n" . $this->propagate(self::diagnostic('boxed_scalar_kind'))
			. implode('', $rendered) . "$id.done:\n";
	}
}
