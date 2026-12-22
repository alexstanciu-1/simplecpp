<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render the runtime's synchronous structural writer over borrowed lowered storage. */
final class Native_Structural_Export
{

	/** @param callable(string,string):string $field */
	public static function access(lowered_structural_record $record, string $owner, string $member, callable $field): string
	{
		$input = 'item.';
		foreach ($record->bases[$member] ?? [] as $base) {
			$input .= $field($owner, lowered_layout::BASE) . '.';
			$owner = $base;
		}
		return $input . $field($owner, $member);
	}

	/** @param callable(string,string):string $field */
	public static function visitors(lowered_structural_export $export, callable $field): string
	{
		$text = '';
		foreach ($export->records as $name => $record) $text .= "inline void visit_$name(const $name&, scpp::Encoder&);\n";
		foreach ($export->records as $name => $record) {
			$label = self::literal($record->name);
			$count = count($record->fields);
			$text .= "inline void visit_$name([[maybe_unused]] const $name& item, scpp::Encoder& out) {\n"
				. "    out.record($label, $count);\n";
			foreach ($record->fields as $member => $shape) {
				$input = self::access($record, $name, $member, $field);
				if ($shape->projection !== null) $input .= '.' . $field($shape->storage, $shape->projection);
				$text .= '    out.field(' . self::literal($member) . '); '
					. self::visit($shape, $input) . "\n";
			}
			$text .= "    out.end_object();\n}\n";
		}
		$type = match ($export->shape->storage) {
			'sequence' => 'scpp_ir::sequence',
			'shared' => 'scpp::application_control*',
			default => $export->shape->storage,
		};
		$input = $export->shape->projection === null ? 'item' : 'item.' . $field($type, $export->shape->projection);
		return $text . "inline void visit_root(const void* raw, scpp::Encoder& out) {\n"
			. "    const auto& item = *static_cast<$type const*>(raw);\n    "
			. self::visit($export->shape, $input) . "\n}\n";
	}

	/** Render one visit using the published encoding operation and its lowered storage. */
	private static function visit(lowered_structural_shape $shape, string $input, int $depth = 0): string
	{
		return match ($shape->shape) {
			encoding_shape::record => "visit_{$shape->record}($input, out);",
			encoding_shape::owner => "out.owned($input ? scpp_ir::require($input) : nullptr, "
				. "+[](const void* raw, scpp::Encoder& nested) { visit_{$shape->record}(*static_cast<const {$shape->record}*>(raw), nested); });",
			encoding_shape::optional => self::optional($shape, $input, $depth),
			encoding_shape::sequence => self::sequence($shape, $input, $depth),
			encoding_shape::signed_integer => "out.write(static_cast<scpp::int64>($input));",
			encoding_shape::unsigned_integer => "out.write_unsigned($input);",
			encoding_shape::leaf => $shape->storage === 'bool' ? "out.write(static_cast<scpp::bool_t>($input));" : "out.write($input);",
			encoding_shape::null_value => 'out.write_null();',
			default => throw new \LogicException('Unpublished structural export shape'),
		};
	}

	/** Split fields keep presence and payload in separate words. */
	private static function optional(lowered_structural_shape $shape, string $input, int $depth): string
	{
		if (!str_starts_with($shape->storage, 'ir_')) return "out.write($input);";
		$value = "$input.f_payload";
		if ($shape->element->storage === 'f64') $value = "__builtin_bit_cast(double, $value)";
		return "if ($input.f_present) { " . self::visit($shape->element, $value, $depth + 1) . " } else out.write_null();";
	}

	/** The writer cannot mutate the source, so element visits borrow occupied slots. */
	private static function sequence(lowered_structural_shape $shape, string $input, int $depth): string
	{
		$sequence = "items_$depth";
		$index = "i_$depth";
		$item = $shape->storage === 'sequence'
			? "scpp_ir::sequence_slot<{$shape->element->storage}>($sequence, $index)" : "$sequence.at($index)";
		return "{ const auto& $sequence = $input; const auto size = $sequence.size(); out.sequence(size); "
			. "for (int64_t $index = 0; $index < static_cast<int64_t>(size); ++$index) { "
			. self::visit($shape->element, $item, $depth + 1) . ' } out.end_array(); }';
	}

	private static function literal(string $value): string
	{
		return '"' . preg_replace_callback('/[^a-zA-Z0-9_]/s', static fn($match) => sprintf('\\%03o', ord($match[0])), $value) . '"';
	}
}
