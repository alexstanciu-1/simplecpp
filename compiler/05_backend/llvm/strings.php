<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Address of one runtime string with its lifetime managed by the caller. */
final class String_Layout extends Native_Layout
{
	public const int SIZE = 24;

	public function __construct()
	{
		parent::__construct('string', self::SIZE);
	}
}

/** Construct a value in a distinct destination and register cleanup after success. */
final class Llvm_Strings
{
	/** Return a newly constructed string which the consumer must adopt or destroy. */
	public static function make(Function_Plan $plan, Llvm_Expressions $expressions, ast_expression $source, String_Layout $layout): Plan_Value
	{
		if ($source instanceof ast_interpolated_string) {
			$result = $layout->slot($plan);
			$plan->steps[] = new Plan_Native('string_default', [$result]);
			$plan->life->own($result, $plan);
			foreach ($source->parts as $part) {
				$text = $part->type_def() === type_string::instance() ? $expressions->operand($part)
					: self::format($plan, $expressions, $part, $part->text_formatter, $layout);
				self::consume($plan, $text, 'string_append', $result);
			}
			array_pop($plan->life->live);
			return $result;
		}
		if ($source instanceof ast_binary_expression && in_array($source->operator, [binary_operator::add, binary_operator::concatenate], true)
			&& $source->left->type_def() === type_string::instance() && $source->right->type_def() === type_string::instance()) {
			$left = $expressions->operand($source->left);
			$plan->life->own($left, $plan);
			self::consume($plan, $expressions->operand($source->right), 'string_append', $left);
			array_pop($plan->life->live);
			return $left;
		}
		if ($source instanceof ast_cast_expression && in_array($source->conversion() & ~value_conversion::EXTRACT, [value_conversion::format_float64, value_conversion::format_int64, value_conversion::format_bool_t, value_conversion::stringable_text], true)) {
			return self::format($plan, $expressions, $source->operand, $source->text_formatter, $layout, (bool)($source->conversion() & value_conversion::EXTRACT));
		}
		if ($source instanceof ast_string_expression || $source instanceof ast_struct_default) {
			return self::bytes($plan, $layout, $source instanceof ast_string_expression ? $source->bytes() : '');
		}
		if (!$source instanceof ast_name_expression) Function_Plan::unsupported($source);
		$value = $layout->slot($plan);
		$plan->life->invoke($plan, new Plan_Native('string_copy', [$value, $plan->address($source->local_binding())]));
		return $value;
	}

	/** Preserve the exact bytes for literal strings and prepared property names. */
	public static function bytes(Function_Plan $plan, String_Layout $layout, string $bytes): Plan_Value
	{
		$value = $layout->slot($plan);
		$name = 'bytes_' . hash('sha256', $bytes);
		$plan->literals[$name] = $bytes;
		$plan->life->invoke($plan, new Plan_Native('string_init', [$value, new Plan_Value(Plan_Kind::address, '@' . $name),
			new Plan_Value(Plan_Kind::integer, (string)strlen($bytes))]));
		return $value;
	}

	/** Use the settled formatter or the source type's published scalar conversion. */
	private static function format(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $input, runtime_function|ast_function_declaration|null $formatter, String_Layout $layout, bool $extract = false): Plan_Value
	{
		$type = $input->type_def();
		if ($extract && Native_Layout::carrier($type) === null) Function_Plan::unsupported($input);
		$formatter ??= ($extract ? $type->payload_type : $type)->native_string_formatter();
		if (!$formatter instanceof runtime_function || !Fresh_Binding::accepts($formatter, 1)) Function_Plan::unsupported($input);
		$value = $layout->slot($plan);
		$operand = $extract ? $expr->inspect_carrier($input, false) : $expr->operand($input);
		$plan->life->invoke($plan, new Plan_Native(Fresh_Binding::name($formatter, 1), [$value, $operand]));
		return $value;
	}

	/** Select the string before its key, keeping any receiver temporary through the checked operation. */
	public static function index(Function_Plan $plan, Llvm_Expressions $expr, ast_index_expression|ast_index_assignment $site): ?Plan_Value
	{
		$depth = count($plan->life->live);
		$source = $site->receiver;
		if ($source instanceof ast_name_expression && $source->local_binding() !== null) $slot = $plan->address($source->local_binding());
		elseif ($source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration) $slot = $expr->global_place($source);
		elseif ($source instanceof ast_field_expression && !$source->is_dynamic_key()) $slot = $expr->projection($source, true);
		elseif ($site instanceof ast_index_expression) {
			$slot = $expr->operand($source);
			$plan->life->own($slot, $plan);
		} else Function_Plan::unsupported($site);
		$key = $expr->operand($site->index);
		$result = null;
		if ($site instanceof ast_index_assignment) {
			$value = $expr->to_type($site->value, $site->conversion(), type_uint8::instance());
			$plan->life->invoke($plan, new Plan_Native('string_set_byte', [$slot, $key, $value]));
		} else {
			$result = $plan->temporary(Plan_Kind::uint8);
			$plan->life->invoke($plan, new Plan_Native('string_byte_at', [$slot, $key], $result));
		}
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Release the temporary on normal and exceptional exits. */
	public static function consume(Function_Plan $plan, Plan_Value $value, string $operation, ?Plan_Value $destination = null): void
	{
		$depth = count($plan->life->live);
		$plan->life->own($value, $plan);
		$args = $destination === null ? [$value] : [$destination, $value];
		$plan->life->invoke($plan, new Plan_Native($operation, $args));
		$plan->life->close($plan, $depth);
	}
}
