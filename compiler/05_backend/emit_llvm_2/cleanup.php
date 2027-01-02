<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit ordered cleanup for selected edges and unit retirement.
 * Stage 3 M08 share cleanup sequencing across ordinary and generic lifetimes.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M08')]
trait Llvm2_Cleanup
{
	/** METHODS */
	/**
	 * Execute exactly the cleanup range selected for this edge.
	 * Stage 3 M08 consume one selected cleanup edge for ordinary and generic exits.
	 */
	#[Migrated('M08')]
	#[Action('cleanup_edge')]
	#[Consumes(Contract::PHYSICAL_CONTROL)]
	#[Produces(Contract::LLVM_IR)]
	private function drops(bool $otherwise = false): string
	{
		return $this->cleanup_actions($this->edge?->actions($otherwise) ?? []);
	}

	/**
	 * Inactive members of a replaced alternative use the same resets as scope cleanup.
	 * @param iterable<lowered_cleanup_local> $actions
	 * Stage 3 M08 preserve retirement order for ordinary and generic locals.
	 */
	#[Migrated('M08')]
	#[Action('cleanup_actions')]
	#[Consumes(Contract::PHYSICAL_OWNERSHIP)]
	#[Produces(Contract::LLVM_IR)]
	private function cleanup_actions(iterable $actions): string
	{
		$text = '';
		foreach ($actions as $action) {
			$id = '%drop.' . $this->next++;
			if ($action->destructor instanceof lowered_destructor) {
				$text .= $this->inline_drop($action, $id);
				continue;
			}
			if ($action->present) throw new \RuntimeException('runtime_2 missing guarded cleanup');
			if ($action->receiver->sparse) {
				$this->sparse_storage();
				$ctx = $this->sparse_context($action->receiver->buffer);
				$text .= "  call void @sparse.drop({$ctx}ptr %$action->name)\n";
			} elseif ($action->destructor instanceof lowered_cursor_contract) {
				$text .= $this->close_cursor($action->destructor, $action->name);
			} elseif ($action->destructor instanceof lowered_descriptor_drop) {
				$text .= $this->release_element_scratch($action, $action->destructor->provider, $id);
				if ($this->function->scratch_frame?->staged($action->name)) {
					$stage = $this->scratch_storage();
					$text .= "  call void $stage.release(ptr %$action->name, i1 %$action->name.stack)\n";
				}
			} elseif (in_array($action->receiver->type, ['text_builder', 'string_parts_builder'], true)) {
				$ops = $this->builder_ops($action->receiver->type);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::nullable_owner) {
				$descriptor = $this->function->forwarded_storage[$action->name] ?? null;
				$ops = $this->nullable_ops($action->receiver->type, $descriptor !== null);
				$context = $descriptor === null ? '' : ", ptr %$descriptor";
				$text .= "  call void $ops.drop(ptr %$action->name$context)\n";
			} elseif ($action->destructor instanceof builtin_drop && isset(type_registry::BOXED_STORAGE[$action->destructor->value])) {
				$this->inline_box_type($action->destructor->value);
				if (inline_box_type_definition::has_private_tables()) {
					$this->private_boxed_tables();
					$text .= "  call void @boxed.reset(ptr %$action->name)\n";
				}
			} elseif ($action->destructor instanceof builtin_drop && isset(type_registry::NULLABLE_STORAGE[$action->destructor->value])) {
				$ops = $this->nullable_ops($action->destructor->value);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::text || $action->destructor === inline_member_reset::text) {
				$ops = $this->text_ops();
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::sequence || $action->destructor === inline_member_reset::buffer) {
				if (isset($this->function->forwarded_storage[$action->name])) {
					$text .= $this->local_buffer($action->receiver, 'drop');
					continue;
				}
				$ops = $this->buffer_ops($action->receiver->buffer);
				$dispose = $action->unpublished_buffer ? $this->discard_buffer($action->receiver->buffer, $ops) : "$ops.drop";
				$text .= "  call void $dispose(ptr %$action->name)\n";
			} elseif ($action->destructor === inline_member_reset::shared) {
				$text .= $this->reset_owner("%$action->name", $id);
			} elseif ($action->destructor === inline_member_reset::weak || $action->destructor === builtin_drop::weak) {
				$text .= $this->reset_owner("%$action->name", $id, weak: true);
			} elseif ($action->destructor === builtin_drop::unique && $action->receiver->exact_owner?->direct) {
				$drop = $this->unique_disposal($action->receiver->exact_owner);
				$text .= "  $id = load ptr, ptr %$action->name\n  store ptr null, ptr %$action->name\n  call void $drop(ptr $id)\n";
			} elseif ($action->destructor === builtin_drop::unique) {
				$text .= $this->reset_owner("%$action->name", $id);
			} elseif ($action->destructor instanceof builtin_drop && lowered_word_result::tryFrom($action->destructor->value) !== null) {
				$text .= $this->drop_word_result("%$action->name", $id);
			} elseif ($action->destructor instanceof builtin_drop && isset(lowered_layout::INDIRECT_PAYLOADS[$action->destructor->value])) {
				$ops = $this->indirect_result_ops($action->destructor->value);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::shared || $action->destructor === builtin_drop::exception) {
				$this->ownership();
				$text .= "  $id = load ptr, ptr %$action->name\n  call void @release(ptr $id)\n";
			} elseif ($action->destructor === builtin_drop::file_invocation) {
				$text .= "  $id = load ptr, ptr %$action->name\n  store ptr $id, ptr @r2.files\n";
			} elseif ($action->destructor === builtin_drop::file_attempt) {
				// Only the running state rolls back. Preserve a completed attempt.
				$text .= "  $id = load ptr, ptr %$action->name\n  $id.state = load i8, ptr $id\n"
					. "  $id.final = and i8 $id.state, 2\n  store i8 $id.final, ptr $id\n";
			} elseif ($action->destructor === builtin_drop::job_batch) {
				$text .= $this->each_batch_drop($action->name);
			} elseif ($action->destructor === builtin_drop::pending) {
				$text .= "  $id = load i64, ptr %$action->name\n" . $this->discard($id);
			} else {
				throw new \RuntimeException("runtime_2 missing cleanup {$action->type_name()}");
			}
		}
		return $text;
	}

	/**
	 * Retire values from the defining unit after source entry and unwinding have finished.
	 * @param list<lowered_global> $globals
	 * Stage 3 M08 retire ordinary and generic globals after unwinding.
	 */
	#[Migrated('M08')]
	#[Action('global_cleanup')]
	#[Consumes(Contract::PHYSICAL_OWNERSHIP)]
	#[Produces(Contract::LLVM_IR)]
	private function global_cleanup(array $globals): string
	{
		$this->globals['global_dtors'] = "@llvm.global_dtors = appending global [1 x {i32, ptr, ptr}] [{i32, ptr, ptr} {i32 65535, ptr @r2.globals.finish, ptr null}]\n";
		$text = "define internal void @r2.globals.finish() {\n";
		foreach ($globals as $global) {
			$address = "@r2.$global->name";
			$text .= match ($global->type) {
				'shared' => $this->reset_owner($address, '%' . $global->name),
				'string' => "  call void " . $this->text_ops() . ".drop(ptr $address)\n",
				'nullable_string' => "  call void " . $this->nullable_ops($global->type) . ".drop(ptr $address)\n",
				'dynamic' => "  call void @boxed.reset(ptr $address)\n",
			};
		}
		return $text . "  ret void\n}\n";
	}
}
