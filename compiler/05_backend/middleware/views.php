<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source storage remains live through the check. A transfer is permitted only on success. */
enum View_Input
{
	case borrow_local;
	case owned_value;

	public static function for_operand(ast_expression $source): self
	{
		if ($source instanceof ast_name_expression && $source->member_borrow === null
			&& ($local = $source->local_binding()) !== null && $local->type_def() === $source->type_def()) return self::borrow_local;
		return self::owned_value;
	}
	/** Acquiring preserves a local; transferring commits only on the successful edge. */
	public function owning_result(): View_Result
	{
		return $this === self::borrow_local ? View_Result::acquire : View_Result::transfer;
	}
}

/** On a throwing check the source keeps its cleanup. Only the successful edge produces an owner. */
enum View_Result
{
	case observe;
	case acquire;
	case transfer;
}

/** Consume prepared view selections. The emitting backend owns the pointer and dispatch representation. */
final class Owning_View
{
	/** A local keeps its declared intersection. Preparation can select either constituent for this use. */
	public static function occurrence(intersection_type_definition $stored, type_definition $requested): int
	{
		return match ($requested) {
			$stored => value_conversion::identity,
			$stored->base => value_conversion::intersection_base,
			$stored->capability => value_conversion::intersection_capability,
			default => throw new \LogicException('Unprepared intersection occurrence'),
		};
	}

	/** An admitted upcast preserves empty owners unless the prepared boundary requires presence. */
	public static function implicit(ast_expression $source, int $conversion, \Closure $apply): mixed
	{
		$input = View_Input::for_operand($source);
		return $apply($input, $input->owning_result(), $conversion === value_conversion::require_owner_view);
	}

	/** Evaluate the source once, then apply its prepared test or cast to that value. */
	public static function access(ast_object_access_expression $site, \Closure $operand, \Closure $apply): mixed
	{
		$input = View_Input::for_operand($site->operand);
		// A test only observes. A successful cast acquires from a borrow or may take the
		// evaluated owner. On failure cleanup still owns every evaluated temporary.
		$result = $site->test ? View_Result::observe : $input->owning_result();
		return $apply($site, $operand($site->operand, $input), $input, $result);
	}
}
