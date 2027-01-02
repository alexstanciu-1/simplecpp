<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Bind a joined batch without inspecting worker bodies.
 * Stage 3. Resolve joined worker arguments from settled ordinary and substituted signatures.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M14')]
final class Mt_Provisioning
{
	/**
	 * Resolve worker targets and range operands against settled contracts.
	 * Stage 3. Resolve joined worker arguments from settled ordinary and substituted signatures.
	 */
	#[Action('batch_arguments')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	public static function batch(ast_call_expression $batch, scope $symbols, Dependency_Watches $dependencies, ast_function_body $caller, \Closure $prepare, \Closure $with_index): void
	{
		if ($batch->arguments === []) self::reject($batch, 'Expected at least one segment worker');
		if ($batch instanceof ast_parallel_expression && $batch->receiver !== null) {
			$prepare($batch->receiver);
			if (!$batch->receiver->type_def()->signed_word_scalar()) self::reject($batch->receiver, 'Group workers requires int');
		}
		$integer = type_registry::integer();
		$caller_segment = $batch->root()->type_availability->caller_vector_segment;
		$fixed_caller_batch = $caller_segment && $batch instanceof ast_parallel_expression
			&& $batch->receiver instanceof ast_integer_expression && $batch->receiver->integer() === 1;
		$repeated = array_any($batch->arguments, static fn(ast_expression $entry): bool => $entry instanceof ast_inline_job && $entry->iteration !== null);
		$published_pool = $caller_segment && $batch->root()->type_availability->runtime_worker_batch;
		$threaded_batch = $published_pool
			&& ($repeated || (!$fixed_caller_batch && ($batch->receiver !== null || count($batch->arguments) > 1)));
		if ($caller_segment && !$published_pool && !$fixed_caller_batch && ($batch->receiver !== null || count($batch->arguments) !== 1)) {
			self::reject($batch, 'This runtime requires one job with one read-only vector segment');
		}
		foreach ($batch->arguments as $launch) {
			if ($launch instanceof ast_inline_job) {
				if ($fixed_caller_batch && !$threaded_batch && $launch->iteration !== null) {
					self::reject($launch, 'Caller-executed batches require fixed jobs');
				}
				if ($caller_segment && !$published_pool && !$fixed_caller_batch && ($launch->iteration !== null
					|| count(array_keys($launch->binding_kinds, 'read', true)) !== 1 || array_diff($launch->binding_kinds, ['read', 'value']))) {
					self::reject($launch, 'This runtime requires one job with one read-only vector segment');
				}
				$inputs = [];
				if (!in_array('write', $launch->binding_kinds, true) && !in_array('read', $launch->binding_kinds, true))
					self::reject($launch, 'Inline job requires at least one segment binding');
				$bind = function () use ($launch, $prepare, $caller_segment, $published_pool, &$inputs): void {
					foreach ($launch->arguments as $slot => $input) {
						if ($launch->binding_kinds[$slot] === 'each') continue;
						if ($launch->binding_kinds[$slot] === 'value') {
							$prepare($input);
							if ($launch->suspending_operands) self::reject($input, 'Await a scalar before binding it to an inline job');
							$type = $input->type_def();
							if ($caller_segment && !$published_pool && !$type->signed_word_scalar()) {
								self::reject($input, 'Caller job value binding requires int');
							}
							if (!thread_access::transferable($type))
								self::reject($input, 'Inline job value binding requires a numeric or boolean scalar');
							$inputs[] = $type;
						} else $inputs[] = self::grant($input, $prepare, read_only: $launch->binding_kinds[$slot] === 'read', caller_segment: $caller_segment);
					}
				};
				if ($launch->iteration !== null) {
					$settings = $launch->arguments[0];
					$bound = $settings instanceof ast_job_repetition ? $settings->arguments[0] : $settings;
					$prepare($bound);
					if (!$bound->type_def()->signed_word_scalar()) self::reject($bound, 'each bound requires int');
					if ($settings instanceof ast_job_repetition) {
						$workers = $settings->arguments[1];
						$prepare($workers);
						if (!$workers->type_def()->signed_word_scalar()) self::reject($workers, 'Job workers requires int');
						$settings->settle_mt('each', $integer);
					}
					$inputs[] = $integer;
					$launch->iteration->settle_type($integer);
					$with_index($launch->iteration, $bind);
				} else $bind();
				$prepare($launch->receiver, new callback_type_definition($integer, $inputs));
				$launch->settle_mt('inline_job', $integer);
				continue;
			}
			if ($launch::class !== ast_call_expression::class || $launch->qualifier === call_qualifier::local || $launch->member_separator !== null || $launch->receiver !== null)
				self::reject($launch, 'Expected a direct segment worker');
			$symbol = $symbols->entry($launch->symbol_key());
			$worker = $symbol->declaration();
			if (!($worker instanceof ast_function_declaration) || $worker->is_async || $worker->returns_reference
				|| !$worker->return_type_def()->signed_word_scalar() || $launch->arguments === [] || count($worker->parameters) !== count($launch->arguments))
				self::reject($launch, 'Segment worker requires one or more matching segment arguments and an int result');
			if ($caller_segment) {
				$segments = array_map(static fn($param) => $param->type_def(), $worker->parameters);
				if ((!$published_pool && count($segments) !== 1) || !array_all($segments,
					static fn(type_definition $type): bool => $type instanceof segment_type && $type->is_caller_grant($published_pool))) {
					self::reject($launch, $published_pool ? 'Named caller job requires supported vector or hash segments'
						: 'Named caller job requires one vector segment of int');
				}
				if (!$published_pool && !$fixed_caller_batch && !$segments[0]->read_only) {
					self::reject($launch, 'Writable vector segments require explicit workers: 1');
				}
			}
			$conversions = [];
			foreach ($launch->arguments as $i => $range) {
				self::grant($range, $prepare, $worker->parameters[$i]->type_def(), caller_segment: $caller_segment);
				$conversions[] = value_conversion::identity;
			}
			$dependencies->watch_call($symbol, $caller);
			$launch->settle_function($symbol, $conversions);
		}
		if ($batch->suspending_operands) self::reject($batch, 'Await batch inputs before the parallel block');
		if ($caller_segment) {
			$result = Type_Resolution::standard_collection('vector', $integer, null, $batch, $symbols, $caller, $dependencies);
			$batch->settle_caller_vector_segment($result ?? throw new \LogicException('Missing canonical vector publication'), $threaded_batch);
		} else {
			$result = type_registry::mt_join_result();
			if ($batch->root()->type_availability->segment_storage) {
				$result = Type_Resolution::standard_collection('vector', $result->element_type, null, $batch, $symbols, $caller, $dependencies);
			}
			$batch->settle_mt('mt_join', $result);
		}
		$dependencies->worker_batch($caller, $batch);
	}

	/** Infer inline parameters from the admitted element or match a declared worker parameter. */
	private static function grant(ast_expression $range, \Closure $prepare, ?type_definition $expected = null, bool $read_only = false, bool $caller_segment = false): segment_type
	{
		if ($range::class !== ast_call_expression::class || $range->name !== 'segment'
			|| $range->qualifier === call_qualifier::local || $range->member_separator !== null || $range->receiver !== null || !in_array(count($range->arguments), [2, 3], true))
			self::reject($range, 'Expected segment(collection, offset, length) or segment(collection, range)');
		$owner = $range->arguments[0];
		$read_only = $expected instanceof segment_type ? $expected->read_only : $read_only;
		$prepare($owner, writable_segment: !$read_only);
		$container = $owner->type_def();
		if ($caller_segment) {
			$record_grants = $range->root()->type_availability->runtime_worker_batch;
			$arguments = $container instanceof record_type_definition ? $container->standard_arguments() : null;
			$element = $arguments?->collection_element();
			$key = $arguments?->collection_key();
			$type = $element ? new segment_type($element, $read_only, $key) : null;
			$projection = $element !== null ? Preparation::structural_collection($container, $owner) : null;
			if ($type === null || !$type->is_caller_grant($record_grants)
				|| ($record_grants && $projection?->element !== $element)
				|| ($key !== null && ($projection?->keys === null || $projection->text_key !== ($key->scalar_kind() === value_kind::string)))
				|| $owner::class !== ast_name_expression::class || $owner->local_binding() === null
				|| ast_writable_element::origin($owner->local_binding()) !== null) {
				self::reject($owner, $record_grants ? 'Caller job requires a local vector or hash with a verified segment layout'
					: 'Caller job requires a segment of a local vector<int>');
			}
			if ($expected instanceof segment_type && ($expected->element !== $element || $expected->key !== $key)) {
				self::reject($owner, $type->key === null ? 'Segment requires a matching local vector' : 'Segment requires a matching local hash');
			}
			$has_coordinates = count($range->arguments) === 2;
			if ($has_coordinates && !$record_grants) {
				self::reject($range, 'Caller job requires explicit segment offset and length');
			}
			if (!$read_only) Readonly_Access::write($owner);
			if ($has_coordinates) self::coordinates($range, $prepare);
			else self::bounds($range, $prepare);
			$type = $expected ?? $type;
			$range->settle_mt('segment', $type, projection: $key === null ? null : $projection);
			return $type;
		}
		$installed = $container instanceof record_type_definition && $range->root()->type_availability->segment_storage;
		if ($installed) {
			// The published type grants each mode independently. Keep the actual owner for storage.
			$container = Type_Resolution::published_collection($container);
		}
		if ($owner::class !== ast_name_expression::class || $owner->local_binding() === null || ($read_only
			? !($container instanceof read_segment_source)
			: !($container instanceof write_segment_source)))
			self::reject($owner, 'Segment requires a matching local vector or hash');
		if (ast_writable_element::origin($owner->local_binding()) !== null) self::reject($range, 'Writable foreach element cannot supply segment storage');
		$key = $container->segment_key_type();
		$element = $container->iteration_value_type();
		if ($key !== null && !segment_type::supports_key($key))
			self::reject($range, 'Hash segment keys must be int or string');
		if ($expected === null) {
			if (!thread_access::segment_element($element)) self::reject($range, 'Segment requires isolated inline elements');
			$expected = new segment_type($element, $read_only, $key);
		} elseif (!($expected instanceof segment_type) || $expected->element !== $element || $expected->key !== $key)
			self::reject($range, 'Segment requires a matching local vector or hash');
		if (!$expected->read_only) Readonly_Access::write($owner);
		if (count($range->arguments) === 2) self::coordinates($range, $prepare);
		else self::bounds($range, $prepare);
		$borrow = $read_only ? $container->read_segment_borrow() : $container->write_segment_borrow();
		if ($installed && $key === null) $borrow = '::scpp::mt::job::borrow_storage';
		$range->settle_mt('segment', $expected, $borrow);
		return $expected;
	}

	private static function coordinates(ast_call_expression $range, \Closure $prepare): void
	{
		$coordinates = $range->arguments[1];
		$prepare($coordinates);
		if (!$coordinates->type_def() instanceof type_segment_range) self::reject($coordinates, 'Expected a segment_range value');
		if ($range->suspending_operands) self::reject($coordinates, 'Await the range before binding it to a segment');
	}

	/** Prepare integer local or literal bounds before admitting a segment range. */
	private static function bounds(ast_call_expression $range, \Closure $prepare): void
	{
		foreach (array_slice($range->arguments, 1) as $bound) {
			$prepare($bound);
			if (!$bound->type_def()->signed_word_scalar() || !($bound instanceof ast_integer_expression
				|| ($bound::class === ast_name_expression::class && $bound->local_binding() !== null))) {
				self::reject($bound, 'Segment bounds require int locals or literals');
			}
		}
	}

	private static function reject(ast_node $site, string $message): never
	{
		throw new diagnostic($site->source(), $site->byte_start(), $message);
	}
}
