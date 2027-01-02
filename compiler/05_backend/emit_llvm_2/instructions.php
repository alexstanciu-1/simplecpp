<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit normalized scalar instructions.
 * Stage 3 M06 separate scalar emission from the specialized provider dispatch.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_INTRINSICS)]
#[MigrationPending('M06')]
trait Llvm2_Instructions
{
	/** METHODS */
	/**
	 * Split fallible calls before exposing their ordinary result.
	 * Stage 3 M06 route ordinary and generic scalar opcodes through shared instruction actions.
	 */
	#[Action('instruction')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	private function instruction(scalar_instruction $step): string
	{
		$id = '%' . $step->result;
		$args = $step->arguments;
		if (in_array($step->op, [scalar_opcode::wait_child, scalar_opcode::await_child, scalar_opcode::timer], true)) return $this->word_frame_operation($step);
		if ($step->op->is_boxed()) return $this->inline_box_instruction($step);
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_read, scalar_opcode::segment_size, scalar_opcode::segment_write], true)) {
			return $this->caller_segment_access($step, $id);
		}
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_next, scalar_opcode::segment_key, scalar_opcode::segment_value], true)) {
			return $this->caller_hash_segment_access($step, $id);
		}
		if (in_array($step->op, [scalar_opcode::worker_limit, scalar_opcode::each_bound], true)) {
			$cap = self::operand($args[0]);
			[$comparison, $diagnostic] = $step->op === scalar_opcode::worker_limit
				? ['sgt', 'Group workers must be positive'] : ['sge', 'each bound must be nonnegative'];
			return "  $id = add i64 $cap, 0\n  $id.valid = icmp $comparison i64 $id, 0\n"
				. $this->checked("$id.valid", $diagnostic);
		}
		if (in_array($step->op, [scalar_opcode::error_assign, scalar_opcode::collection_assign, scalar_opcode::collection_move_replace], true)
			&& in_array($args[0]->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->transfer($args[1], self::operand($args[0]), $step->op === scalar_opcode::collection_move_replace, '%builder.' . $this->next++);
		}
		if ($step->op === scalar_opcode::call) {
			$s = $step->callee;
			if (!$step->indirect) $this->imports[$this->identity($s)] = $s;
			$layout = $this->result_layout($s);
			$label = 'call.' . $this->next++;
			$call = "%$label";
			$load = $this->bind_shared_callbacks($s, $args, $label);
			$target = null;
			if ($step->indirect) {
				if ($s->shared) throw new \RuntimeException('runtime_2 shared indirect call');
				if ($step->indirect->type === 'method') {
					$target = "$call.target";
					$load = "  $target = load ptr, ptr %{$step->indirect->name}\n";
				} elseif ($step->indirect->type === 'callback' && $s->synchronous_named_callback) {
					$target = self::operand($step->indirect);
				} else throw new \RuntimeException('runtime_2 unsupported indirect call');
			}
			// The consumer's bounded chain carries constants through forwarded operations.
			$inline = $s->shared && $this->visibility?->inline_call($s->forwarded ? $this->function->signature->shared : null, $s->shared)
				? ' alwaysinline' : '';
			$out = $step->result;
			$publish = '';
			$word_result = lowered_word_result::tryFrom($s->output) !== null;
			if (isset(lowered_layout::INDIRECT_PAYLOADS[$s->output])) {
				$out = "$label.payload";
				$type = $this->indirect_result_type($s->output);
				$load .= "  %$out = getelementptr $type, ptr $id, i32 0, i32 1\n";
				$publish = "  store i64 $call, ptr $id\n";
			} elseif ($word_result) {
				$publish = "  store {i64, i64} $call, ptr $id\n";
			}
			$rollback = '';
			if (isset($this->function->staged_storage[$out])) {
				if (!$s->shared || $s->output !== 'element' || $s->void || $target !== null) {
					throw new \LogicException('Unqualified shared scratch call result');
				}
				$stage = $this->scratch_storage();
				$load .= $this->acquire_scratch($id, $stage);
				$rollback = "  call void $stage.release(ptr $id, i1 $id.stack)\n";
			}
			return $load . "  $call = call " . $this->signature($s, $args, $out, $target) . "$inline\n" . $layout->check($call)
				. "  br i1 $call.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
				. $rollback . $this->propagate($layout->state($call)) . "$label.ok:\n" . $publish . ($word_result ? '' : $layout->read($call, $step->result));
		}
		if (($nullable = $this->nullable_instruction($step, $id)) !== null) return $nullable;
		if (($result = $this->indirect_result_instruction($step, $id)) !== null) return $result;
		if (($result = $this->word_result_instruction($step, $id)) !== null) return $result;
		if (($error = $this->root_error_instruction($step, $id)) !== null) return $error;
		$a = self::operand($args[0] ?? 0);
		$b = self::operand($args[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::file_enter:
				$this->globals['file_states'] = "@r2.files = hidden thread_local(localexec) global ptr null\n";
				$prior = '%invocation.' . $this->next++;
				return "  $prior = load ptr, ptr @r2.files\n  store ptr $prior, ptr $a\n  store ptr $b, ptr @r2.files\n";
			case scalar_opcode::file_try:
				$this->globals['file_states'] ??= "@r2.files = external hidden thread_local(localexec) global ptr\n";
				// Claim before argument evaluation. State 2 skips both arguments and body.
				return "  $id.table = load ptr, ptr @r2.files\n  $id.slot = getelementptr i8, ptr $id.table, i64 $b\n"
					. "  $id.state = load i8, ptr $id.slot\n  $id.valid = icmp ne i8 $id.state, 1\n"
					. $this->checked("$id.valid", 'Recursive require_once')
					. "  $id.run = icmp eq i8 $id.state, 0\n  $id.claim = select i1 $id.run, i8 1, i8 2\n"
					. "  store i8 $id.claim, ptr $id.slot\n  store ptr $id.slot, ptr $a\n  $id = zext i1 $id.run to i64\n";
			case scalar_opcode::file_finish:
				$slot = '%attempt.' . $this->next++;
				return "  $slot = load ptr, ptr $a\n  store i8 2, ptr $slot\n";
			case scalar_opcode::union_require:
				$active = '%active.' . $this->next++;
				return "  $active = icmp eq i64 $a, $b\n" . $this->checked($active, 'inactive_union_member');
			case scalar_opcode::bytes_index:
				// Logical extent is independent of row stride, including the backing byte for an empty row.
				return "  $id.valid = icmp ult i64 $b, $args[2]\n" . $this->checked("$id.valid", 'sequence_index_out_of_range')
					. "  $id.offset = mul nuw i64 $b, $args[3]\n  $id = getelementptr i8, ptr $a, i64 $id.offset\n";
			case scalar_opcode::byte_load:
				return "  $id.byte = load i8, ptr $a\n  $id = zext i8 $id.byte to i64\n";
			case scalar_opcode::byte_store:
				$byte = '%byte.' . $this->next++;
				return "  $byte = trunc i64 $b to i8\n  store i8 $byte, ptr $a\n";
			case scalar_opcode::bytes_zero:
				$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
				return "  call void @llvm.memset.p0.i64(ptr $a, i8 0, i64 $b, i1 false)\n";
			case scalar_opcode::bytes_copy:
				$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				return "  call void @llvm.memmove.p0.p0.i64(ptr $a, ptr $b, i64 $args[2], i1 false)\n";
			case scalar_opcode::carrier_checked:
			case scalar_opcode::coalesce_checked:
				return "  $id.live = icmp ne i64 $a, 0\n" . $this->guard("$id.live", $step->op === scalar_opcode::coalesce_checked
						? 'coalesce_selected_branch_has_no_usable_value_domain' : 'carrier_no_value')
					. "  $id = add i64 $b, 0\n";
			case scalar_opcode::owner_present:
				return "  $id.handle = load ptr, ptr $a\n  $id.live = icmp ne ptr $id.handle, null\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::owner_same:
			case scalar_opcode::error_owner_same:
				return "  $id.left = load ptr, ptr $a\n  $id.right = load ptr, ptr $b\n"
					. "  $id.equal = icmp eq ptr $id.left, $id.right\n  $id = zext i1 $id.equal to i64\n";
			case scalar_opcode::string_set:
				return $this->text_call('write_at', [$a, $b, self::operand($args[2])]);
			case scalar_opcode::string_at:
				return $this->text_call('read_at', [$a, $b], $step->result);
			case scalar_opcode::string_compare:
				return $this->text_call('compare_bytes', [$a, $b], $step->result);
			case scalar_opcode::string_truth:
				return $this->text_call('truth', [$a], $step->result);
			case scalar_opcode::string_size:
				return $this->text_call('size_of', [$a], $step->result);
			case scalar_opcode::checked_integer:
			case scalar_opcode::float_to_integer:
			case scalar_opcode::truncate_integer:
			case scalar_opcode::shift_left:
			case scalar_opcode::shift_right:
				return $this->integer_width_operation($step, $id, $a);
			case scalar_opcode::exit_check:
				return $this->bounds($a) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::echo_php_bool:
				$id = '%bool.' . $this->next++;
				$yes = $this->literal('true');
				$no = $this->literal('false');
				return "  $id.truth = icmp ne i64 $a, 0\n  $id.data = select i1 $id.truth, ptr $yes, ptr $no\n"
					. "  $id.length = select i1 $id.truth, i64 4, i64 5\n" . $this->output_bytes("$id.data", "$id.length", $id);
			case scalar_opcode::echo_int:
				return $this->print_word($a);
			case scalar_opcode::echo_uint:
				return $this->print_word($a, unsigned: true);
			case scalar_opcode::error_init:
				return "  store i64 0, ptr $a\n";
			case scalar_opcode::pending_matches:
				return $this->match_language_error($args[0], $args[1], $args[2] ?? null, $id);
			case scalar_opcode::pending_rethrow:
				$state = '%resume.' . $this->next++;
				return "  $state = load i64, ptr $a\n  store i64 0, ptr $a\n" . $this->propagate($state);
			case scalar_opcode::is_zero:
				return "  $id.test = icmp eq i64 $a, 0\n  $id = zext i1 $id.test to i64\n";
			case scalar_opcode::argument_count:
				$this->requirements->need('entry');
				$this->globals['argc'] ??= "@r2.argc = external hidden global i32\n";
				return "  $id.argc = load i32, ptr @r2.argc, align 4\n  $id = sext i32 $id.argc to i64\n";
			case scalar_opcode::sign:
				return "  $id.pos = icmp sgt i64 $a, $b\n  $id.neg = icmp slt i64 $a, $b\n"
					. "  $id.base = select i1 $id.pos, i64 1, i64 0\n  $id = select i1 $id.neg, i64 -1, i64 $id.base\n";
			case scalar_opcode::integer_true_divide:
				return $this->real_quotient($id, $a, $b);
			case scalar_opcode::integer_floor_divide:
			case scalar_opcode::integer_floor_remainder:
				return $this->quotient($id, $a, $b, $step->op === scalar_opcode::integer_floor_remainder, true);
			case scalar_opcode::integer_power:
				return $this->integer_power($id, $a, $b);
			case scalar_opcode::float_power:
				return $this->float_power($id, $a, $b, $args[2] === 1);
			case scalar_opcode::float_remainder:
			case scalar_opcode::float_floor_remainder:
				return $this->float_remainder($id, $a, $b, $step->op === scalar_opcode::float_floor_remainder);
			case scalar_opcode::float_compare:
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
					. "  $id.ordered = fcmp ord double $id.a, $id.b\n" . $this->guard("$id.ordered", 'unordered_comparison')
					. "  $id.gt = fcmp ogt double $id.a, $id.b\n  $id.lt = fcmp olt double $id.a, $id.b\n"
					. "  $id.pos = zext i1 $id.gt to i64\n  $id.neg = zext i1 $id.lt to i64\n  $id = sub i64 $id.pos, $id.neg\n";
			case scalar_opcode::float_divide:
			case scalar_opcode::float_add:
			case scalar_opcode::float_subtract:
			case scalar_opcode::float_multiply:
				$op = match ($step->op) {
					scalar_opcode::float_add => 'fadd',
					scalar_opcode::float_subtract => 'fsub',
					scalar_opcode::float_multiply => 'fmul',
					scalar_opcode::float_divide => 'fdiv',
				};
				// Both signed zeros fail. An unordered comparison permits a NaN divisor.
				$check = $step->op === scalar_opcode::float_divide
					? "  $id.valid = fcmp une double $id.b, 0.0\n" . $this->guard("$id.valid", 'division_by_zero') : '';
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n" . $check
					. "  $id.fp = $op double $id.a, $id.b\n  $id = bitcast double $id.fp to i64\n";
			case scalar_opcode::integer_to_float:
				return "  $id.fp = sitofp i64 $a to double\n  $id = bitcast double $id.fp to i64\n";
		}
		$op = match ($step->op) {
			scalar_opcode::add => 'add nsw',
			scalar_opcode::subtract => 'sub nsw',
			scalar_opcode::multiply => 'mul nsw',
			scalar_opcode::wrapping_add => 'add',
			scalar_opcode::wrapping_subtract => 'sub',
			scalar_opcode::wrapping_multiply => 'mul',
			scalar_opcode::bit_xor => 'xor',
			scalar_opcode::bit_and => 'and',
			scalar_opcode::bit_or => 'or',
			default => null,
		};
		if ($op !== null) return "  $id = $op i64 $a, $b\n";
		throw new \RuntimeException("runtime_2 unsupported instruction {$step->op->name}");
	}

	/** Stage 3 M06 use the same signed or unsigned extension for ordinary and generic loads. */
	#[Action('integer_widen')]
	#[Consumes(Contract::PHYSICAL_CONVERSION)]
	#[Produces(Contract::LLVM_IR)]
	private static function integer_widen(scalar_load $step, string $width): string
	{
		$extend = $step->place->type[0] === 'i' ? 'sext' : 'zext';
		return "  %$step->result.raw = load $width, ptr %{$step->place->name}\n  %$step->result = $extend $width %$step->result.raw to i64\n";
	}
}
