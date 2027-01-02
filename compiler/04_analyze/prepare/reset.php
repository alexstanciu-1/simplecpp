<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Clears declaration and occurrence facts before sequential reanalysis.
 * Stage 3. Clear ordinary and generic declaration facts without following foreign targets.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
trait Preparation_Reset
{
	/**
	 * Reset source-owned facts before a new sequential run; no foreign bodies are traversed.
	 * Stage 3. Clear ordinary and generic declaration facts without following foreign targets.
	 */
	#[Migrated('M01')]
	#[Action('reset_function')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function reset(ast_function_declaration $function): void
	{
		$function->reset_preparation();
		if ($function->optional_body() !== null) self::reset_body($function->body());
	}

	/**
	 * Reset every supported body fact before a new traversal, including expression occurrences.
	 * Stage 3. Invalidate every owned occurrence before either body path republishes facts.
	 */
	#[Migrated('M01')]
	#[Action('reset_body')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function reset_body(ast_function_body $body): void
	{
		$body->root()->begin_preparation();
		$body->reset_preparation();
		self::reset_block($body);
	}

	/** Reset nested source syntax once; the function remains the only dependency/completion owner. */
	private static function reset_block(ast_statement_block $body): void
	{
		self::reset_statements($body->statements);
	}

	/** Reset one ordered list of owned body or header statements. @param ast_statement[] $statements */
	private static function reset_statements(array $statements /** list<ast_statement> */): void
	{
		foreach ($statements as $statement)
		{
			if ($statement instanceof ast_loop_transfer) {
				$statement->target = null;
				continue;
			}
			if ($statement instanceof ast_yield_statement) {
				$statement->conversion = $statement->key_conversion = null;
				self::expression($statement->value);
				if ($statement->key !== null) self::expression($statement->key);
				continue;
			}
			if ($statement instanceof ast_foreach_statement) {
				$statement->traversal(null, null, null);
				$statement->destination = null;
				$statement->conversion = null;
				$statement->keys_only = false;
				$statement->key?->reset_preparation();
				$statement->value->reset_preparation();
				self::expression($statement->source_value);
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_loop_statement) {
				if ($statement instanceof ast_for_statement) {
					self::reset_statements($statement->initializers);
					foreach ($statement->conditions as $test) self::expression($test);
					self::reset_statements($statement->updates);
				} else self::expression($statement->condition);
				if ($statement instanceof ast_while_else_statement) self::reset_block($statement->otherwise);
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_try_statement) {
				$statement->protected_completion = $statement->completion = null;
				$statement->suspending_handlers = false;
				$statement->break_target = $statement->continue_target = null;
				self::reset_block($statement->body);
				foreach ($statement->handlers as $handler) {
					$handler->binding->reset_preparation();
					self::reset_block($handler->body);
				}
				if ($statement->finalizer !== null) self::reset_block($statement->finalizer);
				continue;
			}
			if ($statement instanceof ast_throw_statement) {
				self::expression($statement->operation);
				continue;
			}
			if ($statement instanceof ast_block_statement) {
				self::reset_block($statement->body);
				continue;
			}
			if ($statement instanceof ast_branch_statement) {
				if ($statement instanceof ast_switch_statement) self::expression($statement->subject);
				foreach ($statement->arms as $arm) {
					if ($arm instanceof ast_switch_arm) $arm->falls_through = false;
					if ($arm->condition !== null) {
						self::expression($arm->condition);
					}
					self::reset_block($arm->body);
				}
				continue;
			}
			if ($statement instanceof ast_field_assignment) {
				$statement->select_write_destination(field_write_selection::after_rhs);
				$statement->transfer = false;
				$statement->select_replacement(null);
				$statement->conversion = null;
				self::expression($statement->target);
				self::expression($statement->value);
				continue;
			}
			if (($statement instanceof ast_append_statement) || ($statement instanceof ast_index_assignment)) {
				$statement->reset_preparation();
				self::expression($statement->receiver);
				if ($statement instanceof ast_index_assignment) {
					self::expression($statement->index);
				}
				self::expression($statement->value);
				continue;
			}
			if (($statement instanceof ast_local_declaration)
				|| ($statement instanceof ast_return_statement) || ($statement instanceof ast_storage_write)) {
				$statement->reset_preparation();
			}
			if ($statement instanceof ast_property_compound || $statement instanceof ast_index_compound || $statement instanceof ast_field_unset || $statement instanceof ast_property_update || $statement instanceof ast_index_update) self::expression($statement->target);
			if ($statement instanceof ast_local_declaration) {
				self::expression($statement->initializer);
			}
			elseif ($statement instanceof ast_echo_statement) {
				$statement->reset_preparation();
				foreach ($statement->values as $value) {
					self::expression($value);
				}
			}
			elseif (($statement instanceof ast_return_statement)
				|| ($statement instanceof ast_assignment_statement) || ($statement instanceof ast_delay_statement) || ($statement instanceof ast_discard_statement) || ($statement instanceof ast_take_statement) || ($statement instanceof ast_call_statement) || ($statement instanceof ast_base_statement)) {
				if ($statement->value !== null) {
					self::expression($statement->value);
				}
			}
		}
	}

	/** Reset expression occurrences recursively; invocation targets remain foreign read-only contracts. */
	private static function expression(ast_expression $value): void
	{
		$value->reset_preparation();
		if ($value instanceof ast_probe_word) {
			foreach ($value->args as $argument) self::expression($argument);
			return;
		}
		if ($value instanceof ast_update_expression && $value->update->selected !== null) {
			self::expression($value->update->selected);
			return;
		}
		if ($value instanceof ast_update_expression && $value->update instanceof ast_index_update) {
			$write = $value->update->coalescing_write;
			self::expression($value->update->target);
			if ($write !== null) {
				$write->reset_preparation();
				self::expression($write->value);
			}
			return;
		}
		if ($value instanceof ast_property_write_expression) {
			$value->write->reset_preparation();
			self::expression($value->write->target);
			if ($value->write instanceof ast_property_compound) self::expression($value->write->value);
			return;
		}
		if ($value instanceof ast_take_expression) {
			$value->slots = [];
			foreach ($value->outputs as $output) $output->reset_preparation();
			self::expression($value->input);
			return;
		}
		if ($value instanceof ast_lambda_expression) {
			foreach ($value->parameters as $parameter) $parameter->reset_preparation();
			foreach ($value->captures as $capture) {
				$capture->reset_preparation();
				$capture->initializer->reset_preparation();
			}
			if ($value->body instanceof ast_block) self::reset_block($value->body);
			else self::expression($value->body);
			return;
		}
		if ($value instanceof ast_condition_assignment) {
			self::expression($value->target);
			self::expression($value->value);
			return;
		}
		if ($value instanceof ast_ternary_expression) {
			$value->true_conversion = $value->false_conversion = value_conversion::identity;
			self::expression($value->condition);
			if ($value->when_true !== null) self::expression($value->when_true);
			self::expression($value->when_false);
			return;
		}
		if ($value instanceof ast_match_expression) {
			self::expression($value->subject);
			foreach ($value->arms as $arm) {
				foreach ($arm->labels as $label) self::expression($label);
				self::expression($arm->result);
			}
			return;
		}
		if ($value instanceof ast_keyed_collection_expression) {
			$value->record_call = null;
			foreach ($value->entries as $entry) {
				$entry->conversion = null;
				self::expression($entry->key);
				self::expression($entry->value);
			}
			return;
		}
		if ($value instanceof ast_collection_expression) {
			$value->record_call = null;
			foreach ($value->elements as $element) self::expression($element);
			return;
		}
		if ($value instanceof ast_interpolated_string) {
			foreach ($value->parts as $part) {
				self::expression($part);
			}
			return;
		}
		if (($value instanceof ast_await_expression) || ($value instanceof ast_object_access_expression) || ($value instanceof ast_ownership_expression) || ($value instanceof ast_isset_expression) || ($value instanceof ast_not_expression) || ($value instanceof ast_cast_expression) || ($value instanceof ast_interpolation_expression)
			|| ($value instanceof ast_key_hash) || ($value instanceof ast_nullsafe_member) || ($value instanceof ast_unary_expression) || ($value instanceof ast_throw_expression)) {
			self::expression($value->operand);
		}
		if ($value instanceof ast_field_expression || $value instanceof ast_qualified_data) {
			self::expression($value->receiver);
		}
		if ($value instanceof ast_index_expression) {
			self::expression($value->receiver);
			self::expression($value->index);
		}
		if ($value instanceof ast_comparison_chain) {
			foreach ($value->links as $link) self::expression($link);
			return;
		}
		if ($value instanceof ast_binary_expression) {
			if (!($value instanceof ast_continued_comparison)) self::expression($value->left);
			self::expression($value->right);
		}
		if ($value instanceof ast_inline_job && $value->iteration !== null) self::expression($value->iteration);
		if ($value instanceof ast_call_expression || $value instanceof ast_construction_expression) {
			if ($value instanceof ast_call_expression && $value->receiver !== null) {
				self::expression($value->receiver);
			}
			foreach ($value->arguments as $argument) {
				self::expression($argument);
			}
		}
	}
}
