<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit shared definitions and direct calls using the private address convention. */
final class Cpp_Generics
{
	/** Compare only present payloads. Floating equality preserves signed zero and NaN semantics. */
	public static function equality(string $name, lowered_equality $layout): string
	{
		$text = "static int64_t g_$name(const void* a, const void* b) {\n";
		if ($type = $layout->carrier) {
			$text .= "    auto& x = *static_cast<const $type*>(a); auto& y = *static_cast<const $type*>(b);\n"
				. "    if (!x.f_present || !y.f_present) return x.f_present == y.f_present;\n";
			$equal = $layout->floating ? "__builtin_bit_cast(double, x.f_payload) == __builtin_bit_cast(double, y.f_payload)"
				: "x.f_payload == y.f_payload";
		} elseif ($layout->floating) {
			$text .= "    double x, y; __builtin_memcpy(&x, a, 8); __builtin_memcpy(&y, b, 8);\n";
			$equal = "x == y";
		} else $equal = "__builtin_memcmp(a, b, " . intdiv($layout->bits, 8) . ") == 0";
		return $text . "    return $equal;\n}\n";
	}

	/** Render only the selected storage operation. Branches and cleanup belong to the function. */
	public static function leaf(collection_leaf $s, string $index): string
	{
		$base = $s->receiver->name;
		$input = $s->input?->name ?? 'nullptr';
		$out = $s->output?->name;
		$slot = $s->slot?->name;
		if ($s->op === 'sparse_word') {
			return "    __builtin_memcpy(&$out, $base, sizeof($out));\n";
		}
		$limit = $s->op === 'sparse_count' ? sparse_header::LIVE : sparse_header::LIMIT;
		$controls = sparse_header::CONTROLS;
		$empty = sparse_header::EMPTY;
		if (str_starts_with($s->op, 'sparse_') && ($s->op !== 'sparse_masks'))
		{
			$read = "const auto* h=static_cast<const unsigned char*>($base);
        uint32_t n; __builtin_memcpy(&n,h+$limit,4);\n";
			if ($s->op === 'sparse_count' || $s->op === 'sparse_capacity') return "    { $read        $out=n; }\n";
			$read .= "        if (uint64_t($index)>=n) scpp_ir::buffer_failure(1);
        const unsigned char* c; __builtin_memcpy(&c,h+$controls,8);\n";
			if ($s->op === 'sparse_control') return "    { $read        $out=c[$index]; }\n";
			if ($s->op !== 'sparse_slot') throw new \LogicException($s->op);
			$data = sparse_header::DATA;
			$offset = '';
			if ($s->member !== null) {
				$fields = sparse_header::FIELDS;
				$pos = sparse_header::FIELD_BYTES * $s->member;
				$read .= "        const unsigned char* fields; uint64_t offset;
        __builtin_memcpy(&fields,reinterpret_cast<const unsigned char*>($s->buffer)+$fields,8);
        __builtin_memcpy(&offset,fields+$pos,8);\n";
				$offset = ' + offset';
			}
			return "    const auto* $slot = [&](){
        $read        if (c[$index]>=$empty) scpp_ir::buffer_failure(1);
        const unsigned char* p; __builtin_memcpy(&p,h+$data,8);
        return p+uint64_t($index)*{$s->buffer}->width$offset;
    }();\n";
		}
		if ($s->op === 'sparse_masks')
		{
			$deleted = sparse_header::DELETED;
			return "    {
				const unsigned char* c; uint32_t limit;
				__builtin_memcpy(&c,static_cast<const unsigned char*>($base)+$controls,8);
				__builtin_memcpy(&limit,static_cast<const unsigned char*>($base)+$limit,4);
				const uint64_t tag=$input;
				if (!limit || uint64_t($index)>limit || tag>=$empty) scpp_ir::buffer_failure(1);
				using Bytes=unsigned char __attribute__((ext_vector_type(16)));
				using Bits=bool __attribute__((ext_vector_type(16)));
				Bytes x; __builtin_memcpy(&x,c+$index,16);
				auto mask=[](auto v){return uint64_t(__builtin_bit_cast(uint16_t,__builtin_convertvector(v,Bits)));};
				$out=__builtin_bit_cast(int64_t,mask(x==uint8_t(tag)) | (mask(x==uint8_t($empty))<<16) | (mask(x==uint8_t($deleted))<<32) | (mask(x<uint8_t($empty))<<48));
			}\n";
		}
		if ($s->op === 'group_masks') {
			$tail = intdiv(32, (int)$s->stride) - 1;
			return "    {
				const auto& buf=*static_cast<const scpp_ir::buffer_header*>($base);
				const uint64_t start=uint64_t($index);
				if (start >= (buf.live > $tail ? buf.live-$tail : 0)) scpp_ir::buffer_failure(1);
				using Bytes=unsigned char __attribute__((ext_vector_type(32)));
				using Mask=bool __attribute__((ext_vector_type(32)));
				Bytes block;
				__builtin_memcpy(&block,buf.data+start*$s->stride,32);
				const auto candidates=__builtin_convertvector(block==static_cast<unsigned char>($input), Mask);
				const auto empty=__builtin_convertvector(block==static_cast<unsigned char>(0), Mask);
				$out=__builtin_bit_cast(int64_t, (uint64_t(__builtin_bit_cast(uint32_t,empty))<<32) | __builtin_bit_cast(uint32_t,candidates));
			}\n";
		}
		if ($s->policy !== null) {
			$op = array_search($s->op, table_provider::OPS, true);
			$key = $s->key?->name ?? 'nullptr';
			if ($s->op === 'snapshot') return "    {$s->policy}($op, $base, $index, &$key, &$out, $slot);\n";
			// Fixed reference parameters are C++ lvalues. Erased key places already carry an address.
			if ($s->key && ($s->op === 'next' || $s->key->type !== 'element')) $key = "&$key";
			if ($s->word) {
				// A word table may deliver eight bytes to an exact-width result. Managed reads stay direct.
				$word = $s->word->name;
				$test = $s->op === 'lookup' ? "$slot = nullptr != " : '';
				$present = $s->op === 'lookup' ? " && $slot" : '';
				return "    { bool compact = {$s->stride}->stride < sizeof($word);\n"
					. "      $test{$s->policy}($op, $base, $index, $key, nullptr, compact ? static_cast<void*>(&$word) : $out);\n"
					. "      if (compact$present) __builtin_memcpy($out, &$word, {$s->stride}->stride); }\n";
			}
			$result = $out === null ? 'nullptr' : "&$out";
			$prefix = $slot ? "auto* $slot = " : '';
			return "    {$prefix}{$s->policy}($op, $base, $index, $key, $input, $result);\n";
		}
		if ($s->uses_buffer()) {
			$header = $s->receiver->wide_header ? 'wide_buffer_header' : 'buffer_header';
			$max = $s->receiver->wide_header ? 'INT64_MAX' : 'UINT32_MAX';
			$b = $s->receiver->type === 'sequence' ? "(&$base)" : "static_cast<scpp_ir::{$header}*>(const_cast<void*>(static_cast<const void*>($base)))";
			$l = $s->buffer !== null && str_starts_with($s->buffer, 'buffer_') ? Scalar_Cpp::buffer_layout(substr($s->buffer, 7)) : "*$s->buffer";
			if ($s->receiver->type === 'sequence' || $s->input?->type === 'i64') $input = "&$input";
			if ($n = $s->receiver->inline_slots) {
				$count = $s->receiver->wide_header ? 'uint64_t' : 'uint32_t';
				$p = $s->receiver->type === 'sequence' ? "&$base" : $base;
				$ref = "scpp_ir::inline_access<$count>($l,$p,$n)";
				$b = "($ref.view())";
				$op = match ($s->op) {
					'replace' => "$ref.write($index,$input)",
					'count' => "$out = {$b}.live", 'capacity' => "$out = {$b}.limit",
					'buffer_index' => "if (uint64_t($index) >= {$b}.live) scpp_ir::buffer_failure(1)",
					'buffer_capacity' => "if (uint64_t($index) > $max) scpp_ir::buffer_failure(3)",
					'reserve' => "$ref.grow($index)", 'compact' => "$ref.compact($index)", 'clear' => "$ref.truncate(0)",
					'reset' => "$ref.drop()", 'erase' => "$ref.erase($index)", 'truncate' => "$ref.truncate($index)", 'append' => "$ref.append($input)",
					'slot' => "auto* $slot = {$b}.data + uint64_t($index) * ($l).width",
				};
				return "    $op;\n";
			}
			$op = match ($s->op) {
				'construct_repeated' => "scpp_ir::buffer_construct_repeated($l, *$b, $index, $input)",
				'replace' => $s->delivery ? "scpp_ir::buffer_write($l, *$b, $index, $input, $s->delivery)" : "scpp_ir::buffer_write($l, *$b, $index, $input)",
				'count' => "$out = {$b}->live", 'capacity' => "$out = {$b}->limit",
				'publish' => "++{$b}->live",
				'buffer_spare' => "if ({$b}->live >= {$b}->limit) scpp_ir::buffer_failure(0)",
				'buffer_index' => "if (uint64_t($index) >= {$b}->live) scpp_ir::buffer_failure(1)",
				'buffer_list' => "if (uint64_t($index) >= {$b}->live) scpp_ir::buffer_failure(4)",
				'buffer_map' => "if (uint64_t($index) >= {$b}->live) scpp_ir::buffer_failure(5)",
				'buffer_capacity' => "if (uint64_t($index) > $max) scpp_ir::buffer_failure(3)",
				'reserve' => "scpp_ir::buffer_grow($l, *$b, $index)",
				'compact' => "scpp_ir::buffer_compact($l, *$b, $index)",
				'clear' => "scpp_ir::buffer_shrink($l, *$b, 0)",
				'reset' => "scpp_ir::buffer_drop($l, *$b)",
				'erase' => "scpp_ir::buffer_erase($l, *$b, $index)",
				'truncate' => "scpp_ir::buffer_truncate($l, *$b, $index)",
				'append' => $s->delivery ? "scpp_ir::buffer_append($l, *$b, $input, $s->delivery)" : "scpp_ir::buffer_append($l, *$b, $input)",
				'slot' => "auto* $slot = {$b}->data + uint64_t($index) * ($l).width",
			};
			return "    $op;\n";
		}
		$v = $s->receiver->type === 'sequence' ? "(&$base)" : "static_cast<scpp::detail::vector_storage*>(const_cast<void*>(static_cast<const void*>($base)))";
		if ($s->op === 'next') {
			$pos = $s->key->name;
			return "    $out = $pos < $index && uint64_t($pos) < {$v}->size();\n"
				. "    auto* $slot = $out ? {$v}->slot($pos++, {$s->stride}->stride) : nullptr;\n";
		}
		if ($s->op === 'append' && $s->word) {
			$word = $s->word->name;
			return "    if ($input == &$word) {\n"
				. "        __builtin_memcpy({$v}->fresh_slot(sizeof($word)), &$word, sizeof($word));\n"
				. "        {$v}->finish_append();\n"
				. "    } else {$v}->append_copy($input);\n";
		}
		$expr = match ($s->op) {
			'row' => "auto* $slot = {$v}->slot(uint64_t($index), sizeof(scpp::detail::vector_storage))",
			'slot' => "auto* $slot = {$v}->slot(uint64_t($index), {$s->stride}->stride)",
			'count' => "$out = {$v}->size()",
			'empty' => "$out = {$v}->size() == 0",
			'capacity' => "$out = {$v}->capacity()",
			'has' => "$out = uint64_t($index) < {$v}->size()",
			'remove' => "$out = {$v}->remove(uint64_t($index))",
			'buffer_spare' => "if ({$v}->size() >= {$v}->capacity()) scpp_ir::buffer_failure(0)",
			'buffer_index' => "if (uint64_t($index) >= {$v}->size()) scpp_ir::buffer_failure(1)",
			'buffer_capacity' => "if (uint64_t($index) > UINT32_MAX) scpp_ir::buffer_failure(3)",
			'truncate' => "if (uint64_t($index) > {$v}->size()) scpp_ir::buffer_failure(2);\n    {$v}->resize(uint64_t($index), nullptr)",
			'append' => "{$v}->append_copy($input)",
			'compact' => "{$v}->compact($index)",
			'clear' => "{$v}->clear()",
			'reserve' => "{$v}->checked_reserve($index)",
			'resize' => "{$v}->checked_resize($index, $input)",
		};
		return "    $expr;\n";
	}

	/** Select the private transport for one required physical projection.
	 * @param array<string,string> $headers */
	private static function parameter(generic_projection $projection, array &$headers): string
	{
		// A forwarding unit can use layout parameters without owning any concrete buffer.
		if ($projection === generic_projection::buffer || $projection === generic_projection::transfer) {
			$headers['dense_vector'] = "#include <scpp/detail/shared_vector_storage.hpp>\n";
			return 'const scpp::detail::element_layout*';
		}
		return match ($projection) {
			generic_projection::member => 'const scpp_generic::member*',
			generic_projection::initialize => 'scpp_generic::init_fn',
			generic_projection::hashing => 'scpp_generic::hash_fn',
			generic_projection::presence => 'scpp_generic::observe_fn',
			generic_projection::equality => 'scpp_generic::equal_fn',
			generic_projection::table => 'scpp_generic::table_fn',
			default => 'const scpp_generic::descriptor*',
		};
	}

	/** Declare the same descriptor-first boundary for application and private module callers.
	 * @param array<string,physical_projection> $descriptors
	 * @param array<string,string> $headers */
	public static function import_declaration(string $symbol, array $descriptors, int $inputs, array &$headers = []): string
	{
		$params = [];
		foreach ($descriptors as $projection) $params[] = self::parameter($projection->kind, $headers);
		$params = [...$params, ...array_fill(0, $inputs, 'const void*'), 'void*'];
		return 'extern "C" void ' . $symbol . '(' . implode(', ', $params) . ");\n";
	}

	/**
	 * Specialize only the guarded call. The other call keeps the original descriptor ABI.
	 * @param string[] $params
	 * @param string[] $bindings
	 */
	private static function guarded_body(shared_generic_plan $plan, array $params /** list<string> */,
		array $bindings /** array<string,string> */, string &$header): string
	{
		$id = 'body_' . Lowered_Declarations::symbol($plan->link_name);
		$args = array_keys($plan->projections());
		foreach ($plan->inputs as $i => $slot) $args[] = $slot < 0 || isset($plan->record->fixed_references[$i]) ? "raw$i" : "p$i";
		$args[] = 'out';
		$guards = [];
		foreach ($bindings as $field => $symbol) $guards[] = "$field == &$symbol";
		$direct = array_map(static fn(string $arg): string => match ($bindings[$arg] ?? null) {
			'g_key_equal_word' => '&sparse_word_equal',
			'g_key_hash_word' => '&g_key_hash_word',
			default => $arg,
		}, $args);
		$dispatch = $header . '    if (' . implode(' && ', $guards) . ") {\n"
			. "        [[clang::always_inline]] $id(" . implode(', ', $direct) . ");\n"
			. "    } else {\n        [[clang::noinline]] $id(" . implode(', ', $args) . ");\n    }\n}\n";
		$header = "static void $id(" . implode(', ', $params) . ") {\n";
		return $dispatch;
	}

	/** Emit source-owned definitions and the declarations for forwarded calls.
	 * @param array<string,string> $headers */
	public static function algorithms(structured_unit $unit, \Closure $definition, array &$headers): string
	{
		$text = '';
		$kinds = $unit->descriptors;
		if ($unit->provider_loops || isset($kinds['key_equal_word'])) {
			$text .= "extern \"C\" int64_t g_key_equal_word(const void*, const void*) noexcept;\n";
		}
		if ($unit->provider_loops) {
			$text .= "extern \"C\" int64_t g_key_hash_word(const void*) noexcept;\n"
				. "static inline int64_t sparse_word_equal(const void* a, const void* b) noexcept {\n"
				. "    return __builtin_memcmp(a, b, sizeof(uint64_t)) == 0;\n}\n";
		}
		if (isset($kinds['word'])) {
			$text .= "static constexpr scpp_generic::descriptor g_word{8, 8,\n"
				. "    [](auto*, void* dst, const void* src) { __builtin_memcpy(dst, src, 8); },\n"
				. "    [](auto*, void*) noexcept {}, nullptr};\n";
		}
		foreach (array_diff_key($kinds, ['word' => true, 'string' => true, 'element_required' => true]) as $kind => $projection) {
			if ($projection instanceof physical_member_layout) {
				$text .= "static constexpr scpp_generic::member g_$kind{{$projection->offset}, " . (int)$projection->normalized . "};\n";
				continue;
			}
			if (str_starts_with($kind, 'presence_')) {
				$body = $kind === 'presence_always' ? 'return 1;' : 'int64_t tag; __builtin_memcpy(&tag, p, sizeof(tag)); return tag;';
				$text .= "static int64_t g_$kind([[maybe_unused]] const void* p) noexcept { $body }\n";
				continue;
			}
			if (str_starts_with($kind, 'key_hash_')) {
				$text .= "extern \"C\" int64_t g_$kind(const void*) noexcept;\n";
				continue;
			}
			if (($kind === 'key_equal_word') || str_starts_with($kind, 'equal_')) continue;
			if ($projection instanceof table_provider) {
				$arguments = match ($projection->kind) {
					'hash_record', 'hash_record_string' => Native_Record_Table::generic_arguments($projection),
					'hash_optional_word' => 'scpp_ir::optional_word_hash, int64_t, scpp_ir::optional_word, true',
					'hash_string_optional_word' => 'scpp_ir::string_optional_word_hash, scpp::string, scpp_ir::optional_word, true',
					'hash_vector' => 'scpp_ir::vector_hash, int64_t, scpp::vector_int64, true',
					'hash_callable' => 'scpp_ir::callable_hash, scpp::string, scpp::application_control*, true, scpp::string, scpp_ir::strong_key',
					'hash_integer_owner' => 'scpp_ir::integer_owner_hash, int64_t, scpp::application_control*, true, int64_t, scpp_ir::strong_key',
					'hash_owner' => 'scpp_ir::owner_hash, scpp::application_control*, int64_t, true, scpp_ir::strong_key',
					default => "scpp::$projection->kind",
				};
				$text .= "static constexpr auto& g_$kind = scpp_generic::table_operation<$arguments>;\n";
				continue;
			}
			if ($projection instanceof lowered_element_layout || $projection instanceof generic_collection_layout) continue;
			if ($projection instanceof lowered_slot_layout) {
				$layout = "$projection->stride, $projection->alignment";
				$text .= "static constexpr scpp_generic::descriptor g_$kind{ $layout,\n"
					. "    [](auto*, void* dst, const void* src) { __builtin_memcpy(dst, src, $projection->stride); },\n"
					. "    [](auto*, void*) noexcept {}, nullptr};\n";
				continue;
			}
			[$low, $high] = Lowered_Declarations::integer_bounds($kind);
			$min = $low === PHP_INT_MIN ? 'INT64_MIN' : (string)$low;
			$text .= "static constexpr scpp_generic::integer_descriptor g_$kind{g_word, $min, $high};\n";
		}
		if (isset($kinds['string'])) {
			$text_type = lowered_slot_layout::TEXT_TYPE;
			$text .= "static_assert(sizeof($text_type) == " . lowered_slot_layout::TEXT_STRIDE . " && alignof($text_type) == " . lowered_slot_layout::TEXT_ALIGNMENT . ");\n";
			$text .= "static constexpr scpp_generic::descriptor g_string{sizeof($text_type), alignof($text_type),\n"
				. "    [](auto*, void* dst, const void* src) { ::new (dst) $text_type(*static_cast<const $text_type*>(src)); },\n"
				. "    [](auto*, void* p) noexcept { static_cast<$text_type*>(p)->~string(); }, nullptr};\n";
		}
		foreach ($kinds as $kind => $layout) {
			if (!$layout instanceof generic_collection_layout) continue;
			$type = $layout === generic_collection_layout::compact ? Scalar_Cpp::owner_type(substr($kind, 8)) : $layout->cpp();
			$args = implode(', ', array_map(static fn(string $child): string => "&g_$child", $layout->children()));
			$args = $args === '' ? 'nullptr' : $args;
			$stride = $layout === generic_collection_layout::compact ? compact_buffer::bytes(substr($kind, 8)) : $layout->stride();
			$text .= "static_assert(sizeof($type) == $stride && alignof($type) == 8);\n"
				. "static constexpr const scpp_generic::descriptor* g_args_{$kind}[] = { $args };\n"
				. "static constexpr scpp_generic::descriptor g_$kind{sizeof($type), alignof($type),\n"
				. "    scpp_generic::copy<$type>, scpp_generic::drop<$type>, g_args_$kind};\n";
		}
		foreach ($kinds as $kind => $layout) {
			if (!$layout instanceof lowered_element_layout) continue;
			$copy = $layout->copy;
			if (lowered_element_layout::native_profile($copy)) {
				$native = Scalar_Cpp::result_type($copy);
				$text .= "static_assert(sizeof($native) == $layout->stride && alignof($native) == $layout->alignment);\n"
					. "static constexpr scpp_generic::descriptor g_$copy{sizeof($native), alignof($native), scpp_generic::copy<$native>, scpp_generic::drop<$native>, nullptr};\n";
			}
			if ($layout->aggregate) {
				if (($unit->provider_layouts[$copy] ?? null)?->composed_range) {
					$text .= "static constexpr scpp_generic::range_value g_{$kind}{ {$copy}::scpp_range.range };\n";
					continue;
				}
				if (isset($unit->record_providers[$copy])) {
					[$acquire, $release] = $unit->record_providers[$copy];
					// The native object owns its members. One catch releases the complete initialized shell.
					$assign = clone $acquire;
					$assign->instructions = array_values(array_filter($assign->instructions, static fn($step) => !$step instanceof lowered_cleanup_local));
					$text .= $definition($release, "static void release_$copy($copy& dst) noexcept {\n")
						. $definition($assign, "static void acquire_$copy($copy& dst, const $copy& src) {\n")
						. "static void drop_$copy(const scpp_generic::descriptor*, void* p) noexcept {\n"
						. "    auto& dst = *static_cast<$copy*>(p); release_$copy(dst); dst.~$copy();\n}\n"
						. "static void copy_$copy(const scpp_generic::descriptor* d, void* p, const void* src) {\n"
						. "    auto& dst = *::new (p) $copy{};\n    try { acquire_$copy(dst, *static_cast<const $copy*>(src)); }\n"
						. "    catch (...) { drop_$copy(d, p); throw; }\n}\n"
						. "static constexpr scpp_generic::descriptor g_$kind{sizeof($copy), alignof($copy), copy_$copy, drop_$copy, nullptr};\n";
					continue;
				}
				$text .= "static_assert(__is_trivially_copyable($copy));\n"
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
			$native = str_starts_with($copy, 'compact_') ? Scalar_Cpp::owner_type(substr($copy, 8)) : (lowered_element_layout::native_profile($copy) ? Scalar_Cpp::result_type($copy) : $layout->native);
			$move = $native ? "commit<$native>" : 'relocate_bytes';
			$assign = $native ? "replace<$native>" : 'replace_bytes';
			$text .= "static constexpr scpp_generic::element_descriptor g_$kind{g_{$layout->copy}, $min, $layout->high, scpp_generic::$move, scpp_generic::$assign};\n";
		}
		if (isset($kinds['element_required'])) {
			$text .= "static constexpr scpp_generic::descriptor g_element_required{sizeof(scpp_ir::control*), alignof(scpp_ir::control*),\n"
				. "    [](auto* d, void* dst, const void* src) { scpp_ir::require(*static_cast<scpp_ir::control* const*>(src)); g_element_shared.copy(d, dst, src); },\n"
				. "    g_element_shared.drop, nullptr};\n";
		}
		$imports = $unit->shared_imports;
		$visible = $unit->visibility?->plans ?? [];
		$bodies = $unit->algorithms + $visible;
		foreach ($imports as $name => [$descriptors, $inputs]) {
			$text .= self::import_declaration('scpp_g_' . Lowered_Declarations::symbol($name), $descriptors, $inputs, $headers);
		}
		foreach ($bodies as $plan) {
			$params = [];
			// An ABI projection may be needed only by the caller, even for a dense shared body.
			foreach ($plan->projections() as $name => $projection) {
				$params[] = '[[maybe_unused]] ' . self::parameter($projection->kind, $headers) . " $name";
			}
			foreach ($plan->inputs as $i => $slot) $params[] = "[[maybe_unused]] const void* " . ($slot < 0 || isset($plan->record->fixed_references[$i]) ? "raw$i" : "p$i");
			$params[] = '[[maybe_unused]] void* out';
			$foreign = !isset($unit->algorithms[$plan->name]);
			$force = $unit->visibility?->inline($plan);
			$prefix = $foreign ? 'extern "C" { extern inline __attribute__((gnu_inline)) ' : 'extern "C" ';
			if ($force) $prefix .= '__attribute__((always_inline)) ';
			$header = $prefix . 'void scpp_g_' . Lowered_Declarations::symbol($plan->link_name) . '(' . implode(', ', $params) . ") {\n";
			$bindings = $unit->provider_loops[$plan->name] ?? [];
			$dispatch = $bindings ? self::guarded_body($plan, $params, $bindings, $header) : '';
			foreach ($plan->inputs as $i => $slot) {
				if ($fixed = $plan->record->fixed_references[$i] ?? null) {
					$type = $fixed === 'text' ? lowered_slot_layout::TEXT_TYPE : 'int64_t';
					$header .= "    [[maybe_unused]] auto& p$i = *static_cast<$type*>(const_cast<void*>(raw$i));\n";
				} elseif ($slot < 0) $header .= "    [[maybe_unused]] int64_t p$i = *static_cast<const int64_t*>(raw$i);\n";
			}
			$text .= $definition($unit->operations[$plan->name], $header) . $dispatch . ($foreign ? "}\n" : '');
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
		$args = array_map(static function (?lowered_descriptor $provider): string {
			if ($provider === null) return 'nullptr';
			if ($provider->role === descriptor_role::parameter) return $provider->name;
			if (($range = $provider->range_provider()) !== null) return '&' . Scalar_Cpp::buffer_layout($range);
			if ($provider->role === descriptor_role::initialize) {
				$wrapper = generic_collection_layout::tryFrom($provider->slot);
				return $wrapper ? '&scpp_generic::construct<' . $wrapper->cpp() . '>' : "&scpp_generic::construct_owner<$provider->slot>";
			}
			return "&g_$provider->name";
		}, $step->callee->bindings);
		$setup = '';
		foreach ($inputs as $i => $input) {
			if ($adapter = $step->callee->adapters[$i] ?? null) {
				$source = match (explode('_', $adapter)[0]) {
					'address' => 'void', 'u8' => 'uint8_t', 'i64' => 'int64_t',
				};
				$result = str_ends_with($adapter, '_flag') ? 'uint8_t' : 'int64_t';
				$setup .= "    auto target$i = $input; auto cb$i = scpp_generic::bind<$source, $result>(target$i);\n";
				$args[] = "&cb$i";
			} else $args[] = $forward && !in_array($step->arguments[$i]->type, ['i64', 'string'], true) ? $input : "&($input)";
		}
		$owner = $step->callee->buffers['result'] ?? null;
		$type = $step->callee->string_result() ? lowered_slot_layout::TEXT_TYPE : generic_collection_layout::tryFrom($kind)?->cpp();
		if ($owner !== null) {
			$type = Scalar_Cpp::owner_type($owner);
			$kind = 'compact_' . $owner;
		}
		if (lowered_element_layout::native_profile($kind)) $type = Scalar_Cpp::result_type($kind);
		if ($kind === 'element') $args[] = $step->result;
		elseif ($step->callee->void) $args[] = 'nullptr';
		else $args[] = $step->callee->fresh_result ? "storage_$step->result" : ($type ? 'out' : "&$step->result");
		$call = 'scpp_g_' . Lowered_Declarations::symbol($step->callee->shared->link_name) . '(' . implode(', ', $args) . ');';
		if ($setup !== '') $call = "{\n$setup    $call }";
		if (!$type || $step->callee->fresh_result) return "    $call\n";
		return "    { alignas($type) unsigned char out[sizeof($type)];\n    $call\n"
			. "    scpp_generic::live guard{&g_$kind, out};\n    $step->result = static_cast<$type&&>(*reinterpret_cast<$type*>(out)); }\n";
	}
}
