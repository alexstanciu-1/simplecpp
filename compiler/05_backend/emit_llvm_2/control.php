<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit structured blocks and terminal edges.
 * Stage 3 M10 drive ordinary and generic function bodies from one control graph.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::LLVM_CONTROL, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M10')]
trait Llvm2_Control
{
	/** METHODS */
	/**
	 * Observe the selected result before cleanup and commit only after successful checks.
	 * Stage 3 M11 share return staging and cleanup order across ordinary and generic exits.
	 */
	#[Action('return_value')]
	#[Consumes(Contract::PHYSICAL_RETURN)]
	#[Produces(Contract::LLVM_IR)]
	#[MigrationPending('M11')]
	private function leave(scalar_return $kind, int|string|scalar_place $value): string
	{
		$v = self::operand($value);
		$id = '%exit.' . $this->next++;
		if ($kind === scalar_return::result && $value instanceof scalar_place && $this->function->signature->boxed_result()) {
			$type = $this->inline_box_type($value->type);
			if (inline_box_type_definition::has_private_tables()) {
				$this->private_boxed_tables();
				return "  call void @boxed.copy(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
			}
			return "  $id = load $type, ptr $v\n" . $this->drops()
				. "  store $type $id, ptr %out\n" . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && isset(type_registry::NULLABLE_STORAGE[$value->type])) {
			$ops = $this->nullable_ops($value->type);
			return "  call void $ops.deliver(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $this->function->signature->root_exception_result) {
			return "  $id = load ptr, ptr $v\n  store ptr null, ptr $v\n  store ptr $id, ptr %out\n"
				. $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && in_array($value->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_init($value->type, '%out') . $this->transfer($value, '%out', true, $id)
				. $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && isset(lowered_layout::INDIRECT_PAYLOADS[$value->type])) {
			$ops = $this->indirect_result_ops($value->type);
			if ($this->function->signature->direct_task_staging()) {
				return "  call void $ops.move(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send('0');
			}
			return "  $id = call i64 $ops.deliver(ptr %out, ptr $v)\n" . $this->drops() . $this->delivery->send($id);
		}
		if ($kind === scalar_return::result && $value instanceof scalar_place && lowered_word_result::tryFrom($value->type) !== null) {
			if ($this->function->signature->direct_task_staging()) {
				return "  $id = load {i64, i64}, ptr $v\n" . $this->word_result_reset($v)
					. $this->drops() . "  store {i64, i64} $id, ptr %out\n" . $this->delivery->send('0');
			}
			$transfer = "  $id = load {i64, i64}, ptr $v\n"
				. "  $id.payload = extractvalue {i64, i64} $id, 0\n  $id.state = extractvalue {i64, i64} $id, 1\n"
				. $this->word_result_reset($v);
			return $transfer . $this->drops() . $this->delivery->send("$id.state", "$id.payload");
		}
		if ($kind === scalar_return::string_transfer || $kind === scalar_return::string) {
			$ops = $this->text_ops();
			return "  call void $ops.init(ptr %out)\n"
				. $this->transfer($value, '%out', $kind === scalar_return::string_transfer, $id)
				. $this->drops() . $this->delivery->send('0');
		}
		if ($value instanceof scalar_place && $value->buffer && ($kind === scalar_return::sequence_transfer || $kind === scalar_return::result)) {
			return $this->transfer($value, '%out', $kind === scalar_return::sequence_transfer, $id) . $this->drops() . $this->delivery->send('0');
		}
		if ($kind === scalar_return::record_transfer) {
			$type = $this->delivery->payload ?? throw new \LogicException('Expected direct record return');
			return "  $id = load $type, ptr $v\n" . $this->drops() . $this->delivery->send('0', $id);
		}
		if ($kind === scalar_return::integer && $this->function->signature->staged_task_scalar) {
			// The saved split value reaches caller staging only on the completed return edge.
			$type = $this->record_type($this->records[$this->function->signature->output]);
			return $this->drops() . "  store $type $v, ptr %out\n" . $this->delivery->send('0');
		}
		if ($kind === scalar_return::owner) return $this->deliver_owner($v);
		$prefix = $kind === scalar_return::checked ? $this->bounds($v) : '';
		return $prefix . $this->drops() . match ($kind) {
			scalar_return::absent, scalar_return::record_transfer_out => $this->delivery->send('0'),
			scalar_return::integer => $this->delivery->send('0', $v),
			scalar_return::reference => $this->delivery->send('0', $v),
			scalar_return::unreachable => "  unreachable\n",
			scalar_return::proven, scalar_return::checked => "  $id = trunc i64 $v to i32\n  ret i32 $id\n",
			default => throw new \RuntimeException("runtime_2 missing return transport $kind->name"),
		};
	}

	/**
	 * Consume the structured control flow and its precomputed cleanup edges.
	 * Stage 3 M10 emit ordinary and generic blocks from the same ordered edges.
	 */
	#[Action('function_body')]
	#[Consumes(Contract::PHYSICAL_CONTROL)]
	#[Produces(Contract::LLVM_IR)]
	private function body(scalar_function $fn, bool $visible = false, bool $internal = false, bool $hidden = false): string
	{
		$this->function = $fn;
		$this->callback_places = '';
		$this->records += $fn->layouts;
		$this->pending = [];
		$this->entry = $fn->signature->name === '@entry';
		$this->delivery = $fn->task_frame !== null ? Llvm2_Return::direct(false) : $this->result_layout($fn->signature);
		$linkage = match (true) {
			$internal => 'internal ',
			$visible => 'available_externally ',
			$hidden || $fn->signature->async => 'hidden ',
			default => '',
		};
		$plan = $fn->signature->shared;
		// Expose checked compact append to LLVM's existing inline cost model.
		$hint = $linkage === 'available_externally ' && $plan?->record && !$plan->edges
			&& array_keys($plan->uses) === ['insert']
			&& $plan->visibility_cost(true) <= generic_visibility::FIELD_COST
			&& array_any($fn->instructions, static fn($step): bool => $step instanceof collection_leaf
				&& $step->op === 'append' && $step->buffer !== null
				&& !$step->receiver->wide_header && $step->receiver->inline_slots === 0)
			? ' inlinehint' : '';
		$direct_task = $fn->task_frame !== null;
		$text = $direct_task ? $this->word_frame_begin() : "define $linkage" . $this->signature($fn->signature) . "$hint {\nentry:\n";
		if ($this->entry) {
			$this->globals['argc'] = "@r2.argc = hidden global i32 0, align 4\n";
			$this->globals['argv'] = "@r2.argv = hidden global ptr null, align 8\n";
			$text .= "  store i32 %argc, ptr @r2.argc, align 4\n  store ptr %argv, ptr @r2.argv, align 8\n";
		}
		foreach ($fn->globals as $name => $place) {
			$type = match (true) {
				lowered_layout::nullable_word_name($place->type) => $this->record_type(lowered_layout::scalar_carrier($place->type)),
				lowered_layout::owned_text_global_name($place->type) => $this->global_text_type($place->type),
				lowered_layout::owned_dynamic_global_name($place->type) => $this->inline_box_type($place->type),
				$place->owner_global_service !== null => 'ptr',
				$place->collection_global => $this->record_type($fn->layouts[$place->type]),
				default => 'i64',
			};
			$this->globals[$name] ??= "@r2.$name = external hidden global $type\n";
			// Bind the global once so ordinary reads and writes share the same place.
			$text .= "  %$name = getelementptr $type, ptr @r2.$name, i64 0\n";
		}
		$record = $plan?->record;
		$remaining = $record?->joint ?? [];
		[$scratch, $reused, $reserved] = $this->reusable_scratch($fn, $remaining);
		$text .= $scratch;
		$iteration_limit = null;
		if ($record?->staged_iteration) {
			$count = count($fn->staged_storage);
			if ($count !== 4 || $count > $record->scratch_places) throw new \LogicException('Unqualified shared iteration scratch');
			$fixed = ($record->scratch_places - $count) * Generic_Capabilities::SLOT_BYTES;
			$iteration_limit = intdiv(Generic_Capabilities::FRAME_BYTES - $fixed, $count) & -8;
		}
		foreach ($direct_task ? [] : $fn->places as $place) {
			if (isset($reused[$place->name])) continue;
			if ($layout = $fn->projected_storage[$place->name] ?? null) {
				$type = $this->record_type($fn->layouts[$layout]);
				$text .= "  %$place->name = alloca $type, align 8\n";
				continue;
			}
			if ($place->type === 'element') {
				$id = $fn->forwarded_storage[$place->name] ?? null;
				$limit = $fn->scratch_bytes($id);
				$staged = isset($fn->staged_storage[$place->name]);
				if ($staged && $iteration_limit !== null) $limit = $iteration_limit;
				$limit = max(Generic_Capabilities::SLOT_BYTES, $limit);
				$reserved += self::backing_charge($record, $remaining, $id, $limit);
				if ($staged) {
					$slot = "%$place->name";
					$text .= "  $slot.width = load i64, ptr %$id, align 8\n"
						. "  $slot.stack = icmp ule i64 $slot.width, $limit\n"
						. "  $slot.stackwidth = select i1 $slot.stack, i64 $slot.width, i64 0\n"
						. "  $slot.backing = alloca i8, i64 $slot.stackwidth, align 8\n";
					continue;
				}
				if ($limit > Generic_Capabilities::SLOT_BYTES) {
					// Caller qualification bounds the physical stride. Reserve once outside any source loop.
					$text .= "  %$place->name.width = load i64, ptr %$id, align 8\n";
					$text .= "  %$place->name = alloca i8, i64 %$place->name.width, align 8\n";
					continue;
				}
			}
			if ($place->global || $place->aggregate) {
				throw new \RuntimeException("runtime_2 unsupported storage $place->type");
			}
			if ($place->type === 'cursor_frame') {
				$type = $this->cursor_frame($place->cursor_producer);
				$alignment = $this->cursor_plan($place->cursor_producer)->alignment;
				$text .= "  %$place->name = alloca $type, align $alignment\n";
				continue;
			}
			if ($box = type_registry::BOXED_STORAGE[$place->type] ?? null) {
				$type = $this->inline_box_type($place->type);
				$text .= "  %$place->name = alloca $type, align {$box['alignment']}\n";
				continue;
			}
			if ($nullable = type_registry::NULLABLE_STORAGE[$place->type] ?? null) {
				$type = $this->nullable_type($place->type);
				$text .= "  %$place->name = alloca $type, align {$nullable['alignment']}\n";
				continue;
			}
			if (str_starts_with($place->type, 'ref_')) {
				$text .= "  %$place->name = alloca ptr, align 8\n";
				continue;
			}
			$type = self::fixed_bytes($place->type) ?? self::narrow($place->type)
				?? (isset(lowered_layout::INDIRECT_PAYLOADS[$place->type]) ? $this->indirect_result_type($place->type) : null)
				?? (lowered_word_result::tryFrom($place->type) === null ? null : '{i64, i64}') ?? match ($place->type) {
				'i64', 'u64', 'f64', 'pending' => 'i64',
				'shared', 'weak', 'unique', 'file_link', 'exception' => 'ptr',
				'element' => "[" . Generic_Capabilities::SLOT_BYTES . " x i8]",
				'text_builder' => $this->buffer_type($this->builder_key()),
				'string_parts_builder' => $this->parts_builder_type(),
				'sequence' => $place->sparse ? self::SPARSE
					: (isset($fn->forwarded_storage[$place->name]) ? self::local_storage($place) : $this->buffer_type($place->buffer)),
				'string' => $this->buffer_type($this->text_key()),
				default => $this->record_type($fn->layouts[$place->type] ?? throw new \RuntimeException("runtime_2 missing storage $place->type")),
			};
			$text .= "  %$place->name = alloca $type, align 8\n";
		}
		// A normalized Integer can use a fixed place instead of a descriptor.
		// Only consumed multiplicities draw on the binding's joint allowance.
		if ($record && $remaining !== $record->joint)
			$reserved += $record->joint_bytes - array_sum($remaining) * Generic_Capabilities::SLOT_BYTES;
		if (($plan || $fn->lexical_storage) && $reserved > Generic_Capabilities::FRAME_BYTES) {
			throw new \LogicException("Internal shared scratch plan mismatch in {$fn->signature->name}: "
				. "lowered backing requires $reserved bytes, budget " . Generic_Capabilities::FRAME_BYTES
				. " bytes after cleanup-region reuse");
		}
		$prologue = $text . $this->each_batch_places($fn->instructions);
		$text = '';
		if ($direct_task) $text .= $this->word_frame_dispatch();
		$open = true;
		foreach (Llvm_Structured::instructions($fn->instructions) as $step) {
			$this->edge = $step instanceof lowered_cleanup_edge ? $step : null;
			$step = $this->edge?->step ?? $step;
			if ($step instanceof lowered_protection) {
				if ($step->enter) $this->pending[$step->handler->name] = $step->pending;
				continue;
			}
			if ($step instanceof lowered_throw && ($this->provider || $step->catalog_failure)) {
				if (($this->provider && !in_array($step->message, Llvm2_Target::facts()['text']['failures'], true)) || !isset(Llvm2_Target::facts()['diagnostics'][$step->message])) {
					throw new \RuntimeException('Unknown provider failure');
				}
				$text .= $this->checked('false', $step->message) . "  unreachable\n";
				$open = false;
				continue;
			}
			if ($step instanceof lowered_label) {
				if ($open) $text .= "  br label %$step->name\n";
				$text .= "$step->name:\n";
				$open = true;
				continue;
			}
			if (!$open || $step instanceof lowered_cleanup_local || $step instanceof lowered_region) continue;
			if ($step === lowered_scope::leave) {
				$text .= $this->drops();
				continue;
			}
			if ($step instanceof lowered_root_throw) {
				$text .= $this->throw_root_error($step);
				$open = false;
			} elseif ($step instanceof lowered_exit) {
				$text .= $this->leave($step->kind, $step->value);
				$open = false;
			} elseif ($step instanceof lowered_jump || $step instanceof structured_continue) {
				$target = $step instanceof lowered_jump ? $step->target : $step->update;
				$text .= $this->drops() . "  br label %$target->name\n";
				$open = false;
			} elseif ($step instanceof lowered_branch) {
				$id = '%test.' . $this->next++;
				$a = self::operand($step->left);
				$b = self::operand($step->right);
				if ($step->floating()) {
					$text .= "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
						. "  $id = fcmp $step->predicate double $id.a, $id.b\n";
				} else {
					$text .= "  $id = icmp $step->predicate i64 $a, $b\n";
				}
				$yes = $step->yes->name;
				$no = $step->no->name;
				$after = '';
				foreach ([false, true] as $other) {
					if (($cleanup = $this->drops($other)) === '') continue;
					$label = 'cleanup.' . $this->next++;
					$target = $other ? $no : $yes;
					$after .= "$label:\n" . $cleanup . "  br label %$target\n";
					if ($other) $no = $label;
					else $yes = $label;
				}
				$text .= "  br i1 $id, label %$yes, label %$no\n" . $after;
				$open = false;
			} elseif ($step instanceof scalar_store) {
				$value = self::operand($step->value);
				if (str_starts_with($step->place->type, 'ref_')) {
					$text .= "  store ptr $value, ptr %{$step->place->name}\n";
				} elseif (isset($this->records[$step->place->type])) {
					$type = $this->record_type($this->records[$step->place->type]);
					$text .= "  store $type $value, ptr %{$step->place->name}\n";
				} elseif ($step->narrow_bits !== null) {
					$width = 'i' . $step->narrow_bits;
					if ($width !== self::narrow($step->place->type)) throw new \LogicException('Mismatched integer store width');
					$tmp = '%byte.' . $this->next++;
					$text .= "  $tmp = trunc i64 $value to $width\n  store $width $tmp, ptr %{$step->place->name}\n";
				} else $text .= '  store i64 ' . $value . ", ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_load) {
				if (str_starts_with($step->place->type, 'ref_')) {
					$text .= "  %$step->result = load ptr, ptr %{$step->place->name}\n";
				} elseif (isset($this->records[$step->place->type])) {
					$type = $this->record_type($this->records[$step->place->type]);
					$text .= "  %$step->result = load $type, ptr %{$step->place->name}\n";
				} elseif ($step->narrow_bits !== null) {
					$text .= self::integer_widen($step);
				} else $text .= "  %$step->result = load i64, ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_instruction) {
				$text .= $this->instruction($step);
				if ($step->op === scalar_opcode::pending_rethrow) $open = false;
			} else {
				$text .= $this->operation($step);
			}
		}
		$this->edge = null;
		if ($open) $text .= $this->leave($fn->return_kind, $fn->return_value ?? 0);
		$terminal = $fn->signature->async ? $this->word_frame_terminal() : null;
		return $prologue . $this->callback_places . $text
			. ($this->entry ? $this->reporter() : $this->delivery->finish($terminal)) . "}\n"
			. ($direct_task ? $this->word_frame_destroy() : '');
	}
}
