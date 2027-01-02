<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolves regex callback overloads and capture requirements.
 * Stage 3. Use ordinary callback admission for substituted regex overloads and preserve capture lifetimes.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::BORROWING)]
#[MigrationPending('M15')]
trait Preparation_Regex
{
	/**
	 * Supply mixed context to an unannotated lambda and resolve a declared capture row once.
	 * Stage 3. Use ordinary callback admission for substituted regex overloads and preserve capture lifetimes.
	 */
	#[Migrated('M15')]
	#[Action('regex_callback')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function regex_callable(regex_callback_overloads $group, ast_expression $value): regex_callback_function|Collection_IO
	{
		if ($value instanceof ast_lambda_expression) {
			$annotation = $value->parameters[0]->type_reference ?? null;
			$row = $annotation === null ? type_mixed::instance()
				: Type_Resolution::signature($annotation, $this->symbols, $this->owner->parent, $this->dependencies, watcher: $this->owner);
			$binding = $this->callback_binding($group, $value, $row);
			$this->value($value, destination: $binding->callback);
			return $binding;
		}
		if ($value instanceof ast_callable_reference) $this->callback_reference($value, null);
		else $this->value($value);
		$type = $value->type_def();
		$signature = $type instanceof callable_signature_source ? $type->invocation_signature() : null;
		return $this->callback_binding($group, $value, $signature instanceof callback_type_definition ? ($signature->inputs[0] ?? null) : null);
	}

	/** Mark the exact typed regex row with the qualified by-value capture fields. */
	private static function prepare_regex_captures(ast_lambda_expression $lambda, bool $requires_shared_capture = false): void
	{
		$type = $lambda->type_def();
		if ($type->has_borrow || Library_Regex_Callback::signature_identity($type->signature) === null) return;
		$has_shared_capture = false;
		foreach ($lambda->captures as $capture) {
			if ($capture->by_reference) return;
			$field = $capture->type_def();
			if ($field->signed_word_scalar() || in_array($field->scalar_kind(), [value_kind::boolean, value_kind::string], true)) continue;
			$mode = Resolved_Value::storage_mode($field);
			$shared = $mode === value_storage_mode::shared;
			$payload = Resolved_Value::record_owner($field)?->payload;
			if ((!$shared && $mode !== value_storage_mode::weak) || $payload === null || $payload->exception_descendant()) return;
			$kind = $payload->declaration->kind;
			if (!in_array($kind, [record_kind::class_type, record_kind::interface_type], true)
				&& !($shared && $kind === record_kind::structure)) return;
			$has_shared_capture = $has_shared_capture || $shared;
		}
		if ($requires_shared_capture && !$has_shared_capture) return;
		$lambda->settle_regex_capture_snapshot();
	}
}
