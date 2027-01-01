<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prove that prepared loop operations preserve the selected collection storage. */
final class Iteration_Observation
{
	/** A trusted HashKey observer consumes an address synchronously. An effectful sibling
	 * could invalidate a selected slot before the observation. */
	public static function observe_key(ast_expression $read, ?ast_expression $sibling = null): void
	{
		if (!$read instanceof ast_probe_word || $read->op !== '__runtime_sparse_read' || !Generic_Policy::sparse_borrow()) return;
		if ($sibling !== null && (!$sibling instanceof ast_name_expression || !$sibling->local_binding() instanceof ast_parameter_declaration)) return;
		$read->borrow_read();
	}

	/** Prove a complete block suffix. A call, escape, unknown effect or owner write ends the proof.
	 * @param list<ast_statement> $statements */
	public static function projections(array $statements): void
	{
		if (!Generic_Policy::sparse_borrow()) return;
		$observed = [];
		for ($i = count($statements) - 1; $i >= 0; --$i) {
			$s = $statements[$i];
			if ($s::class === ast_local_declaration::class && ($read = $s->initializer) instanceof ast_probe_word
				&& $read->op === '__runtime_sparse_read' && self::pure_word($read->args[1])
				&& $s->type_def() === $read->type_def() && $s->type_def() instanceof generic_parameter_type
				&& $s->type_def()->has_hash_policy()) {
				if (isset($observed[spl_object_id($s)]) && $s->parent instanceof ast_statement_block
					&& $s->parent->statements === $statements) $read->borrow_read();
				continue;
			}
			if ($s instanceof ast_if_statement) {
				foreach ($s->arms as $arm) {
					$e = $arm->condition;
					if ($e instanceof ast_key_equivalence && $e->left instanceof ast_name_expression
						&& ($local = $e->left->local_binding()) instanceof ast_local_declaration
						&& $e->right instanceof ast_name_expression && $e->right->local_binding() instanceof ast_parameter_declaration)
						$observed[spl_object_id($local)] = true;
					elseif ($e && !self::pure_word($e)) return;
					foreach ($arm->body->statements as $inner) if (!self::scalar_write($inner)) return;
				}
			} elseif (!self::scalar_write($s)) return;
		}
	}

	private static function scalar_write(ast_statement $s): bool
	{
		return $s::class === ast_assignment_statement::class && $s->local_def()::class === ast_local_declaration::class
			&& self::plain($s->local_def()->type_def()) && self::pure_word($s->value);
	}

	private static function pure_word(ast_expression $e): bool
	{
		return self::plain($e->type_def()) && ($e->is_effect_free_literal()
			|| ($e::class === ast_name_expression::class && $e->local_binding())
			|| ($e::class === ast_binary_expression::class && in_array($e->operator, [binary_operator::add, binary_operator::subtract], true)
				&& self::pure_word($e->left) && self::pure_word($e->right)));
	}

	/** Retaining the shared owner keeps its field alive. A different handle can still replace the collection. */
	public static function protect_field(ast_foreach_statement $loop): void
	{
		if (($loop->key && !self::primitive($loop->key->type_def()))
			|| !self::stable($loop->body, $loop->value)) {
			throw new diagnostic($loop->source(), $loop->byte_start(),
				'Cannot prove collection field stability during writable foreach');
		}
	}

	/** Scalar and text replacement cannot retire an owner or invoke an authored destructor. */
	private static function primitive(type_definition $type): bool
	{
		return self::plain($type) || ($type->scalar_kind() === value_kind::string);
	}

	/** Only a chain of inline fields on this iteration may be updated through the retained collection. */
	private static function element_write(ast_statement $write, ast_writable_element $item): bool
	{
		if (($write instanceof ast_field_assignment) || ($write instanceof ast_property_compound)
			|| ($write instanceof ast_property_update))
		{
			$field = $write->target;
			if (!($field instanceof ast_field_expression) || !self::primitive($field->type_def())) return false;
			$root = $field->record_field_root();
			if (($root->field_access !== record_access::inline) || !($root->receiver instanceof ast_name_expression)
				|| !$root->receiver->refers_to($item)) return false;
		}
		else {
			if ((($write::class !== ast_assignment_statement::class) && ($write::class !== ast_update_statement::class))
				|| ($write->selected !== null)) return false;
			$key = $item->parent->key;
			if (!($key && $write->writes_to($key)) && !($write->writes_to($item) && self::primitive($item->type_def()))) return false;
		}
		if ($write instanceof ast_update_statement) return true;
		return value_conversion::preserves_inline_storage($write->conversion()) && self::stable_value($write->value, $item);
	}

	/** Keep the same survival proof for a consumed update and a discarded one. */
	private static function stable_value(ast_expression $value, ast_writable_element $item): bool
	{
		if (!self::primitive($value->type_def())) return false;
		return $value instanceof prepared_mutation
			? self::element_write($value->mutation(), $item) : $value->preserves_inline_storage();
	}

	/** Called only for a provider with validated element access. Keep admission and key delivery intact. */
	public static function eligible(ast_foreach_statement $loop): bool
	{
		if (!$loop->item_call || $loop->sparse_next || $loop->mode !== iteration_delivery::owned || $loop->keys_only || $loop->destination !== $loop->value
			|| $loop->conversion !== value_conversion::identity || !$loop->value->type_def() instanceof scoped_byte_read_type
			|| !$loop->value->type_def()->private_copy_allocation_only()
			|| !$loop->source_value instanceof ast_name_expression) return false;
		$source = $loop->source_value->local_binding();
		if (!$source || ($source::class !== ast_local_declaration::class && !$source instanceof ast_parameter_declaration)) return false;
		return self::stable($loop->body, $loop->value);
	}

	/** A read borrow admits only independent local updates. A writable field loop can also update its own slot. */
	private static function stable(ast_block $block, ast_produced_binding $item): bool
	{
		foreach ($block->statements as $s) {
			if ($s instanceof ast_break_statement || $s instanceof ast_continue_statement) continue;
			if ($s instanceof ast_if_statement) {
				foreach ($s->arms as $arm) {
					if ($arm->condition && !($item instanceof ast_writable_element
						? self::stable_value($arm->condition, $item) : self::scalar($arm->condition, $item))) return false;
					if (!self::stable($arm->body, $item)) return false;
				}
			} elseif ($s instanceof ast_block_statement) {
				if (!self::stable($s->body, $item)) return false;
			} elseif ($item instanceof ast_writable_element) {
				if (!self::field_statement($s, $item)) return false;
			} elseif ($s instanceof ast_return_statement) {
				if ($s->value && !self::scalar($s->value, $item)) return false;
			} elseif ($s::class === ast_local_declaration::class) {
				if (!self::plain($s->type_def()) || !self::scalar($s->initializer, $item)) return false;
			} elseif ($s::class === ast_assignment_statement::class || $s::class === ast_update_statement::class) {
				$target = $s->local_def();
				if ($target::class !== ast_local_declaration::class) return false;
				if ($s instanceof ast_assignment_statement && $s->string_append) {
					if (!self::text($s->value, $item)) return false;
					continue;
				}
				if (!self::plain($target->type_def()) || ($s instanceof ast_assignment_statement && !self::scalar($s->value, $item))) return false;
			} else return false;
		}
		return true;
	}

	/** No shared owner may be released, escaped or called back into while an interior address is live. */
	private static function field_statement(ast_statement $s, ast_writable_element $item): bool
	{
		if ($s instanceof ast_return_statement) {
			return !$s->value || (value_conversion::preserves_inline_storage($s->conversion())
				&& self::stable_value($s->value, $item));
		}
		if ($s instanceof ast_throw_statement) {
			$exception = $s->operation->operand;
			// A shared descendant can run an authored constructor. Only the direct exception factory is inert.
			return ($s->operation->conversion === value_conversion::identity) && ($exception instanceof ast_new_expression)
				&& (Resolved_Value::shared_payload($exception->type_def()) === null)
				&& (count($exception->arguments) === 1) && self::stable_value($exception->arguments[0], $item);
		}
		if ($s instanceof ast_echo_statement) {
			foreach ($s->values as $i => $value) {
				if ($s->text_formats[$i]->formatter || !self::stable_value($value, $item)) return false;
			}
			return true;
		}
		if ($s::class === ast_local_declaration::class) {
			return self::primitive($s->type_def()) && value_conversion::preserves_inline_storage($s->initialization())
				&& self::stable_value($s->initializer, $item);
		}
		return self::element_write($s, $item);
	}

	/** A text operand cannot invoke user code or expose ownership. */
	private static function text(ast_expression $e, ast_produced_binding $item): bool
	{
		return ($e instanceof ast_name_expression && $e->refers_to($item))
			|| $e instanceof ast_string_expression;
	}

	private static function plain(type_definition $type): bool
	{
		return in_array($type->scalar_kind(), [value_kind::integer, value_kind::floating, value_kind::boolean], true);
	}

	/** Check the entire expression, including index effects and both sides of short-circuit operations. */
	private static function scalar(ast_expression $e, ast_produced_binding $item): bool
	{
		if (!self::plain($e->type_def())) return false;
		if ($e->is_effect_free_literal()) return true;
		if ($e::class === ast_name_expression::class) return $e->local_binding() !== null;
		if ($e instanceof ast_cast_expression || $e instanceof ast_not_expression || $e instanceof ast_unary_expression)
			return self::scalar($e->operand, $item);
		if ($e::class === ast_binary_expression::class) {
			if ($e->byte_comparison !== null) return self::text($e->left, $item) && self::text($e->right, $item);
			return self::scalar($e->left, $item) && self::scalar($e->right, $item);
		}
		if ($e::class === ast_index_expression::class)
			return $e->receiver instanceof ast_name_expression && $e->receiver->refers_to($item)
				&& $item->type_def() instanceof scoped_byte_read_type && self::scalar($e->index, $item);
		return $e instanceof ast_call_expression && !$e->receiver && count($e->arguments) === 1
			&& $e->arguments[0] instanceof ast_name_expression && $e->arguments[0]->refers_to($item)
			&& ($type = $item->type_def()) instanceof scoped_byte_read_type
			&& ($binding = $e->runtime_binding()) !== null && $type->is_byte_length($binding);
	}
}
