<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select the prepared traversal and enclose its source and loop-wide temporaries in one lifetime.
 * Stage 3: preserve traversal order and per-visit lifetime across storage providers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
trait Lowered_Foreach
{
	/** Borrow a named source directly when neither source selection nor iteration needs a loop-wide guard. */
	private function foreach_statement(ast_foreach_statement $s): void
	{
		$source = $s->source_value;
		if ($this->function->signature->shared?->collection && !$source->ordinary_storage()) {
			$this->element_loop($s);
			return;
		}
		$type = $source->member_type();
		$this->begin_flow();
		$borrowed = $source->member_borrow === null && $source instanceof ast_name_expression && (vector_storage_kind::of($type) === vector_storage_kind::integers
			|| ($type instanceof segment_type && $type->key !== null)
			|| ($type instanceof generator_type_definition && $type->iteration_key_type()?->scalar_kind() !== value_kind::string
				&& $type->iteration_value_type()->signed_word_scalar()));
		if ($borrowed) $this->traverse($s, $type);
		else $this->scoped(fn() => $this->traverse($s, $type));
	}

	/**
	 * The chosen traversal owns its cursor, element bindings and per-iteration cleanup.
	 * Stage 3: bind the same visit and cleanup policy to either cursor representation.
	 */
	#[Migrated('M12')]
	#[Action('collection_traversal')]
	#[Consumes(Contract::SEMANTIC_COLLECTION)]
	#[Produces(Contract::PHYSICAL_COLLECTION)]
	private function traverse(ast_foreach_statement $s, type_definition $type): void
	{
		$source = $s->source_value;
		$storage = vector_storage_kind::of($type);
		$layout = native_index_layout::of($type);
		if ($source->member_borrow !== null && self::nullable_native_vector($source->type_def())) {
			$select = $this->nullable_index_selector($source);
			$table = $select();
			if ($storage === vector_storage_kind::integers) $this->scalar_vector_loop($s, $table, $select);
			else $this->string_vector_loop($s, $table, $select);
		} elseif (($source->member_borrow !== null && self::nullable_hash($source->type_def()))
			|| ($layout === native_index_layout::table && self::native_collection($type)
				&& (native_index_layout::of($type->collection_element()) === native_index_layout::dense || self::flagged_capture($type->collection_element()))
				&& !$s->keys_only && $s->mode !== iteration_delivery::borrowed_write)) {
			$this->native_hash_loop($s);
		} elseif ($source->member_borrow !== null && ($kind = self::owner_optional($source->type_def())) !== null) {
			$slot = $this->optional_operand($source, $kind, value_conversion::identity);
			$select = fn() => $this->optional_collection_payload($slot);
			if ($layout === native_index_layout::dense) $this->sequence_loop($s, $select);
			else $this->hash_loop($s, $select);
		} elseif ($type instanceof generator_type_definition) $this->cursor_loop($s);
		elseif (($next = $type->iteration()?->iteration_method()) !== null) $this->iterator_method_loop($s, $next);
		elseif ($type instanceof segment_type && $type->key !== null) $this->hash_segment_loop($s, $type);
		elseif (self::box_kind($type) !== null) $this->box_loop($s);
		elseif ($type instanceof fixed_array_type || $type instanceof constant_table_type) $this->fixed_loop($s);
		elseif ($storage === vector_storage_kind::integers) {
			$table = $source instanceof ast_name_expression ? $this->pack($source) : $this->scalar_collection_operand($source);
			$this->scalar_vector_loop($s, $table);
		} elseif ($storage === vector_storage_kind::strings) $this->string_vector_loop($s);
		elseif ($layout === native_index_layout::dense && ($storage === vector_storage_kind::floating || self::published_optional_collection($type))
			&& $s->mode !== iteration_delivery::borrowed_write) $this->native_vector_loop($s, $type, $storage);
		elseif ($layout === native_index_layout::dense) $this->sequence_loop($s);
		elseif ($type instanceof weak_identity_provider) $this->weak_identity_loop($s, $type);
		elseif ($layout === native_index_layout::table) $this->hash_loop($s);
		else Scalar_Lowering::unsupported($s);
	}

	/** Use the native cursor to copy each element before running the loop body. */
	private function native_vector_loop(ast_foreach_statement $s, vector_type_definition $type, ?vector_storage_kind $storage): void
	{
		if ($s->keys_only || $s->mode === iteration_delivery::borrowed_write || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$source = $s->source_value;
		if ($source instanceof ast_name_expression || $source instanceof ast_field_expression
			|| ($source instanceof ast_call_expression && $source->reference_origin() !== null)) {
			$table = $this->collection_place($source);
		} else {
			$table = $this->opaque_slot($type);
			$this->write_native_value($table, $type, $source, value_conversion::identity);
		}
		$header = $type->cpp_headers()[0];
		$receiver = new lowered_runtime_argument($table->type, $table);
		$limit = $this->function->place();
		$this->function->instructions[] = new lowered_runtime_call('iteration_limit', $header, [$receiver], $limit, native_access::method);
		$extent = $this->function->load($limit);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$destination = $s->destination;
		$out = $destination === $s->value
			? ($this->locals[spl_object_id($destination)] = $storage === vector_storage_kind::floating
				? $this->function->place('f64') : $this->native_value_slot('nullable_string'))
			: ($this->aliases[$destination->short_name] ?? $this->locals[spl_object_id($destination)] ?? Scalar_Lowering::unsupported($s));
		$arguments = [$receiver, new lowered_runtime_argument('int_ref', $position), new lowered_runtime_argument('exact_int', $extent)];
		if ($s->key !== null) {
			$key = $this->locals[spl_object_id($s->key)] = $this->function->place();
			$arguments[] = new lowered_runtime_argument('int_ref', $key);
		}
		$arguments[] = new lowered_runtime_argument($out->type === 'f64' ? 'float_ref' : 'native_transfer', $out);

		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$ready = $this->function->place();
		$this->function->instructions[] = new lowered_runtime_call('iteration_next', $header, $arguments, $ready, native_access::method);
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Snapshot weak identities once. Each visited owner lives only for the current loop body. */
	private function weak_identity_loop(ast_foreach_statement $s, weak_identity_provider $type): void
	{
		if ($s->keys_only || $s->mode === iteration_delivery::borrowed_write || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		if ($this->declarations->weak_identity !== []) {
			$this->authored_weak_identity_loop($s, $type);
			return;
		}
		$table = $this->collection_place($s->source_value);
		$cursor = $this->function->place('hash_identity_cursor');
		$this->function->define(scalar_opcode::hash_begin_live, [$table, $cursor]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::hash_identity_cursor, $cursor);
		++$this->next_guard;
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$this->scoped(function () use ($s, $type, $table, $cursor, $end) {
			$value = $this->function->place($type->value_binding() === weak_value_binding::word ? 'i64' : 'shared');
			$args = [$table, $cursor, $value];
			if ($s->key !== null) $args[] = $this->locals[spl_object_id($s->key)] = $this->function->place('shared');
			foreach (array_slice($args, 2) as $slot) if ($slot->type === 'shared') {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $slot);
				++$this->next_guard;
			}
			$ready = $this->function->define(scalar_opcode::hash_next_live, $args);
			$body = $this->label('item');
			$miss = $this->label('miss');
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $miss);
			$this->function->instructions[] = $miss;
			$this->jump($end);
			$this->function->instructions[] = $body;
			$value = $this->weak_iteration_value($type, $value);
			$this->locals[spl_object_id($s->value)] = $value;
			$this->publish_iteration_value($s, $value);
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

}
