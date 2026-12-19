<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit shared definitions and direct calls using the private address convention. */
final class Cpp_Generics
{
	/** Render only the selected storage operation. Branches and cleanup belong to the function. */
	public static function leaf(collection_leaf $s, string $index, bool $hash): string
	{
		$base = $s->receiver->name;
		$input = $s->input?->name ?? 'nullptr';
		$out = $s->output?->name;
		$slot = $s->slot?->name;
		if ($hash) {
			$op = array_search($s->op, table_provider::OPS, true);
			$key = $s->key?->name ?? 'nullptr';
			if ($s->op === 'snapshot') return "    table($op, $base, $index, &$key, &$out, $slot);\n";
			if ($s->op === 'next') $key = "&$key";
			$result = $out === null ? 'nullptr' : ($s->op === 'read' ? $out : "&$out");
			$prefix = $slot ? "auto* $slot = " : '';
			return "    {$prefix}table($op, $base, $index, $key, $input, $result);\n";
		}
		$v = "static_cast<scpp::detail::vector_storage*>(const_cast<void*>(static_cast<const void*>($base)))";
		if ($s->op === 'next') {
			$pos = $s->key->name;
			return "    $out = $pos < $index && uint64_t($pos) < {$v}->size();\n"
				. "    auto* $slot = $out ? {$v}->slot($pos++, d0->stride) : nullptr;\n";
		}
		$expr = match ($s->op) {
			'row' => "auto* $slot = {$v}->slot(uint64_t($index), sizeof(scpp::detail::vector_storage))",
			'slot' => "auto* $slot = {$v}->slot(uint64_t($index), d0->stride)",
			'count' => "$out = {$v}->size()",
			'empty' => "$out = {$v}->size() == 0",
			'capacity' => "$out = {$v}->capacity()",
			'has' => "$out = uint64_t($index) < {$v}->size()",
			'remove' => "$out = {$v}->remove(uint64_t($index))",
			'append' => "{$v}->append_copy($input)",
			'compact' => "{$v}->compact({$v}->size())",
			'clear' => "{$v}->clear()",
			'reserve' => "{$v}->checked_reserve($index)",
			'resize' => "{$v}->checked_resize($index, $input)",
		};
		return "    $expr;\n";
	}

	/** Emit each operand once. Unsigned intermediate arithmetic also handles a full uint32 product.
	 * @param list<generic_place_use|lowered_vector_operation|array{string,int,int,?int}> $operations
	 */
	private static function stream(array $operations, shared_generic_plan $plan): string
	{
		$text = '';
		foreach ($plan->ranges as $i) $text .= "    const auto& bounds$i = *static_cast<const scpp_generic::integer_descriptor*>(d$i);\n";
		if ($plan->vector && ($layout = $plan->slot_layout()))
			$text .= "    const auto width = $layout ? {$layout}->stride : static_cast<const scpp::detail::vector_storage*>(p0)->element_width();\n";
		foreach ($operations as $n => $step) {
			if ($step instanceof generic_place_use) {
				$text .= self::place($step, $plan);
				continue;
			}
			if ($step instanceof lowered_vector_operation) {
				$out = 'out';
				if ($step->word_index !== null && $step->op === generic_vector_op::read) {
					$text .= "    int64_t v$n;\n";
					$out = "&v$n";
				}
				$body = self::vector($step, $out);
				$text .= $step->op === generic_vector_op::slot ? $body : "    {\n{$body}    }\n";
				continue;
			}
			[$op, $a, $b, $range] = $step;
			if ($op === 'result') return $text . "    ::new (out) int64_t(v$a);\n";
			if ($op === 'unpack') {
				$text .= "    int64_t v$n; q0->copy(q0, &v$n, p$a);\n";
				continue;
			}
			if ($op === 'check') {
				$text .= "    if (v$a < bounds$range.low || v$a > bounds$range.high) throw std::out_of_range(\"integer_cast_out_of_range\");\n";
			}
			if ($op === 'divide' || $op === 'remainder') {
				$error = $op === 'divide' ? 'division_by_zero' : 'modulo_by_zero';
				$text .= "    if (!v$b) throw std::domain_error(\"$error\");\n";
			}
			$expr = match ($op) {
				'input' => "*static_cast<const int64_t*>(p$a)",
				'literal' => "INT64_C($a)",
				'check' => "v$a",
				'add' => "uint64_t(v$a) + uint64_t(v$b)",
				'subtract' => "uint64_t(v$a) - uint64_t(v$b)",
				'multiply' => "uint64_t(v$a) * uint64_t(v$b)",
				'divide' => "v$a / v$b",
				'remainder' => "v$a % v$b",
			};
			if ($range !== null && $op !== 'check') $expr = "bounds$range.restore($expr)";
			$text .= "    const int64_t v$n = static_cast<int64_t>($expr);\n";
		}
		return $text;
	}

	/** A guard becomes live only after acquisition. A slot address cannot survive a mutation. */
	private static function place(generic_place_use $step, shared_generic_plan $plan): string
	{
		$to = $step->target;
		$from = $step->source;
		$d = $plan->vector ? 'a0' : 'd0';
		$vector = 'static_cast<const scpp::detail::vector_storage*>(p0)';
		if ($step->op === generic_place_op::leave) {
			$op = match ($step->condition) {
				binary_operator::greater => '>', binary_operator::greater_equal => '>=',
				binary_operator::less => '<', binary_operator::less_equal => '<=',
			};
			return "    if (int64_t({$vector}->size()) $op INT64_C($step->literal)) return;\n";
		}
		if ($step->op === generic_place_op::replace)
			return "    if (r0) r0->assign($to, $from); else __builtin_memmove($to, $from, {$d}->stride);\n";
		if ($step->op === generic_place_op::deliver) {
			if ($plan->vector) $d = 'q0';
			return "    {$d}->copy($d, out, $from);\n";
		}
		$bytes = shared_generic_plan::SLOT_BYTES;
		return "    alignas(8) unsigned char {$to}[$bytes];\n" . self::acquire($d, $to, $from);
	}

	private static function acquire(string $d, string $to, string $from): string
	{
		return "    {$d}->copy($d, $to, $from);\n    scpp_generic::live guard_$to{ $d, $to };\n";
	}

	/** The qualified native wrapper's first member or application sequence base is vector_storage. */
	private static function vector(lowered_vector_operation $step, string $out): string
	{
		$op = $step->op;
		$d = $step->descriptor;
		$storage = 'scpp::detail::vector_storage';
		$index = $step->literal === null ? "*static_cast<const int64_t*>($step->index)" : "INT64_C($step->literal)";
		if ($step->word_index !== null) $index = "v$step->word_index";
		$fill = $step->fill;
		if ($step->word_fill !== null) {
			$width = $op === generic_vector_op::append ? 'a0->stride' : 'width';
			$fill = "scpp_generic::slot_bytes(v$step->word_fill, $width)";
		}
		if (in_array($op, [generic_vector_op::clear, generic_vector_op::reserve, generic_vector_op::resize], true)) {
			$call = match ($op) {
				generic_vector_op::clear => 'clear()',
				generic_vector_op::reserve => "checked_reserve($index)",
				generic_vector_op::resize => "checked_resize($index, $fill)",
			};
			return "    static_cast<$storage*>(const_cast<void*>(p0))->$call;\n";
		}
		if ($op === generic_vector_op::append) {
			$size = $step->empty_append ? '0' : 'v.size()';
			return "    auto& v = *static_cast<$storage*>(const_cast<void*>(p0));\n"
				. "    if (!$d || $size == v.capacity()) v.append_copy($fill);\n"
				. "    else { {$d}->copy($d, v.fresh_slot({$d}->stride), $fill); v.finish_append(); }\n";
		}
		$text = "    const auto& v = *static_cast<const $storage*>(p0);\n";
		if ($op === generic_vector_op::slot)
			return "    const void* $fill = static_cast<const $storage*>(p0)->slot(static_cast<uint64_t>($index), width);\n";
		if ($op === generic_vector_op::remove || $op === generic_vector_op::replace) {
			$text = "    auto& v = *static_cast<$storage*>(const_cast<void*>(p0));\n";
			if ($op === generic_vector_op::remove) return $text . "    ::new (out) int64_t(v.remove(static_cast<uint64_t>($index)));\n";
			return $text . "    auto* slot = v.slot(static_cast<uint64_t>($index), width);\n    if ($d) {$d}->assign(slot, $fill);\n    else __builtin_memmove(slot, $fill, width);\n";
		}
		if ($op === generic_vector_op::read)
			return $text . "    {$d}->copy($d, $out, v.slot(static_cast<uint64_t>($index), {$d}->stride));\n";
		$value = match ($op) {
			generic_vector_op::count => 'v.size()',
			generic_vector_op::empty => 'v.size() == 0',
			generic_vector_op::capacity => 'v.capacity()',
			generic_vector_op::has => "static_cast<uint64_t>($index) < v.size()",
		};
		return $text . "    ::new (out) int64_t($value);\n";
	}

	/** Select the private transport for one required physical projection. */
	private static function parameter(generic_projection $projection): string
	{
		return match ($projection) {
			generic_projection::table => 'scpp_generic::table_fn',
			generic_projection::layout => 'const scpp_generic::physical_layout*',
			generic_projection::replace => 'const scpp_generic::replacement*',
			default => 'const scpp_generic::descriptor*',
		};
	}

	/** Emit source-owned definitions and the declarations for forwarded calls. */
	public static function algorithms(structured_unit $unit, \Closure $definition): string
	{
		$text = '';
		$kinds = $unit->descriptors;
		if (isset($kinds['word'])) {
			$text .= "static constexpr scpp_generic::descriptor g_word{8, 8,\n"
				. "    [](auto*, void* dst, const void* src) { __builtin_memcpy(dst, src, 8); },\n"
				. "    [](auto*, void*) noexcept {}, nullptr};\n";
		}
		foreach (array_diff_key($kinds, ['word' => true, 'string' => true]) as $kind => $projection) {
			if ($projection instanceof table_provider) {
				$arguments = match ($projection->kind) {
					'hash_vector' => 'scpp_ir::vector_hash, int64_t, scpp::vector_int64, true',
					'hash_owner' => 'scpp_ir::owner_hash, scpp::application_control*, int64_t, true, scpp_ir::strong_key',
					default => "scpp::$projection->kind",
				};
				$text .= "static constexpr auto& g_$kind = scpp_generic::table_operation<$arguments>;\n";
				continue;
			}
			if ($projection instanceof lowered_element_layout || $projection instanceof generic_collection_layout || $projection instanceof lowered_replacement) continue;
			if ($projection instanceof lowered_word_read) {
				$type = ($projection->signed ? '' : 'u') . "int{$projection->bits}_t";
				$text .= "static constexpr scpp_generic::descriptor g_$kind{sizeof($type), alignof($type),\n"
					. "    [](auto*, void* dst, const void* src) { $type value; __builtin_memcpy(&value, src, sizeof(value)); ::new (dst) int64_t(value); },\n"
					. "    [](auto*, void*) noexcept {}, nullptr};\n";
				continue;
			}
			if ($projection instanceof lowered_slot_layout) {
				$layout = "$projection->stride, $projection->alignment";
				if (!$projection->copy_bytes) $text .= "static constexpr scpp_generic::physical_layout g_$kind{ $layout };\n";
				else $text .= "static constexpr scpp_generic::descriptor g_$kind{ $layout,\n"
					. "    [](auto*, void* dst, const void* src) { __builtin_memcpy(dst, src, $projection->stride); },\n"
					. "    [](auto*, void*) noexcept {}, nullptr};\n";
				continue;
			}
			[$low, $high] = Lowered_Declarations::integer_bounds($kind);
			$min = $low === PHP_INT_MIN ? 'INT64_MIN' : (string)$low;
			$text .= "static constexpr scpp_generic::integer_descriptor g_$kind{g_word, $min, $high};\n";
		}
		if (isset($kinds['string'])) {
			$text .= "static_assert(sizeof(scpp::string) == " . lowered_slot_layout::TEXT_STRIDE . " && alignof(scpp::string) == " . lowered_slot_layout::TEXT_ALIGNMENT . ");\n";
			$text .= "static constexpr scpp_generic::descriptor g_string{sizeof(scpp::string), alignof(scpp::string),\n"
				. "    [](auto*, void* dst, const void* src) { ::new (dst) scpp::string(*static_cast<const scpp::string*>(src)); },\n"
				. "    [](auto*, void* p) noexcept { static_cast<scpp::string*>(p)->~string(); }, nullptr};\n";
		}
		foreach ($kinds as $kind => $layout) {
			if (!$layout instanceof generic_collection_layout) continue;
			$type = $layout->cpp();
			$args = implode(', ', array_map(static fn(string $child): string => "&g_$child", $layout->children()));
			$args = $args === '' ? 'nullptr' : $args;
			$text .= "static_assert(sizeof($type) == {$layout->stride()} && alignof($type) == 8);\n"
				. "static constexpr const scpp_generic::descriptor* g_args_{$kind}[] = { $args };\n"
				. "static constexpr scpp_generic::descriptor g_$kind{sizeof($type), alignof($type),\n"
				. "    scpp_generic::copy<$type>, scpp_generic::drop<$type>, g_args_$kind};\n";
		}
		foreach ($kinds as $kind => $layout) {
			if (!$layout instanceof lowered_element_layout) continue;
			$copy = $layout->copy;
			if (isset(type_registry::NATIVE_STORAGE[$copy])) {
				$text .= "static_assert(sizeof(scpp::$copy) == $layout->stride && alignof(scpp::$copy) == $layout->alignment);\n"
					. "static constexpr scpp_generic::descriptor g_$copy{sizeof(scpp::$copy), alignof(scpp::$copy), scpp_generic::copy<scpp::$copy>, scpp_generic::drop<scpp::$copy>, nullptr};\n";
			}
			if ($layout->aggregate) {
				$text .= "static_assert(sizeof($copy) <= " . shared_generic_plan::SLOT_BYTES . " && alignof($copy) <= 8 && __is_trivially_copyable($copy));\n"
					. "static constexpr scpp_generic::descriptor g_$copy{sizeof($copy), alignof($copy), scpp_generic::copy<$copy>, scpp_generic::drop<$copy>, nullptr};\n";
			}
			if ($layout->owner) {
				$text .= "static constexpr scpp_generic::element_descriptor g_$kind{\n"
					. "    {sizeof(scpp_ir::control*), alignof(scpp_ir::control*),\n"
					. "    [](auto*, void* dst, const void* src) { ::new (dst) scpp_ir::control*(scpp_ir::retain_$copy(*static_cast<scpp_ir::control* const*>(src))); },\n"
					. "    [](auto*, void* p) noexcept { scpp_ir::drop_$copy(*static_cast<scpp_ir::control**>(p)); }, nullptr}, 0, 0,\n"
					. "    [](auto*, void* dst, void* src) noexcept { scpp_ir::replace(*static_cast<scpp_ir::control**>(dst), *static_cast<scpp_ir::control**>(src), scpp_ir::drop_$copy); },\n"
					. "    [](auto*, void* dst, const void* src) { scpp_ir::replace(*static_cast<scpp_ir::control**>(dst), scpp_ir::retain_$copy(*static_cast<scpp_ir::control* const*>(src)), scpp_ir::drop_$copy); }};\n";
				continue;
			}
			$min = $layout->low === PHP_INT_MIN ? 'INT64_MIN' : (string)$layout->low;
			$move = $layout->native ? "commit<$layout->native>" : 'relocate_bytes';
			$assign = $layout->native ? "replace<$layout->native>" : 'replace_bytes';
			$text .= "static constexpr scpp_generic::element_descriptor g_$kind{g_{$layout->copy}, $min, $layout->high, scpp_generic::$move, scpp_generic::$assign};\n";
		}
		$imports = $unit->shared_imports;
		$visible = $unit->visibility?->plans ?? [];
		$bodies = $unit->algorithms + $visible;
		foreach ($bodies as $plan) {
			if ($plan->callee !== null) $imports[$plan->callee] = [array_fill(0, count($plan->forward), [0, generic_projection::storage]), count($plan->arguments)];
		}
		foreach ($imports as $name => [$descriptors, $inputs]) {
			$params = [...array_map(static fn(array $d): string => self::parameter($d[1]), array_values($descriptors)), ...array_fill(0, $inputs, 'const void*'), 'void*'];
			$text .= 'extern "C" void scpp_g_' . Lowered_Declarations::symbol($name) . '(' . implode(', ', $params) . ");\n";
		}
		foreach ($bodies as $plan) {
			$params = [];
			foreach ($plan->projections() as $name => [, $projection]) $params[] = self::parameter($projection) . " $name";
			foreach ($plan->inputs as $i => $slot) $params[] = "[[maybe_unused]] const void* " . ($plan->ordinary && $slot < 0 ? "raw$i" : "p$i");
			$params[] = '[[maybe_unused]] void* out';
			$foreign = !isset($unit->algorithms[$plan->name]);
			$force = $unit->visibility?->inline($plan);
			$prefix = $foreign ? 'extern "C" { extern inline __attribute__((gnu_inline)) ' : 'extern "C" ';
			if ($force) $prefix .= '__attribute__((always_inline)) ';
			$header = $prefix . 'void scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ") {\n";
			if ($plan->ordinary) {
				foreach ($plan->inputs as $i => $slot) {
					if ($slot < 0) $header .= "    [[maybe_unused]] int64_t p$i = *static_cast<const int64_t*>(raw$i);\n";
				}
				$text .= $definition($unit->operations[$plan->name], $header) . ($foreign ? "}\n" : '');
				continue;
			}
			$text .= $header;
			foreach ($plan->copies as $j => $i) {
				$text .= "    void* a$j = scpp_generic::aligned(__builtin_alloca(d{$i}->stride + d{$i}->alignment - 1), d{$i}->alignment);\n"
					. self::acquire("d$i", "a$j", "p{$plan->arguments[$j]}");
			}
			if ($plan->callee !== null) {
				$args = array_map(static fn(int $i): string => "d$i", $plan->forward);
				foreach ($plan->arguments as $j => $i) $args[] = isset($plan->copies[$j]) ? "a$j" : "p$i";
				$text .= '    scpp_g_' . Lowered_Declarations::symbol($plan->callee) . '(' . implode(', ', [...$args, 'out']) . ");\n";
			} elseif (isset($unit->operations[$plan->name])) {
				$text .= self::stream($unit->operations[$plan->name], $plan);
			} elseif ($plan->source !== null) {
				$text .= "    d{$plan->result}->copy(d{$plan->result}, out, p{$plan->source});\n";
			} else $text .= "    ::new (out) int64_t({$plan->literal});\n";
			$text .= $foreign ? "} }\n" : "}\n";
		}
		return $text;
	}

	/** Write a word directly or acquire a string before committing it to the live C++ slot.
	 * @param list<string> $inputs
	 */
	public static function call(scalar_instruction $step, array $inputs): string
	{
		$kind = $step->callee->output;
		$forward = $step->callee->forwarded;
		$args = $forward ? array_keys($step->callee->shared->projections()) : array_map(static fn(?string $kind): string => $kind === null ? 'nullptr' : "&g_$kind", $step->callee->descriptors);
		foreach ($inputs as $input) $args[] = $forward ? $input : "&($input)";
		$type = $step->callee->string_result() ? 'scpp::string' : generic_collection_layout::tryFrom($kind)?->cpp();
		if (isset(type_registry::NATIVE_STORAGE[$kind])) $type = "scpp::$kind";
		if ($kind === 'element') $args[] = $step->result;
		elseif ($step->callee->void) $args[] = 'nullptr';
		else $args[] = $step->callee->fresh_result ? "storage_$step->result" : ($type ? 'out' : "&$step->result");
		$call = 'scpp_g_' . Lowered_Declarations::symbol($step->callee->shared->name) . '(' . implode(', ', $args) . ');';
		if (!$type || $step->callee->fresh_result) return "    $call\n";
		return "    { alignas($type) unsigned char out[sizeof($type)];\n    $call\n"
			. "    scpp_generic::live guard{&g_$kind, out};\n    $step->result = static_cast<$type&&>(*reinterpret_cast<$type*>(out)); }\n";
	}
}
