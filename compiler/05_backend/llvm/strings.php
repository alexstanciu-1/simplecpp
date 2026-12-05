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
		if ($source instanceof ast_field_expression && !$source->is_dynamic_key()) return Llvm_Owners::copy($plan, $expressions->projection($source));
		if ($source instanceof ast_cast_expression && in_array($source->conversion(), [value_conversion::format_int64, value_conversion::format_bool_t, value_conversion::stringable_text], true)) {
			return self::format($plan, $expressions, $source->operand, $source->text_formatter, $layout);
		}
		$value = $layout->slot($plan);
		if ($source instanceof ast_name_expression) {
			$args = [$value, $plan->address($source->local_binding())];
			$plan->life->invoke($plan, new Plan_Native('string_copy', $args));
		} elseif ($source instanceof ast_string_expression || $source instanceof ast_struct_default) {
			$bytes = $source instanceof ast_string_expression ? $source->bytes() : '';
			$name = 'bytes_' . hash('sha256', $bytes);
			$plan->literals[$name] = $bytes;
			$plan->life->invoke($plan, new Plan_Native('string_init', [$value, new Plan_Value(Plan_Kind::address, '@' . $name),
				new Plan_Value(Plan_Kind::integer, (string)strlen($bytes))]));
		} else Function_Plan::unsupported($source);
		return $value;
	}

	/** Use the settled formatter or the source type's published scalar conversion. */
	private static function format(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $input, runtime_function|ast_function_declaration|null $formatter, String_Layout $layout): Plan_Value
	{
		$formatter ??= $input->type_def()->native_string_formatter();
		if (!$formatter instanceof runtime_function || !Fresh_Binding::accepts($formatter, 1)) Function_Plan::unsupported($input);
		$value = $layout->slot($plan);
		$operand = $expr->operand($input);
		$plan->life->invoke($plan, new Plan_Native(Fresh_Binding::name($formatter, 1), [$value, $operand]));
		return $value;
	}

	/** Compare the captured bytes and end both argument lifetimes before branching. */
	public static function equal(Function_Plan $plan, Llvm_Expressions $expressions, ast_binary_expression $source): Plan_Value
	{
		$depth = count($plan->life->live);
		$left = $expressions->operand($source->left);
		$plan->life->own($left, $plan);
		$right = $expressions->operand($source->right);
		$plan->life->own($right, $plan);
		$result = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Native('string_equal', [$left, $right], $result);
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
