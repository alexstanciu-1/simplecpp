<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select successors directly in condition context and materialize values only at joins.
 * Stage 3: lower only the selected branch for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M06')]
trait Lowered_Selection
{
	/** Floating inequality includes unordered operands. Other floating predicates are ordered. */
	public static function predicate(binary_operator $op, ?type_definition $execution = null): ?string
	{
		return self::predicate_for_kind($op, $execution?->scalar_kind());
	}

	/** Boxed alternatives already carry their execution kind. */
	public static function predicate_for_kind(binary_operator $op, ?value_kind $kind): ?string
	{
		$float = $kind === value_kind::floating;
		return match ($op) {
			binary_operator::identical, binary_operator::equal => $float ? 'oeq' : 'eq',
			binary_operator::not_identical, binary_operator::not_equal => $float ? 'une' : 'ne',
			binary_operator::less => $float ? 'olt' : 'slt',
			binary_operator::less_equal => $float ? 'ole' : 'sle',
			binary_operator::greater => $float ? 'ogt' : 'sgt',
			binary_operator::greater_equal => $float ? 'oge' : 'sge',
			default => null,
		};
	}

	/** Snapshot both operands in order, then use the ordinary comparator only on the success edge. */
	private function alternative_comparison(ast_binary_expression $site, string $predicate, lowered_label $yes, lowered_label $no): void
	{
		$alternatives = $slots = [];
		foreach ([$site->left, $site->right] as $operand) {
			$id = spl_object_id($operand);
			$type = value_projection::comparison_type($operand);
			if ($operand->has_projected_sentinel()) {
				$carrier = $this->evaluate_carrier($operand, outer: true);
				$alternatives[] = [$this->carrier_success($carrier), $this->sentinel_word($carrier)];
				$slots[$id] = $carrier->slot->payload;
			} elseif ($operand->checked_result !== null) {
				// Peer comparison checks the presence of the payload at this operand's position.
				$carrier = $this->evaluate_carrier($operand, outer: true);
				$this->function->define(scalar_opcode::carrier_checked, [$this->carrier_success($carrier), 0]);
				$slots[$id] = $carrier->slot->payload;
			} elseif ($type->scalar_kind() === value_kind::boolean) {
				// Boolean peers can only match the alternative, never a successful payload.
				$boolean = $this->comparison_word($operand, $type);
			} elseif (!$operand instanceof ast_keyword_expression) {
				$peer = $slots[$id] = $this->comparison_snapshot($operand, $type);
				$protocol = $type->result_protocol();
				if ($protocol === null) {
					// A present nullable bool can match only the sentinel. Absence still compares with the success payload.
					if (Resolved_Value::allows_absence($type) && $type->operand_payload()->scalar_kind() === value_kind::boolean) {
						$absent = $this->function->define(scalar_opcode::is_zero, [$this->carrier_presence($peer, false)]);
						$alternatives[] = [$absent, $this->function->load($this->function->field($peer, 'payload'))];
					}
					continue;
				}
				$carrier = new lowered_carrier_operand($operand, carrier_storage::of($protocol) ?? carrier_storage::opaque, $peer);
				$present = $this->snapshot_success($carrier);
				if ($protocol->projection === value_projection::checked) {
					$this->function->define(scalar_opcode::carrier_checked, [$present, 0]);
				} else $alternatives[] = [$present, $this->sentinel_word($carrier)];
			}
		}
		if ($this->comparison_states($alternatives, $boolean ?? null, $predicate, $yes, $no)) {
			$peer = $site->peer_equality;
			$left = $site->left->type_def();
			$right = $site->right->type_def();
			$left = $left->result_protocol()?->payload_type ?? $left;
			$right = $right->result_protocol()?->payload_type ?? $right;
			// A fixed comparison of present scalar kinds does not decide equality of absent values.
			if ($peer !== null && $peer->observation === null && $peer->execution === null
				&& $left->scalar_kind() !== value_kind::null && $right->scalar_kind() !== value_kind::null
				&& !Resolved_Value::allows_absence($left) && !Resolved_Value::allows_absence($right)) {
				$this->jump($predicate === 'eq' ? $no : $yes);
			} else $this->with_operands($slots, fn() => $this->payload_condition($site, $yes, $no));
		}
	}

	/** Emit the state tests and continue only on the payload edge. A null alternative denotes absence.
	 * @param list<array{int|string,int|string|null}> $states */
	private function comparison_states(array $states, int|string|null $boolean, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		if (!$states) return true;
		[$equal, $different] = $predicate === 'eq' ? [$yes, $no] : [$no, $yes];
		[$present, $word] = $states[0];
		$payload = $boolean === null ? $this->label('compare_payloads') : $different;
		$miss = $different;
		if (isset($states[1])) {
			[$other, $alternate] = $states[1];
			$same = $this->label('same_state');
			$this->function->instructions[] = new lowered_branch('eq', $present, $other, $same, $different);
			$this->function->instructions[] = $same;
			if ($word === $alternate) $miss = $equal;
			elseif ($word !== null && $alternate !== null) $boolean = $alternate;
		}
		if ($boolean !== null) $miss = $this->label('compare_boolean');
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $payload, $miss);
		if ($boolean !== null) {
			$this->function->instructions[] = $miss;
			$this->function->instructions[] = new lowered_branch('eq', $word, $boolean, $equal, $different);
		}
		if ($payload === $different) return false;
		$this->function->instructions[] = $payload;
		return true;
	}

	/** A deferred peer may already hold the checked word from before the sibling ran. */
	private function comparison_word(ast_expression $operand, type_definition $input): int|string
	{
		if ($input === $operand->type_def()) return $this->word_operand($input, $operand, value_conversion::identity);
		$slot = $this->staged_operands[spl_object_id($operand)] ?? null;
		return $slot === null ? $this->payload_word($operand) : $this->function->load($slot);
	}

	/** A projected peer binds immediately. A deferred comparison must retain its snapshot across both arms. */
	private function comparison_snapshot(ast_expression $operand, type_definition $type, ?value_projection $projection = null,
		?ast_expression $right = null): scalar_place
	{
		if (($projection === null || $type->scalar_kind() === value_kind::string) && ($selected = $this->selected_operand($operand)) !== null) return $selected;
		if ($type->scalar_kind() === value_kind::string) {
			$slot = $this->materialize_string($operand);
			return $slot;
		}
		if ($type instanceof carrier_type_definition) {
			$carrier = $this->evaluate_carrier($operand);
			$from = $carrier->place();
			if ($carrier->storage === carrier_storage::split) {
				if ($projection !== null) return $from; // Binding loads both words before the next operand.
				$slot = $this->function->place($from->type);
				$this->function->store($slot, $this->function->load($from));
				return $slot;
			}
			if ($projection === value_projection::checked) {
				// Fail before evaluating the next operand, even for a fixed comparison.
				$check = Native_Carrier_Recipes::require_payload($type);
				$this->function->instructions[] = new lowered_runtime_call($check->pattern, $check->headers[0],
					[new lowered_runtime_argument($from->type, $from)], null, adapter: new lowered_native_adapter($check));
			}
			if ($projection !== null && ($right === null || ($right instanceof ast_name_expression && $right->local_binding() !== null)
				|| $right->is_effect_free_literal())) return $from;
			if (carrier_storage::reserved_layout($from->type) !== null) {
				$slot = $this->native_value_slot($from->type);
				$this->function->instructions[] = new lowered_nullable_string_write($slot, $from);
				return $slot;
			}
			return $this->opaque_slot($type, $from);
		}
		if (Resolved_Value::is_strong_owner($type)) return $this->owner_snapshot(builtin_drop::shared, $operand);
		$slot = $this->function->place();
		$this->function->store($slot, $this->comparison_word($operand, $type));
		return $slot;
	}

	/** Snapshot a condition as a normalized word before evaluating another operand. */
	private function truth_word(ast_expression $operand): string
	{
		$this->begin_flow();
		$out = $this->function->place();
		$yes = $this->label('truth');
		$no = $this->label('false');
		$join = $this->label('tested');
		$this->condition($operand, $yes, $no);
		$this->function->instructions[] = $yes;
		$this->function->store($out, 1);
		$this->jump($join);
		$this->function->instructions[] = $no;
		$this->function->store($out, 0);
		$this->function->instructions[] = $join;
		return $this->function->load($out);
	}

	/** Emit the RHS only along the successor that demands it. */
	private function condition(ast_expression $e, lowered_label $yes, lowered_label $no): void
	{
		if ($e->completion() === return_behavior::no_continuation) {
			$this->discard_expression($e);
		} elseif ($e instanceof ast_selection_expression && $e->condition_only) {
			if ($e instanceof ast_ternary_expression && $e->when_true === null) {
				$fallback = $this->label('fallback');
				$this->condition($e->condition, $yes, $fallback);
				$this->function->instructions[] = $fallback;
				$this->condition($e->when_false, $yes, $no);
			} else $this->write_conditional($e, fn(ast_expression $arm) => $this->condition($arm, $yes, $no));
		} elseif ($e instanceof ast_binary_expression && $e->condition_only) {
			$this->begin_flow();
			$this->scoped(fn() => $this->coalescing_effects($e, $yes, $no));
		} elseif ($this->compares_elements($e) && $e->numeric_execution !== numeric_execution::predicate) {
			// Integer binders use the same prepared predicate and operand promotions as concrete words.
			$this->scoped(function () use ($e, $yes, $no) {
				$this->function->instructions[] = new lowered_branch('ne', $this->element_comparison($e), 0, $yes, $no);
			});
		} elseif ($e->has_projected_sentinel()) {
			$this->scoped(fn() => $this->active_result($e, fn() => $this->payload_condition($e, $yes, $no),
				fn($word) => $this->function->instructions[] = new lowered_branch('ne', $word, 0, $yes, $no), branches: true));
		} elseif ($e instanceof ast_binary_expression && ($e->left->has_projected_sentinel() || $e->right->has_projected_sentinel())
			&& in_array($predicate = self::predicate($e->operator), ['eq', 'ne'], true)) {
			$this->scoped(fn() => $this->alternative_comparison($e, $predicate, $yes, $no));
		} else $this->payload_condition($e, $yes, $no);
	}

	/** Lower the ordinary condition after selecting any outer alternative. */
	private function payload_condition(ast_expression $e, lowered_label $yes, lowered_label $no): void
	{
		if (self::record_carrier($e->type_def())) {
			$this->scoped(function () use ($e, $yes, $no) {
				if ($e->source()->flavor === flavor::php && $e->type_def()->result_protocol() !== null) {
					$this->checked_record_payload($e);
					$this->jump($yes);
					return;
				}
				$this->function->instructions[] = new lowered_branch('ne', $this->observe_presence($e), 0, $yes, $no);
			});
			return;
		}
		if ($e instanceof ast_key_comparison && $e->tests_key()) {
			$this->function->instructions[] = new lowered_branch('ne', $this->boxed_key_comparison($e), 0, $yes, $no);
			return;
		}
		if (self::error_type($e->type_def()) !== null) {
			$this->scoped(function () use ($e, $yes, $no) {
				$operand = $this->evaluate_carrier($e);
				if ($operand->storage === carrier_storage::result_word) {
					if ($e->source()->flavor !== flavor::php) {
						$present = $this->carrier_success($operand);
						$has = $this->label('has_value');
						$this->function->instructions[] = new lowered_branch('ne', $present, 0, $has, $no);
						$this->function->instructions[] = $has;
					}
					$value = $this->carrier_word($operand, false);
					if ($e->value_type() === type_float64::instance()) $value = $this->function->define(scalar_opcode::bit_and, [$value, PHP_INT_MAX]);
				} else $value = $this->carrier_success($operand);
				$this->function->instructions[] = new lowered_branch('ne', $value, 0, $yes, $no);
			});
			return;
		}
		if ($this->carrier_name($e->type_def()) !== null) {
			$word = $this->split_truth($this->evaluate_carrier($e)->place(), $e->type_def()->operand_payload());
			$this->function->instructions[] = new lowered_branch('ne', $word, 0, $yes, $no);
			return;
		}
		if ($e instanceof ast_comparison_chain) {
			$this->scoped(function () use ($e, $yes, $no) {
				$left = null;
				foreach ($e->links as $i => $link) {
					$next = $i === array_key_last($e->links) ? $yes : $this->label('compare');
					if ($link->fixed_comparison !== null) {
						$left = $this->branch_fixed_comparison($link, $next, $no, $left);
					} elseif ($link->owner_comparison !== null) {
						$left = $this->branch_owner_comparison($link, $next, $no, $left, $next !== $yes);
					} elseif ($link->numeric_execution === numeric_execution::predicate) {
						$left = $this->branch_numeric_comparison($link, $next, $no, $left);
					} elseif ($link->byte_comparison) {
						$left ??= $this->materialize_string($link->left, $link->left_conversion);
						$right = $this->materialize_string($link->right, $link->right_conversion);
						$word = $this->function->define(scalar_opcode::string_compare, [$left, $right]);
						$this->function->instructions[] = new lowered_branch(self::predicate($link->operator), $word, 0, $next, $no);
						$left = $right;
					} elseif ($link->operator->membership() && $next === $yes && !self::box_kind($link->right->type_def())) {
						$this->typed_membership($link, $yes, $no, $left);
					} else Scalar_Lowering::unsupported($link);
					if ($next !== $yes) $this->function->instructions[] = $next;
				}
			});
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator->membership() && !self::box_kind($e->right->type_def())) {
			$this->scoped(fn() => $this->typed_membership($e, $yes, $no));
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator->membership() && ($kind = self::box_kind($e->right->type_def())) !== null) {
			$this->scoped(function () use ($e, $kind, $yes, $no) {
				$type = $e->right->type_def();
				$key = $this->boxed_input($type, $e->left);
				$table = $this->box_operand($e->right);
				$params = [new cpp_adapter_parameter($type, 'item', cpp_adapter_mode::const_reference),
					new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::const_reference)];
				$out = $this->function->place();
				$this->numeric_recipe(new cpp_inline_adapter('python_contains', $params, type_bool::instance(),
					'return target.python_contains(item);', false, headers: $type->cpp_headers()),
					[new lowered_runtime_argument($kind->value, $key), new lowered_runtime_argument($kind->value, $table)], $out);
				$this->function->instructions[] = new lowered_branch($e->operator === binary_operator::key_not_in ? 'eq' : 'ne',
					$this->function->load($out), 0, $yes, $no);
			});
			return;
		}
		if ($e instanceof ast_not_expression) {
			$this->condition($e->operand, $no, $yes);
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce
			&& $e->left instanceof ast_index_expression && $e->left->coalescing_lookup !== null
			&& in_array($e->type_def(), [type_int64::instance(), type_uint8::instance(), type_bool::instance()], true)) {
			$this->function->instructions[] = new lowered_branch('ne', $this->coalesce_hash_word($e), 0, $yes, $no);
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator->lazy()) {
			[$rhs, $left_yes, $left_no] = $this->lazy_edges($e->operator, $yes, $no);
			$this->condition($e->left, $left_yes, $left_no);
			$this->function->instructions[] = $rhs;
			$this->condition($e->right, $yes, $no);
			return;
		}
		$this->scoped(function () use ($e, $yes, $no) {
			$type = $e->type_def();
			if (Resolved_Value::record_layout($type) === $type) {
				// The condition does not copy an lvalue. A produced value still owns its normal cleanup.
				if ($e->checked_result !== null) $this->checked_record_payload($e);
				elseif ($e instanceof ast_call_expression && $e->reference_origin() !== null) $this->reference($e);
				else $this->record_source($e);
				$this->jump($yes);
				return;
			}
			if (self::opaque_falseable($type) && $type->payload_type instanceof runtime_handle_type && $e->source()->flavor === flavor::php) {
				$this->function->instructions[] = new lowered_branch('ne', $this->native_carrier_presence($e), 0, $yes, $no);
				return;
			}
			if (($type instanceof carrier_type_definition && $type->payload_type->scalar_kind() === value_kind::string) || self::native_scalar_result($type)) {
				$value = $this->native_payload_operand($e);
				$truth = $this->native_truth($type, new lowered_runtime_argument($value->type, $value), cpp_adapter_mode::const_reference, $e->source()->flavor === flavor::php);
				$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $yes, $no);
				return;
			}
			if (self::uses_owner_presence($type)) {
				$this->function->instructions[] = new lowered_branch('ne', $this->observe_presence($e), 0, $yes, $no);
				return;
			}
			if ($e->byte_truth) {
				$slot = $this->string_operand($e);
				$this->function->instructions[] = new lowered_branch('ne', $this->byte_truth($e, $slot), 0, $yes, $no);
				return;
			}
			if ($type->scalar_kind() === value_kind::floating) {
				$operand = new lowered_runtime_argument('float64_bits', $this->float_operand($e));
				$this->function->instructions[] = new lowered_branch('ne', $this->native_truth($type, $operand, cpp_adapter_mode::value), 0, $yes, $no);
				return;
			}
			if ($e instanceof ast_binary_expression && ($predicate = self::predicate($e->operator)) !== null) {
				if (inline_box_type_definition::has_private_packed_history()
					&& ($e->operator === binary_operator::identical || $e->operator === binary_operator::not_identical)
					&& ($e->left->type_def()->scalar_kind() === value_kind::null || $e->right->type_def()->scalar_kind() === value_kind::null)
					&& ($execution = $e->execution_type()) instanceof inline_box_type_definition) {
					$source = $e->left->type_def()->scalar_kind() === value_kind::null ? $e->right : $e->left;
					$present = $this->boxed_present($execution, $this->box_operand($source));
					$this->function->instructions[] = new lowered_branch($predicate, $present, 0, $yes, $no);
					return;
				}
				if ($e->fixed_comparison !== null) {
					$this->branch_fixed_comparison($e, $yes, $no);
					return;
				}
				if ($e->numeric_execution === numeric_execution::predicate) {
					$this->branch_numeric_comparison($e, $yes, $no);
					return;
				}
				if ($e->owner_comparison !== null || (self::error_type($e->left->type_def()) === 'exception'
					&& self::error_type($e->right->type_def()) === 'exception' && in_array($predicate, ['eq', 'ne'], true))) {
					$this->branch_owner_comparison($e, $yes, $no);
					return;
				}
				if ($e->byte_comparison) {
					$cmp = $this->compare_strings($e);
					$this->function->instructions[] = new lowered_branch($predicate, $cmp, 0, $yes, $no);
					return;
				}
				$left_type = $e->left->type_def();
				$right_type = $e->right->type_def();
				if (in_array($predicate, ['eq', 'ne'], true) && $this->carrier_comparison($e, $predicate, $yes, $no)) return;
				if ($e->numeric_execution === numeric_execution::native_word || ($e->peer_equality === null
					&& (($e->left_conversion | $e->right_conversion) & value_conversion::EXTRACT)
					&& ($e->execution_type() === type_int64::instance() || self::word_scalar($e->execution_type())))) {
					$this->function->instructions[] = new lowered_branch('ne', $this->numeric_binary($e), 0, $yes, $no);
					return;
				}
				if (self::box_kind($e->execution_type()) !== null && (($e->left_conversion === value_conversion::identity && $e->right_conversion === value_conversion::identity)
						|| ($e->source()->flavor === flavor::python && in_array($e->operator, [binary_operator::equal, binary_operator::not_equal], true))) && $e->peer_equality === null) {
					$out = $this->function->place();
					$this->boxed_operation($e, $out);
					$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
					return;
				}
				// Preparation selected a literal alternative of an opaque handle result.
				$type = $e->execution_type();
				if ($type->result_protocol()?->payload_type instanceof runtime_handle_type
					&& $type->projection->has_sentinel() && $e->peer_equality === null
					&& in_array($e->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
					$first = $left_type === $type;
					$carrier = $first ? $e->left : $e->right;
					$literal = $first ? $e->right : $e->left;
					if (!$literal instanceof ast_keyword_expression) Scalar_Lowering::unsupported($e);
					$body = $type->lower_prepared_binary($e, $first ? 'carrier' : $literal->word, $first ? $literal->word : 'carrier');
					$recipe = new cpp_inline_adapter('carrier_compare', [new cpp_adapter_parameter($type, 'carrier', cpp_adapter_mode::const_reference)],
						type_bool::instance(), "return $body;", false, headers: $type->cpp_headers(),
						variant: $literal->word . '/' . $e->operator->name);
					$out = $this->function->place();
					$this->numeric_recipe($recipe, [new lowered_runtime_argument('native_result', $this->runtime_carrier_operand($carrier))], $out);
					$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
					return;
				}
				if ($e->peer_equality !== null && ($left_type instanceof carrier_type_definition || $right_type instanceof carrier_type_definition)) {
					$this->prepared_carrier_comparison($e, $yes, $no);
					return;
				}
				if ($left_type !== $right_type || !Lowered_Declarations::integer($left_type)) Scalar_Lowering::unsupported($e);
				$branch = new lowered_branch($predicate, $this->value($e->left), $this->value($e->right), $yes, $no);
			} else $branch = new lowered_branch('ne', $this->value($e), 0, $yes, $no);
			$this->function->instructions[] = $branch;
		});
	}

	/** A fixed outcome still evaluates each reached operand. A chain already evaluated the left operand. */
	private function branch_fixed_comparison(ast_binary_expression $site, lowered_label $yes, lowered_label $no,
		scalar_place|int|string|null $left = null): scalar_place|int|string
	{
		foreach ($left === null ? [$site->left, $site->right] : [$site->right] as $operand) {
			$right = $operand->type_def()->scalar_kind() === value_kind::string
				? $this->string_operand($operand) : $this->comparison_word($operand, value_projection::comparison_type($operand));
		}
		$this->jump($site->fixed_comparison ? $yes : $no);
		return $right;
	}

	/** Preserve the middle snapshot across the success edge, including an identity followed by a None test. */
	private function branch_owner_comparison(ast_binary_expression $site, lowered_label $yes, lowered_label $no,
		scalar_place|lowered_optional_record|int|string|null $left = null, bool $retain = false): scalar_place|lowered_optional_record|int|string
	{
		$predicate = self::predicate($site->operator);
		$comparison = $site->owner_comparison;
		if ($comparison === owner_comparison::left_presence) {
			$present = $left === null ? $this->observe_presence($site->left)
				: $this->slot_presence($left, carrier_storage::of($site->left->type_def()));
			$right = $this->value($site->right);
			$this->function->instructions[] = new lowered_branch($predicate, $present, 0, $yes, $no);
			return $right;
		}
		if ($comparison === owner_comparison::right_presence) {
			$left ??= $this->value($site->left);
			// A later operand can replace the field or local that supplied this view.
			$type = $site->right->type_def();
			$right = $retain && carrier_storage::of($type) === carrier_storage::owner && Lowered_Declarations::owner_kind($type) === builtin_drop::shared
				? new lowered_carrier_operand($site->right, carrier_storage::owner, $this->owner_snapshot(builtin_drop::shared, $site->right))
				: $this->evaluate_carrier($site->right);
			$this->function->instructions[] = new lowered_branch($predicate, $this->carrier_success($right), 0, $yes, $no);
			return $right->slot;
		}
		$first = self::error_type($site->left->type_def());
		$second = self::error_type($site->right->type_def());
		if ($first === 'exception' && $second === 'exception') {
			if ($left === null) {
				$left = $this->native_value_slot('exception');
				$this->function->define(scalar_opcode::error_assign, [$left, $this->error_value($site->left, 'exception')]);
			}
			$op = $comparison === owner_comparison::identity ? scalar_opcode::error_owner_same : scalar_opcode::error_same;
			$right = $this->error_value($site->right, 'exception');
			if ($retain) {
				$snapshot = $this->native_value_slot('exception');
				$this->function->define(scalar_opcode::error_assign, [$snapshot, $right]);
				$right = $snapshot;
			}
		} else {
			if ($first !== null || $second !== null) Scalar_Lowering::unsupported($site);
			$left ??= $this->owner_snapshot(builtin_drop::shared, $site->left);
			$right = $this->owner_snapshot(builtin_drop::shared, $site->right);
			$op = scalar_opcode::owner_same;
		}
		$same = $this->function->define($op, [$left, $right]);
		$this->function->instructions[] = new lowered_branch($predicate, $same, 1, $yes, $no);
		return $right;
	}

	/** Finish the left promotion before the RHS. A chain reuses the original right word before rounding. */
	private function branch_numeric_comparison(ast_binary_expression $site, lowered_label $yes, lowered_label $no, int|string|null $left = null): int|string
	{
		$left ??= $this->numeric_operand_word($site->left, $site->left_conversion, $site->left->value_type());
		$left = $this->promote_word($left, $site->left_conversion);
		$right = $this->numeric_operand_word($site->right, $site->right_conversion, $site->right->value_type());
		$this->function->instructions[] = new lowered_branch(self::predicate($site->operator, $site->execution_type()),
			$left, $this->promote_word($right, $site->right_conversion), $yes, $no);
		return $right;
	}

	/** Snapshot one dispatch subject and send an absent carrier directly to the default clause. */
	private function selection_subject(ast_expression $source, ?lowered_label $default): int|string|scalar_place
	{
		$type = $source->type_def();
		$labels = $type->dispatch_label_type();
		if ($labels === $type && $labels->constant_dispatch() === constant_dispatch::byte_equality) {
			$slot = $this->materialize_string($source);
			return $slot;
		}
		if ($labels === $type) return $this->value($source);
		$carrier = $this->evaluate_carrier($source);
		if ($default === null) return 0;
		$payload = $labels->scalar_kind() === value_kind::string ? $this->string_literal_slot('') : null;
		$present = $this->label('dispatch_payload');
		$this->function->instructions[] = new lowered_branch('ne', $this->carrier_success($carrier), 0, $present, $default);
		$this->function->instructions[] = $present;
		if ($payload === null) return $this->carrier_word($carrier, true);
		$this->transfer_carrier_payload($carrier, $payload);
		return $payload;
	}

	/** Compare prepared case labels in their representation and release the label before entering an arm. */
	private function selection_case(int|string|scalar_place $subject, ast_expression $label, lowered_label $yes, lowered_label $no): void
	{
		if (!$subject instanceof scalar_place) {
			$this->function->instructions[] = new lowered_branch('eq', $subject, $this->value($label), $yes, $no);
			return;
		}
		$this->scoped(function () use ($subject, $label, $yes, $no) {
			$bytes = $this->string_literal_slot(constant_dispatch::string_label_bytes($label));
			$result = $this->function->define(scalar_opcode::string_compare, [$subject, $bytes]);
			$this->function->instructions[] = new lowered_branch('eq', $result, 0, $yes, $no);
		});
	}

	/**
	 * Compare the subject once and evaluate only the matching result.
	 * Stage 3: deliver only the chosen arm to concrete or projected storage.
	 */
	#[Migrated('M10')]
	#[Action('match_value')]
	#[Consumes(Contract::SEMANTIC_VALUE)]
	#[Produces(Contract::PHYSICAL_VALUE)]
	private function write_match(ast_match_expression $e, lowered_label $end, \Closure $write): void
	{
		$conditional = $e->ordered_conditions;
		$targets = [];
		$fallback = $e->fallback ?? throw new \LogicException('Unprepared match dispatch');
		foreach ($e->arms as $i => $arm) {
			$targets[$i] = $this->label($arm->labels ? 'match' : 'match_default');
			if ($arm === $fallback) $default = $targets[$i];
		}
		if (!isset($default)) throw new \LogicException('Match fallback belongs to a different occurrence');
		$type = $e->subject->type_def();
		$value = null;
		if ($type instanceof record_type_definition && $type->declaration instanceof ast_payload_enum_declaration) {
			$layout = $this->declarations->layout($type, $this->function);
			$value = $layout->managed_value ? $this->record_layout_slot($layout) : $this->function->place($layout->name);
		}
		$this->scoped(function () use ($e, $conditional, $targets, $default, $fallback, $value) {
			if ($value !== null) {
				$this->initialize_record_value($value, $e->subject);
				$subject = $this->function->load($this->function->field($value, 'case_tag'));
			} else $subject = $conditional ? 1 : $this->selection_subject($e->subject, count($e->arms) > 1 ? $default : null);
			foreach ($e->arms as $i => $arm) {
				if ($arm === $fallback) continue;
				foreach ($arm->labels as $label) {
					$no = $this->label('check');
					if ($conditional) $this->condition($label, $targets[$i], $no);
					elseif ($value !== null) {
						$case = $label instanceof ast_payload_pattern ? $label->variant : $label->payload_case;
						$this->function->instructions[] = new lowered_branch('eq', $subject, $case->tag, $targets[$i], $no);
					} else $this->selection_case($subject, $label, $targets[$i], $no);
					$this->function->instructions[] = $no;
				}
			}
			$this->jump($default);
		});
		foreach ($e->arms as $i => $arm) {
			$this->function->instructions[] = $targets[$i];
			$this->scoped(function () use ($arm, $value, $write) {
				$pattern = $arm->labels[0] ?? null;
				if ($pattern instanceof ast_payload_pattern) {
					$slots = $this->declarations->payload_enum_slots($pattern->variant);
					foreach ($pattern->bindings as $position => $binding) {
						$this->locals[spl_object_id($binding)] = $this->function->field($value, $slots[$position]->field);
					}
				}
				$write($arm->result, value_conversion::identity);
			});
			$this->jump($end);
		}
	}

	/** Test a materialized value with the type's published truthiness operation. */
	private function native_truth(type_definition $type, lowered_runtime_argument $operand, cpp_adapter_mode $mode, bool $checked = false): string
	{
		$slot = $operand->value;
		if ($type === type_float64::instance() && $operand->kind === 'float64_bits' && !$slot instanceof scalar_place) {
			return $this->convert_word(type_bool::instance(), $type, value_conversion::floating_boolean, $slot);
		}
		if ($slot instanceof scalar_place && carrier_storage::reserved_layout($slot->type) !== null) {
			$out = $this->function->place();
			$this->begin_flow();
			$present = $this->function->define(scalar_opcode::result_present, [$slot]);
			$this->short_selection($present, function () use ($out, $slot) {
				$payload = new scalar_place($slot->name, 'string');
				$this->function->store($out, $this->function->define(scalar_opcode::string_truth, [$payload]));
			}, fn() => $this->function->store($out, 0));
			return $this->function->load($out);
		}
		$word = $slot instanceof scalar_place ? lowered_word_result::tryFrom($slot->type) : null;
		if ($slot instanceof scalar_place && (($slot->type === 'result_string' && $this->authored_text_result())
			|| ($word !== null && $this->authored_word_result($slot->type)))) {
			$test = function (bool $present) use ($slot, $word): string {
				$payload = $this->function->define(scalar_opcode::result_payload, [$slot, (int)$present]);
				if ($word === null) return $this->function->define(scalar_opcode::string_truth, [new scalar_place($payload, 'string')]);
				$conversion = $word === lowered_word_result::floating ? value_conversion::floating_boolean : value_conversion::integer_boolean;
				return $this->convert_word(type_bool::instance(), $word->payload(), $conversion, $payload);
			};
			if ($checked) return $test(false);
			$out = $this->function->place();
			$this->begin_flow();
			$present = $this->function->define(scalar_opcode::result_present, [$slot]);
			$this->short_selection($present, fn() => $this->function->store($out, $test(true)),
				fn() => $this->function->store($out, 0));
			return $this->function->load($out);
		}
		$recipe = Native_Carrier_Recipes::truth($type, $mode, $checked);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$operand], $out);
		return $this->function->load($out);
	}

	/** Test the materialized bytes, leaving the slot available for a value-retaining arm. */
	private function byte_truth(ast_expression $site, scalar_place $slot): string
	{
		if ($slot->type === 'string' && $this->requirements?->provides('text-truth')) {
			$this->requirements->need('text-truth');
			return $this->function->define(scalar_opcode::string_truth, [$slot]);
		}
		return $this->native_truth($site->type_def(), new lowered_runtime_argument($slot->type, $slot), cpp_adapter_mode::const_reference);
	}

	/** Use the same selected Result for the Elvis truth test and the true arm. */
	private function write_result_elvis(scalar_place $slot, ast_ternary_expression $site): void
	{
		$type = $site->type_def();
		if (!$type instanceof carrier_type_definition || !$type->result_protocol()?->has_error_alternative()
			|| $site->condition->type_def() !== $type || $site->true_conversion !== value_conversion::identity) {
			Scalar_Lowering::unsupported($site);
		}
		$this->begin_flow();
		$this->scoped(function () use ($slot, $site, $type) {
			$storage = self::string_result_carrier($type) ? 'result_string' : self::error_type($type);
			if ($storage !== null) $left = $this->error_value($site->condition, $storage);
			else {
				$left = $this->opaque_slot($type);
				$this->write_native_value($left, $type, $site->condition, value_conversion::identity);
			}
			$truth = $this->native_truth($type, new lowered_runtime_argument($left->type, $left), cpp_adapter_mode::const_reference, $site->source()->flavor === flavor::php);
			$yes = $this->label('yes');
			$no = $this->label('no');
			$done = $this->label('selected');
			$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $yes, $no);
			$this->function->instructions[] = $yes;
			$this->function->define(scalar_opcode::error_assign, [$slot, $left]);
			$this->jump($done);
			$this->function->instructions[] = $no;
			$this->scoped(function () use ($slot, $site, $storage, $type) {
				$fallback = $site->when_false;
				if ($fallback->completion() === return_behavior::no_continuation) $this->write_selected_value($slot, $fallback);
				elseif ($storage !== null) {
					$value = $this->error_value($fallback, $storage, $site->false_conversion);
					$this->function->define(scalar_opcode::error_assign, [$slot, $value]);
				} else $this->write_native_value($slot, $type, $fallback, $site->false_conversion);
			});
			$this->function->instructions[] = $done;
		});
	}

	/** In split storage an absent payload is zero. Floating negative zero also tests false. */
	private function split_truth(scalar_place $slot, type_definition $payload): string
	{
		$word = $this->function->load($this->function->field($slot, 'payload'));
		return $payload->scalar_kind() === value_kind::floating
			? $this->native_truth($payload, new lowered_runtime_argument('float64_bits', $word), cpp_adapter_mode::value)
			: $word;
	}

	/** Keep the tested value alive until the selected transfer completes. */
	private function short_selection(int|string $truth, ?\Closure $keep, \Closure $fallback, bool $branches = false): void
	{
		$no = $this->label('fallback');
		$done = $this->label('selected');
		$yes = $keep === null ? $done : $this->label('keep');
		$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $yes, $no);
		if ($keep !== null) {
			$this->function->instructions[] = $yes;
			$this->scoped($keep);
			if (!$branches) $this->jump($done);
		}
		$this->function->instructions[] = $no;
		$this->scoped($fallback);
		if (!$branches) $this->function->instructions[] = $done;
	}

	/** Visit only the selected destination. A short selector tests the place before entering its fallback. */
	private function visit_destination(ast_expression $source, \Closure $visit, ?lowered_label $missing = null, bool $truth = false, ?lowered_label $false = null): void
	{
		if ($source->completion() === return_behavior::no_continuation) {
			$this->discard_expression($source);
		} elseif (self::explicit_selection($source)) {
			$this->write_conditional($source, fn(ast_expression $arm) => $this->visit_destination($arm, $visit, $missing, $truth, $false));
		} elseif ($source instanceof ast_ternary_expression || ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce)) {
			$this->begin_flow();
			$short = $source instanceof ast_ternary_expression;
			$left = $short ? $source->condition : $source->left;
			$right = $short ? $source->when_false : $source->right;
			$fallback = $this->label('fallback');
			$done = $this->label('selected');
			$this->scoped(fn() => $this->visit_destination($left, $visit, $fallback, $short, $short ? null : ($truth ? $missing : $false)));
			$this->jump($done);
			$this->function->instructions[] = $fallback;
			$this->scoped(fn() => $this->visit_destination($right, $visit, $missing, $truth, $false));
			$this->function->instructions[] = $done;
		} else $visit($source, $missing, $truth, $false);
	}

	/** Join stable caller-owned references using the same pointer representation as reference returns. */
	private function selected_reference(ast_expression $source): scalar_place
	{
		$address = null;
		$prefix = $source->access === expression_access::readonly_slot ? 'ref_const_' : 'ref_';
		$this->visit_destination($source, function (ast_expression $leaf, ?lowered_label $missing, bool $truth, ?lowered_label $false) use (&$address, $prefix) {
			$slot = $this->assignable_place($leaf);
			if ($missing !== null) $this->test_destination($leaf, $slot, $missing, $truth);
			if ($false !== null) $this->test_destination($leaf, $slot, $false, true);
			$address ??= $this->function->place($prefix . $slot->type);
			$this->function->store($address, $slot->name);
		});
		return new scalar_place($this->function->load($address), substr($address->type, strlen($prefix)));
	}

	/** Coalescing checks presence. Elvis checks the original value without re-evaluating the receiver. */
	private function test_destination(ast_expression $leaf, scalar_place $slot, lowered_label $missing, bool $truth): void
	{
		$type = $leaf->type_def();
		if (lowered_layout::carrier_layout_name($slot->type)) {
			$word = $truth ? $this->split_truth($slot, $type->operand_payload()) : $this->carrier_presence($slot, false);
		} elseif (Lowered_Declarations::handle($type)) $word = $this->function->define(scalar_opcode::owner_present, [$slot]);
		elseif ($leaf->byte_truth) $word = $this->byte_truth($leaf, $slot);
		elseif (!$truth) $word = $this->function->define(scalar_opcode::result_present, [$slot]);
		else {
			$word = $this->function->load($slot);
			if ($type->scalar_kind() === value_kind::floating) $word = $this->native_truth($type,
				new lowered_runtime_argument('float64_bits', $word), cpp_adapter_mode::value);
		}
		$this->branch_absent($word, $missing);
	}

	/**
	 * Use the prepared operation for this arm, including its own write-back and final conversion.
	 * @param list<ast_storage_write> $steps
	 */
	private function selected_mutation(ast_storage_write $first, array $steps, bool $consume,
		?\Closure $after): int|string
	{
		$branches = $first->branches;
		$last = $steps ? $steps[array_key_last($steps)]->branches ?? $branches : $branches;
		// Compatible locals can share the entire RHS after joining their addresses.
		if (($common = $branches->common_slot) !== null && !$this->integer_element($common->type_def())) {
			$slot = $this->selected_reference($first->selected);
			$type = $common->type_def();
			$value = 0;
			foreach ([$first, ...$steps] as $index => $step) {
				if ($after !== null && $index > 0) $after($index - 1, $value);
				$operation = $step->branches?->operation($common) ?? $step;
				if (!$consume && $this->discard_managed_step($slot, $operation, $type)) continue;
				$value = $this->apply_slot_mutation($operation, $slot, $type);
			}
			return $value;
		}
		$result = $consume ? $this->function->place($this->carrier_name($last->type) ?? 'i64') : null;
		$this->visit_destination($first->selected, function (ast_expression $leaf, ?lowered_label $missing, bool $truth, ?lowered_label $false)
			use ($branches, $last, $steps, $result, $after) {
			$write = $branches->operation($leaf);
			$type = $branches->payload($leaf) ?? $leaf->type_def();
			$deliver = function (int|string $word) use ($result, $leaf, $type, $last) {
				if ($result === null) return;
				$this->function->store($result, $this->convert_word($last->type, $type, $last->conversion($leaf), $word));
			};
			$tail = array_map(fn($step) => $step->branches?->operation($leaf) ?? $step, $steps);
			if ($leaf instanceof ast_index_expression) {
				if (Lowered_Declarations::owned_text_storage($type) !== null) $this->indexed_text_result($write, $leaf, $missing, $truth, $false, $tail);
				else $this->selected_index_word($leaf, $write, $tail, $deliver, $missing, $truth, $false, $after);
				return;
			}
			if ($leaf instanceof prepared_mutation) {
				if ($result === null && (Lowered_Declarations::handle($type) || Lowered_Declarations::owned_text_storage($type) !== null
					|| Resolved_Value::record_layout($type) === $type || vector_storage_kind::of($type) === vector_storage_kind::integers
					|| self::word_hash_storage($type) !== null)) {
					$this->mutation_snapshot($leaf, null, [$write, ...$tail], $missing ?? $false, $truth || $false !== null, $after);
					return;
				}
				$deliver($this->mutation_word($leaf, $result !== null, [$write, ...$tail], $truth ? $missing : $false, $after));
				return;
			}
			if ($result === null && $write instanceof ast_field_assignment && Physical_Storage::symbolic($type, $this->binders)?->integer() === false) {
				$this->projected_member_store($write, null, $tail);
				return;
			}
			$slot = $this->field_write_destination($leaf, $member);
			if ($missing !== null) $this->test_destination($leaf, $slot, $missing, $truth);
			if ($false !== null) $this->test_destination($leaf, $slot, $false, true);
			if ($branches->payload($leaf) !== null) {
				if (carrier_storage::of($leaf->type_def()) === carrier_storage::nullable_text) {
					$this->selected_text_payload($slot, [$write, ...$tail], $after);
					return;
				}
				$slot = $this->function->field($slot, 'payload');
			}
			$word = 0;
			foreach ([$write, ...$tail] as $index => $step) {
				if ($after !== null && $index > 0) $after($index - 1, $word);
				if ($result === null && $this->discard_managed_step($slot, $step, $type)) continue;
				$local = $this->integer_element($type) && $leaf instanceof ast_name_expression ? $leaf->local_binding() : null;
				$word = $this->apply_slot_mutation($step, $slot, $type, $local, $member);
			}
			$deliver($word);
		});
		return $result === null ? 0 : $this->function->load($result);
	}

	/** Commit a managed assignment in the arm that owns the receiver, without copying a discarded owner. */
	private function discard_managed_step(scalar_place $slot, ast_statement $write, type_definition $type): bool
	{
		if (Lowered_Declarations::handle($type)) $this->assign_owner($slot, $write->value, $write->conversion());
		elseif (vector_storage_kind::of($type) === vector_storage_kind::integers || self::word_hash_storage($type) !== null) {
			$this->function->define(scalar_opcode::collection_assign, [$slot, $this->scalar_collection_operand($write->value)]);
		} elseif (Lowered_Declarations::owned_text_storage($type) !== null) {
			if ($write->string_append ?? false) $this->append_string_compound($slot, $write);
			else $this->replace_string($slot, $write->value, $write->conversion(), $write->replacement);
		} elseif (Resolved_Value::record_layout($type) === $type) $this->assign_record($write, $slot);
		else return false;
		return true;
	}

	/** Commit each step back to a reserved text carrier before evaluating the next RHS.
	 * @param list<ast_statement> $writes */
	private function selected_text_payload(scalar_place $slot, array $writes, ?\Closure $after = null): scalar_place
	{
		$text = $this->string_literal_slot('');
		if ($writes[0]->string_append ?? false) $this->function->define(scalar_opcode::result_copy_payload, [$text, $slot]);
		foreach ($writes as $i => $step) {
			if ($step->string_append ?? false) $this->append_string_compound($text, $step);
			else $this->replace_string($text, $step->value, $step->conversion(), $step->replacement);
			$this->function->instructions[] = new lowered_nullable_string_write($slot, $text);
			if ($after !== null) $after($i, $text);
		}
		return $text;
	}

	/**
	 * Keep the selected owner or text alive beyond its branch scope.
	 * @param list<ast_storage_write> $steps
	 */
	private function selected_snapshot(ast_storage_write $first, array $steps, ?\Closure $commit, ?\Closure $after): ?scalar_place
	{
		if (($common = $first->branches->common_slot) !== null) {
			$slot = $this->selected_reference($first->selected);
			$writes = array_map(fn($step) => $step->branches?->operation($common) ?? $step, [$first, ...$steps]);
			return $this->commit_managed_steps($slot, $common->type_def(), $writes, $commit, $after);
		}
		$type = $first->branches->type;
		$text = Lowered_Declarations::owned_text_storage($type) !== null;
		$owner = Lowered_Declarations::handle($type);
		$vector = vector_storage_kind::of($type) === vector_storage_kind::integers;
		$hash = self::word_hash_storage($type);
		if ($commit === null) $result = null;
		elseif ($text) $result = $this->string_literal_slot('');
		elseif ($owner) $result = $this->empty_shared_slot();
		elseif ($vector) $result = $this->open_vector_slot($this->function->place('vector'));
		elseif ($hash !== null) {
			$result = $this->hash_slot($type, $hash);
			$this->function->define(scalar_opcode::hash_init, [$result]);
			$this->guard_native_slot($result);
		} else $result = $this->record_slot($type);
		$this->visit_destination($first->selected, function (ast_expression $leaf, ?lowered_label $missing, bool $truth, ?lowered_label $false)
			use ($first, $steps, $commit, $result, $text, $owner, $vector, $hash, $after) {
			$write = $first->branches->operation($leaf);
			$tail = array_map(fn($step) => $step->branches?->operation($leaf) ?? $step, $steps);
			if ($leaf instanceof ast_index_expression && $text) {
				$value = $this->indexed_text_result($write, $leaf, $missing, $truth, $false, $tail, $after);
			} elseif ($leaf instanceof ast_index_expression && $owner) {
				$value = $this->indexed_owner_result($write, $leaf, $tail, $after, $missing, $truth, $false);
			} elseif ($leaf instanceof prepared_mutation) {
				$value = $this->mutation_snapshot($leaf, $commit, [$write, ...$tail], $missing ?? $false, $truth || $false !== null, $after);
			} else {
				$slot = $this->field_write_destination($leaf);
				if ($missing !== null) $this->test_destination($leaf, $slot, $missing, $truth);
				if ($false !== null) $this->test_destination($leaf, $slot, $false, true);
				if ($text && carrier_storage::of($leaf->type_def()) === carrier_storage::nullable_text) {
					$value = $this->selected_text_payload($slot, [$write, ...$tail], $after);
				} else $value = $this->commit_managed_steps($slot, $leaf->type_def(), [$write, ...$tail], $commit, $after);
			}
			if ($result === null) return;
			if ($text) $this->store_string($result, $value, owned: true);
			elseif ($owner) $this->function->instructions[] = lowered_owner_write::publish($result, false, $value, consume: true);
			elseif ($vector || $hash !== null) $this->function->define(scalar_opcode::collection_move_replace, [$result, $value]);
			else $this->copy_record($result, $value, physical_operation::commit, move_strings: true);
		});
		return $result;
	}

	/** Each selected arm writes the destination before releasing its temporaries. */
	private function write_conditional(ast_selection_expression $site, \Closure $write): void
	{
		$deliver = $write;
		$write = function (ast_expression $arm, int $conversion) use ($deliver) {
			if ($arm->completion() === return_behavior::no_continuation) $this->discard_expression($arm);
			else $deliver($arm, $conversion);
		};
		$this->begin_flow();
		if ($site instanceof ast_match_expression) {
			$end = $this->label('selected');
			$this->write_match($site, $end, $write);
			$this->function->instructions[] = $end;
			return;
		}
		if ($site->when_true === null) {
			// A plain inline record always tests true. Evaluate only the selected source.
			if (!$site->condition->type_def() instanceof record_type_definition) Scalar_Lowering::unsupported($site);
			$this->scoped(fn() => $write($site->condition, $site->true_conversion));
			return;
		}
		$yes = $this->label('yes');
		$no = $this->label('no');
		$done = $this->label('selected');
		$this->condition($site->condition, $yes, $no);
		$this->function->instructions[] = $yes;
		$this->scoped(fn() => $write($site->when_true, $site->true_conversion));
		$this->jump($done);
		$this->function->instructions[] = $no;
		$this->scoped(fn() => $write($site->when_false, $site->false_conversion));
		$this->function->instructions[] = $done;
	}

	/** Full selections deliver an independently evaluated arm. Elvis reuses its tested operand. */
	private static function explicit_selection(ast_expression $source): bool
	{
		return $source instanceof ast_selection_expression && !($source instanceof ast_ternary_expression && $source->when_true === null);
	}

	/** Write required collection arms using their already resolved, identical value type.
	 * @param \Closure(ast_expression): void $write
	 */
	private function write_collection_conditional(ast_selection_expression $source, \Closure $write): void
	{
		$this->write_conditional($source, function (ast_expression $arm, int $conversion) use ($write) {
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($arm);
			$write($arm);
		});
	}

	/** A throwing arm has no value type and never writes the destination. */
	private function write_selected_value(scalar_place $place, ast_expression $value): void
	{
		if ($value->completion() === return_behavior::no_continuation) {
			$this->discard_expression($value);
			return;
		}
		$this->function->store($place, $this->value($value));
	}

	/** Short scalar selection observes the original operand before converting the selected word. */
	private function short_word(ast_ternary_expression $site): string
	{
		$this->begin_flow();
		$type = $site->condition->value_type();
		$target = $site->type_def();
		$result = $this->function->place();
		$conversion = $site->true_conversion;
		if ($conversion & value_conversion::EXTRACT) {
			$slot = $this->carrier_operand($site->condition);
			$word = $this->function->load($this->function->field($slot, 'payload'));
			$conversion &= ~value_conversion::EXTRACT;
		} else $word = $this->word_operand($type, $site->condition, value_conversion::identity);
		$truth = $type->scalar_kind() === value_kind::floating
			? $this->native_truth($type, new lowered_runtime_argument('float64_bits', $word), cpp_adapter_mode::value) : $word;
		$this->short_selection($truth,
			fn() => $this->function->store($result, $this->convert_word($target, $type, $conversion, $word)),
			fn() => $site->when_false->completion() === return_behavior::no_continuation
				? $this->discard_expression($site->when_false)
				: $this->function->store($result, $this->word_operand($target, $site->when_false, $site->false_conversion)));
		return $this->function->load($result);
	}

	/** Commit only the selected value to shared result storage. */
	private function selection(ast_expression $e): string
	{
		if (!$e instanceof ast_selection_expression) return $this->truth_word($e);
		if ($e instanceof ast_ternary_expression && $e->when_true === null && !$e->type_def() instanceof record_type_definition) {
			return $this->short_word($e);
		}
		$this->begin_flow();
		$type = $e->type_def();
		$place = $this->function->place($type instanceof record_type_definition ? $this->declarations->layout($type, $this->function)->name : 'i64');
		if ($type instanceof record_type_definition && $this->initialize_from_optional_record($place, $e)) return $this->function->load($place);
		if ($e instanceof ast_ternary_expression) {
			$this->write_conditional($e, function (ast_expression $arm, int $conversion) use ($place, $type) {
				if ($conversion === value_conversion::identity) {
					$this->write_selected_value($place, $arm);
					return;
				}
				$this->function->store($place, $this->word_operand($type, $arm, $conversion));
			});
			return $this->function->load($place);
		}
		$end = $this->label('selected');
		$this->write_match($e, $end, fn(ast_expression $arm) => $this->write_selected_value($place, $arm));
		$this->function->instructions[] = $end;
		return $this->function->load($place);
	}
}
