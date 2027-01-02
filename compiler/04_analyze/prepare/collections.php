<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Admits indexed reads and binds collection operations.
 * Stage 3. Share key conversion and result use for concrete and promised index operations.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M12')]
trait Preparation_Collections
{
	/**
	 * Prepare the key after its receiver has been selected and any required borrow has begun.
	 * Stage 3. Share key conversion and result use for concrete and promised index operations.
	 */
	#[Action('collection_access')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_COLLECTION)]
	private function prepare_index_read(ast_index_expression $syntax, ?string $initializing, expression_use $use): void
	{
		$type = $syntax->receiver instanceof ast_nullsafe_member ? $syntax->receiver->type_def()
			: $syntax->receiver->prepare_collection_borrow();
		if ($syntax instanceof ast_computed_member_read) {
			if (!($type instanceof named_key_access_type)) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Computed member read requires a dynamic receiver');
		}
		if ($type instanceof record_type_definition && $type->application?->weak_cache) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Use lock(key) to read a weak_hash');
		}
		$roles = Collection_Roles::mask($type);
		if (($syntax::class === ast_index_expression::class || $syntax instanceof ast_destructure_read)
			&& ($roles & (Generic_Capabilities::POSITIONAL | Generic_Capabilities::MAP))) {
			$probe = $syntax->parent;
			$isset = $probe instanceof ast_isset_expression && !$probe->success_query;
			$coalesce = !$use->selects_slot() && $probe instanceof ast_binary_expression && $probe->operator === binary_operator::coalesce && $probe->left === $syntax;
			$projection = $type->collection_projection($syntax->root()->type_availability);
			$element = $type->standard_arguments()?->collection_element();
			if (Collection_Roles::standard($type, Generic_Capabilities::MAP) && $syntax->source()->flavor === flavor::php
				&& ($coalesce || ($isset && Resolved_Value::allows_absence($element)))) {
				$direct = $coalesce && (($projection['direct_coalesce'] ?? false) || $element instanceof stored_callable_source)
					&& !Resolved_Value::allows_absence($element);
				$lookup = $this->map_lookup($syntax, $syntax->receiver, $syntax->index, $initializing, $direct);
				$view = new ast_collection_call($syntax->start, $syntax->end, 'map_lookup', null, [$syntax->receiver, $syntax->index]);
				$view->attach($syntax);
				$view->settle_runtime($lookup);
				$syntax->select_collection_call($view);
				$syntax->settle_element($lookup->return_type_def());
			} elseif ($isset && ($presence = $projection['presence'] ?? null)
				&& !Resolved_Value::allows_absence($element)) {
				$this->collection_call($syntax, $syntax->receiver, $presence, [$syntax->index], $initializing);
				$syntax->settle_element($element);
			} elseif (($roles & Generic_Capabilities::MAP) && $isset) {
				$this->collection_call($syntax, $syntax->receiver, 'has', [$syntax->index], $initializing);
				$syntax->settle_element($type->declaration->generic_arguments[Collection_Roles::of($type)['Map'][0]]);
			} else $syntax->settle_element($this->collection_call($syntax, $syntax->receiver, 'at', [$syntax->index], $initializing)->type_def());
			if ($syntax instanceof ast_destructure_read) $this->destructure_read($syntax, $type);
			return;
		}
		if (!($type instanceof index_read_type)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Indexed read requires a vector, hash, boxed container or readable string');
		}
		if ($syntax->source()->flavor === flavor::python && !($type instanceof python_index_read_type)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Provider does not support Python indexed reads');
		}
		$this->value($syntax->index, $initializing);
		if ($syntax instanceof ast_computed_member_read && $syntax->index->type_def()->scalar_kind() !== value_kind::string) {
			throw new diagnostic($syntax->source(), $syntax->index->byte_start(), 'Computed member name requires a string');
		}
		$type->prepare_index($syntax);
		if ($syntax instanceof ast_destructure_read) $this->destructure_read($syntax, $type);
		if (!$syntax->index->is_effect_free_literal()) $this->retain_member_place($syntax->receiver);
	}

	/** Reuse the prepared receiver and bind the original operands in written order.
	 * @param list<ast_expression> $arguments */
	private function collection_call(ast_node $site, ast_expression $receiver, string $method, array $arguments, ?string $initializing = null): ast_call_expression
	{
		$call = new ast_collection_call($site->start, $site->end, $method, token_kind::member, $arguments, $receiver);
		$call->attach($site);
		$this->call($call, $initializing);
		if (!$site instanceof ast_foreach_statement) $site->select_collection_call($call);
		return $call;
	}
}
