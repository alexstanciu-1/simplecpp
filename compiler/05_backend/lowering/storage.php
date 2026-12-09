<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Reset an existing local or alias through its lowered storage operations. */
trait Lowered_Storage
{
	/** Capture the destructuring receiver once before the ordered destination writes. */
	private function destructure_source(ast_destructure_source $statement): scalar_place
	{
		$type = $statement->type_def();
		$value = $statement->initializer;
		if ($statement->borrow) return $this->reference($value);
		if ($type instanceof fixed_array_type) {
			$slot = $this->function->place('bytes_' . $type->bytes);
			$this->fixed_initialize($slot, $type, $value);
		} elseif ($type === type_vector_int64::instance()) {
			$slot = $this->function->place('vector');
			$this->initialize_vector($slot, $value);
		} elseif ($type === type_vector_string::instance()) {
			$slot = $this->string_vector_operand($value, true);
		} elseif (self::native_collection($type)) {
			$slot = $this->opaque_slot($type);
			$this->write_native_value($slot, $type, $value, $statement->initialization());
		} elseif (($hash = self::word_hash_storage($type)) !== null) {
			$slot = $this->function->place($hash->value);
			$this->initialize_hash($slot, $hash, $value);
		} elseif (($box = self::box_kind($type)) !== null) {
			$slot = $this->boxed_input($box, $value, $statement->initialization());
		} else Scalar_Lowering::unsupported($statement);
		return $slot;
	}

	/** Replace the value in its original place with the prepared reset state. */
	private function reset_local(ast_reset_statement $statement): void
	{
		$binding = $statement->local_def();
		$type = $binding->type_def();
		$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($statement);
		if (!$place instanceof scalar_place) Scalar_Lowering::unsupported($statement);
		if ($statement instanceof ast_unset_statement) {
			if (Lowered_Declarations::handle($type)) {
				$this->function->instructions[] = new lowered_owner_write($place, owner_opcode::empty, null, null, false);
			} elseif (self::carrier_name($type) !== null) {
				$this->function->store($this->function->field($place, 'present'), 0);
				$this->function->store($this->function->field($place, 'payload'), 0);
			} elseif ($type instanceof type_nullable_string) {
				$this->function->instructions[] = new lowered_nullable_string_write($place, null);
			} elseif ($type instanceof type_nullable_vector_string) {
				$empty = $this->native_value_slot($place->type);
				$this->function->define(scalar_opcode::collection_assign, [$place, $empty]);
			} else Scalar_Lowering::unsupported($statement);
			return;
		}
		$this->scoped(function () use ($statement, $type, $place) {
			if (lowered_hash_storage::tryFrom($place->type) !== null || lowered_weak_hash::tryFrom($place->type) !== null) {
				$empty = $this->function->place($place->type);
				$this->function->define(scalar_opcode::hash_init, [$empty]);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($place->type), $empty);
				++$this->next_guard;
				$this->function->define(scalar_opcode::hash_take, [$place, $empty]);
				return;
			}
			switch ($place->type) {
				case 'i64':
				case 'u64':
				case 'f64':
					$this->function->store($place, 0);
					break;
				case 'string':
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $this->string_literal_slot(''));
					break;
				case 'mixed':
				case 'dynamic':
					$empty = $this->function->place($place->type);
					$this->function->define(scalar_opcode::box_null, [$empty]);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($place->type), $empty);
					++$this->next_guard;
					$this->function->define(scalar_opcode::box_assign, [$place, $empty]);
					break;
				case 'vector':
				case 'vector_string':
					$empty = $this->function->place($place->type);
					$this->function->define(scalar_opcode::vector_init, [$empty]);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($place->type), $empty);
					++$this->next_guard;
					$this->function->define(scalar_opcode::collection_assign, [$place, $empty]);
					break;
				case 'sequence':
					$empty = $this->function->place('sequence');
					$this->sequence_op(sequence_action::initialize, $type, $empty);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $empty);
					++$this->next_guard;
					$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($type), $place, $empty);
					break;
				case 'hash_int64':
				case 'hash_string':
				case 'hash_byte':
				case 'hash_record_string':
				case 'hash_record':
					$empty = $this->function->place($place->type);
					$this->function->define(scalar_opcode::hash_init, [$empty]);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($place->type), $empty);
					++$this->next_guard;
					$this->function->define(scalar_opcode::collection_assign, [$place, $empty]);
					break;
				default:
					if (in_array($place->type, lowered_layout::NARROW_WORDS, true)) $this->function->store($place, 0);
					elseif ($type instanceof owned_callable_type) $this->function->instructions[] = new lowered_owner_write($place, owner_opcode::empty, null, null, false);
					else Scalar_Lowering::unsupported($statement);
			}
		});
	}
}
