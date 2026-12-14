<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select successors directly in condition context and materialize values only at joins. */
trait Lowered_Selection
{
	/** Resolve same-type integer comparisons to signed branch predicates. */
	private static function predicate(binary_operator $op): ?string
	{
		return match ($op) {
			binary_operator::identical, binary_operator::equal => 'eq',
			binary_operator::not_identical, binary_operator::not_equal => 'ne',
			binary_operator::less => 'slt',
			binary_operator::less_equal => 'sle',
			binary_operator::greater => 'sgt',
			binary_operator::greater_equal => 'sge',
			default => null,
		};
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
		if (self::record_carrier($e->type_def())) {
			$this->scoped(function () use ($e, $yes, $no) {
				$slot = $this->optional_record_operand($e);
				$this->function->instructions[] = new lowered_branch('ne', $this->function->load($slot->present), 0, $yes, $no);
			});
			return;
		}
		if ($e instanceof ast_key_comparison && $e->tests_key()) {
			$this->function->instructions[] = new lowered_branch('ne', $this->boxed_key_comparison($e), 0, $yes, $no);
			return;
		}
		if (self::error_type($e->type_def()) !== null) {
			$this->scoped(function () use ($e, $yes, $no) {
				$type = self::error_type($e->type_def());
				$slot = $this->error_value($e, $type);
				if ($type === 'result_int64') {
					$present = $this->function->define(scalar_opcode::result_present, [$slot]);
					$has = $this->label('has_value');
					$this->function->instructions[] = new lowered_branch('ne', $present, 0, $has, $no);
					$this->function->instructions[] = $has;
					$value = $this->function->define(scalar_opcode::result_payload, [$slot]);
				} else $value = $this->function->define(scalar_opcode::error_present, [$slot]);
				$this->function->instructions[] = new lowered_branch('ne', $value, 0, $yes, $no);
			});
			return;
		}
		if (self::carrier_name($e->type_def()) !== null) {
			// Both supported layouts initialize the payload to zero on the absent path.
			$value = $this->carrier_operand($e);
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($this->function->field($value, 'payload')), 0, $yes, $no);
			return;
		}
		if ($e instanceof ast_comparison_chain) {
			$this->scoped(function () use ($e, $yes, $no) {
				[$left_type, , $left] = $this->numeric_input($e->links[0]->left, value_conversion::identity);
				foreach ($e->links as $i => $link) {
					$predicate = self::predicate($link->operator);
					if ($predicate === null || $link->peer_equality !== null) Scalar_Lowering::unsupported($link);
					[$right_type, , $right] = $this->numeric_input($link->right, value_conversion::identity);
					$next = $i === array_key_last($e->links) ? $yes : $this->label('compare');
					if ($link->execution_type() === type_int64::instance()
						&& ($link->left_conversion | $link->right_conversion) === value_conversion::identity) {
						$this->function->instructions[] = new lowered_branch($predicate, $left, $right, $next, $no);
					} elseif ($link->execution_type() === type_float64::instance()
						&& in_array($link->left_conversion, [value_conversion::identity, value_conversion::numeric_floating], true)
						&& in_array($link->right_conversion, [value_conversion::identity, value_conversion::numeric_floating], true)) {
						$result = $this->numeric_binary_values($link, [$left_type, $link->left_conversion, $left],
							[$right_type, $link->right_conversion, $right]);
						$this->function->instructions[] = new lowered_branch('ne', $result, 0, $next, $no);
					} else Scalar_Lowering::unsupported($link);
					if ($next !== $yes) $this->function->instructions[] = $next;
					// The next link observes the original operand even if this one rounded it.
					$left = $right;
					$left_type = $right_type;
				}
			});
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator->membership() && ($kind = self::box_kind($e->right->type_def())) !== null) {
			$this->scoped(function () use ($e, $kind, $yes, $no) {
				$type = $e->right->type_def();
				$key = $this->boxed_input($kind, $e->left);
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
			$rhs = $this->label('rhs');
			$and = $e->operator === binary_operator::logical_and;
			$this->condition($e->left, $and ? $rhs : $yes, $and ? $no : $rhs);
			$this->function->instructions[] = $rhs;
			$this->condition($e->right, $yes, $no);
			return;
		}
		$this->scoped(function () use ($e, $yes, $no) {
			$type = $e->type_def();
			if ($type instanceof record_type_definition && $type->declaration->kind === record_kind::structure) {
				// The condition does not copy an lvalue. A produced value still owns its normal cleanup.
				if ($e instanceof ast_call_expression && $e->reference_origin() !== null) $this->reference($e);
				else $this->record_source($e);
				$this->jump($yes);
				return;
			}
			if (self::opaque_falseable($type) && $type->payload_type instanceof runtime_handle_type && $e->source()->flavor === flavor::php) {
				$this->function->instructions[] = new lowered_branch('ne', $this->native_carrier_presence($e), 0, $yes, $no);
				return;
			}
			if ($type instanceof type_nullable_string) {
				$value = $this->nullable_string_operand($e);
				$truth = $this->native_truth($type, new lowered_runtime_argument($value->type, $value), cpp_adapter_mode::const_reference);
				$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $yes, $no);
				return;
			}
			if (self::native_structured_scalar_result($type)) {
				$value = $this->runtime_carrier_operand($e);
				$truth = $this->native_truth($type, new lowered_runtime_argument($value->type, $value), cpp_adapter_mode::const_reference);
				$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $yes, $no);
				return;
			}
			if ($type instanceof shared_record_type_definition && self::error_type($type) === null) {
				$owner = $e instanceof ast_name_expression ? $this->reference($e) : $this->owner_snapshot(builtin_drop::shared, $e);
				$present = $this->function->define(scalar_opcode::owner_present, [$owner]);
				$this->function->instructions[] = new lowered_branch('ne', $present, 0, $yes, $no);
				return;
			}
			if ($type === type_string::instance() || $type === type_float64::instance()) {
				if ($type === type_string::instance()) {
					if ($e instanceof ast_condition_assignment) {
						if ($e->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($e);
						$source = $this->string_operand($e->value);
						$slot = $this->reference($e->target);
						$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $slot, $source);
					} else $slot = $this->string_operand($e);
					$operand = new lowered_runtime_argument('string', $slot);
					$mode = cpp_adapter_mode::const_reference;
				} else {
					$operand = new lowered_runtime_argument('float64_bits', $e instanceof ast_condition_assignment ? $this->value($e) : $this->float_operand($e));
					$mode = cpp_adapter_mode::value;
				}
				$this->function->instructions[] = new lowered_branch('ne', $this->native_truth($type, $operand, $mode), 0, $yes, $no);
				return;
			}
			if ($e instanceof ast_binary_expression && ($predicate = self::predicate($e->operator)) !== null) {
				if ((($e->left->type_def() instanceof type_exception
					|| $e->left->type_def() instanceof shared_record_type_definition || $e->left->type_def() instanceof unique_record_type_definition) && $e->right->type_def() === type_null::instance())
					|| (($e->right->type_def() instanceof type_exception
					|| $e->right->type_def() instanceof shared_record_type_definition || $e->right->type_def() instanceof unique_record_type_definition) && $e->left->type_def() === type_null::instance())) {
					$owner = $e->left->type_def() === type_null::instance() ? $e->right : $e->left;
					if ($owner === $e->right) $this->value($e->left);
					$borrow = $owner instanceof ast_name_expression || $owner instanceof ast_field_expression
						|| ($owner instanceof ast_call_expression && $owner->reference_origin() !== null);
					if (self::error_type($owner->type_def()) === 'exception') {
						$present = $this->function->define(scalar_opcode::error_present, [$this->error_value($owner, 'exception')]);
					} else {
						$slot = $borrow ? $this->reference($owner)
							: $this->owner_snapshot($owner->type_def() instanceof unique_record_type_definition ? builtin_drop::unique : builtin_drop::shared, $owner);
						$present = $this->function->define(scalar_opcode::owner_present, [$slot]);
					}
					if ($owner === $e->left) $this->value($e->right);
					$this->function->instructions[] = new lowered_branch($predicate, $present, 0, $yes, $no);
					return;
				}
				if (self::error_type($e->left->type_def()) === 'exception' && self::error_type($e->right->type_def()) === 'exception' && in_array($predicate, ['eq', 'ne'], true)) {
					$left = $this->native_value_slot('exception');
					$this->function->define(scalar_opcode::error_assign, [$left, $this->error_value($e->left, 'exception')]);
					$comparison = $e->execution_type() instanceof shared_record_type_definition ? scalar_opcode::error_owner_same : scalar_opcode::error_same;
					$same = $this->function->define($comparison, [$left, $this->error_value($e->right, 'exception')]);
					$this->function->instructions[] = new lowered_branch($predicate, $same, 1, $yes, $no);
					return;
				}
				if ($e->execution_type() instanceof shared_record_type_definition
					&& $e->left->type_def() instanceof shared_record_type_definition && $e->right->type_def() instanceof shared_record_type_definition
					&& self::error_type($e->left->type_def()) === null && self::error_type($e->right->type_def()) === null
					&& in_array($predicate, ['eq', 'ne'], true)) {
					$left = $this->owner_snapshot(builtin_drop::shared, $e->left);
					$right = $this->owner_snapshot(builtin_drop::shared, $e->right);
					$same = $this->function->define(scalar_opcode::owner_same, [$left, $right]);
					$this->function->instructions[] = new lowered_branch($predicate, $same, 1, $yes, $no);
					return;
				}
				if ($e->execution_type() === type_string::instance() && $e->peer_equality === null
					&& self::string_comparison_operand($e->left) && self::string_comparison_operand($e->right)) {
					$cmp = $this->compare_strings($e);
					$this->function->instructions[] = new lowered_branch($predicate, $cmp, 0, $yes, $no);
					return;
				}
				$left_type = $e->left->type_def();
				$right_type = $e->right->type_def();
				if (in_array($predicate, ['eq', 'ne'], true) && $this->carrier_comparison($e, $predicate, $yes, $no)) return;
				if ((($e->left_conversion | $e->right_conversion) & value_conversion::EXTRACT) && $e->peer_equality === null
					&& ($e->execution_type() === type_int64::instance() || self::word_scalar($e->execution_type()))) {
					$this->function->instructions[] = new lowered_branch('ne', $this->numeric_binary($e), 0, $yes, $no);
					return;
				}
				$primitive = static fn(type_definition $t): bool => self::word_scalar($t) || in_array($t, [type_int64::instance(), type_null::instance(), type_string::instance()], true);
				if (($left_type === type_null::instance() && $right_type === $left_type)
					|| ($left_type !== $right_type && in_array($e->operator, [binary_operator::identical, binary_operator::not_identical], true)
						&& $primitive($left_type) && $primitive($right_type))) {
					foreach ([$e->left, $e->right] as $operand) {
						if ($operand->type_def() === type_string::instance()) $this->string_operand($operand);
						elseif ($operand->type_def() === type_float64::instance()) $this->float_operand($operand);
						else $this->value($operand);
					}
					$this->jump((($left_type === $right_type) === ($predicate === 'eq')) ? $yes : $no);
					return;
				}
				if (self::box_kind($e->execution_type()) !== null && (($e->left_conversion === value_conversion::identity && $e->right_conversion === value_conversion::identity)
						|| ($e->source()->flavor === flavor::python && in_array($e->operator, [binary_operator::equal, binary_operator::not_equal], true))) && $e->peer_equality === null) {
					$out = $this->function->place();
					$this->boxed_operation($e, $out);
					$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
					return;
				}
				if ($left_type === $right_type && $left_type === type_bool::instance()) {
					$this->function->instructions[] = new lowered_branch($predicate, $this->value($e->left), $this->value($e->right), $yes, $no);
					return;
				}
				if ($e->execution_type() === type_float64::instance() && $e->peer_equality === null
					&& ($left_type === type_int64::instance() || self::word_scalar($left_type))
					&& ($right_type === type_int64::instance() || self::word_scalar($right_type))) {
					$this->function->instructions[] = new lowered_branch('ne', $this->numeric_binary($e), 0, $yes, $no);
					return;
				}
				if (($left_type instanceof type_result_or_bool_mysqli_result || $right_type instanceof type_result_or_bool_mysqli_result)
					&& in_array($e->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
					$first = $left_type instanceof type_result_or_bool_mysqli_result;
					$carrier = $first ? $e->left : $e->right;
					$literal = $first ? $e->right : $e->left;
					if (!$literal instanceof ast_keyword_expression || !in_array($literal->word, ['true', 'false'], true)) Scalar_Lowering::unsupported($e);
					$type = $carrier->type_def();
					$observed = $e->peer_equality?->observation;
					$operand = $observed === null ? 'carrier' : $type->lower_result_observation($observed, 'carrier');
					$body = $type->lower_prepared_binary($e, $first ? $operand : $literal->word, $first ? $literal->word : $operand);
					$recipe = new cpp_inline_adapter('carrier_compare', [new cpp_adapter_parameter($type, 'carrier', cpp_adapter_mode::const_reference)],
						type_bool::instance(), "return $body;", false, headers: $type->cpp_headers());
					$out = $this->function->place();
					$this->numeric_recipe($recipe, [new lowered_runtime_argument('result_or_bool_mysqli_result', $this->runtime_carrier_operand($carrier))], $out);
					$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
					return;
				}
				if ($e->peer_equality !== null && ($left_type instanceof carrier_type_definition || $right_type instanceof carrier_type_definition)) {
					$this->prepared_carrier_comparison($e, $yes, $no);
					return;
				}
				if ((self::narrow_integer($left_type) || self::narrow_integer($right_type) || $left_type === type_uint8::instance() || $right_type === type_uint8::instance())
					&& (self::narrow_integer($left_type) || in_array($left_type, [type_uint8::instance(), type_int64::instance()], true))
					&& (self::narrow_integer($right_type) || in_array($right_type, [type_uint8::instance(), type_int64::instance()], true))) {
					$left = $this->value($e->left);
					$right = $this->value($e->right);
					if ($left_type !== $right_type && in_array($e->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
						$this->jump($e->operator === binary_operator::identical ? $no : $yes);
					} else {
						// Every supported width is represented by its exact mathematical value in i64.
						$this->function->instructions[] = new lowered_branch($predicate, $left, $right, $yes, $no);
					}
					return;
				}
				if (!Lowered_Declarations::integer($e->left->type_def()) || $e->left->type_def() !== $e->right->type_def()) Scalar_Lowering::unsupported($e);
				$branch = new lowered_branch($predicate, $this->value($e->left), $this->value($e->right), $yes, $no);
			} else $branch = new lowered_branch('ne', $this->value($e), 0, $yes, $no);
			$this->function->instructions[] = $branch;
		});
	}

	/** Snapshot one dispatch subject and send an absent carrier directly to the default clause. */
	private function selection_subject(ast_expression $source, ?lowered_label $default): int|string|scalar_place
	{
		$type = $source->type_def();
		$labels = $type->dispatch_label_type();
		if ($labels === $type && $labels->constant_dispatch() === constant_dispatch::byte_equality) {
			$slot = $this->function->place('string');
			$this->initialize_string($slot, $source);
			return $slot;
		}
		if ($labels === $type) return $this->value($source);
		$result = self::string_result_carrier($type) ? 'result_string' : self::error_type($type);
		if ($type instanceof type_nullable_string || in_array($result, ['result_int64', 'result_string'], true)) {
			$carrier = $result === null ? $this->nullable_string_operand($source) : $this->error_value($source, $result);
			if ($default === null) return 0;
			$payload = $labels === type_string::instance() ? $this->string_literal_slot('') : null;
			$present = $this->label('dispatch_payload');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->define(scalar_opcode::result_present, [$carrier]), 0, $present, $default);
			$this->function->instructions[] = $present;
			if ($payload === null) return $this->function->define(scalar_opcode::result_payload, [$carrier]);
			$this->function->define(scalar_opcode::result_copy_payload, [$payload, $carrier]);
			return $payload;
		}
		if (self::carrier_name($type) === null) Scalar_Lowering::unsupported($source);
		$carrier = $this->carrier_operand($source);
		if ($default === null) return 0;
		$present = $this->label('dispatch_payload');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($this->function->field($carrier, 'present')), 0, $present, $default);
		$this->function->instructions[] = $present;
		return $this->function->load($this->function->field($carrier, 'payload'));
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

	/** Compare the subject once and evaluate only the matching result. */
	private function write_match(ast_match_expression $e, lowered_label $end, \Closure $write): void
	{
		$conditional = ast_match_expression::is_condition_subject($e->subject);
		$targets = [];
		$fallback = null;
		foreach ($e->arms as $i => $arm) {
			$targets[$i] = $this->label($arm->labels ? 'match' : 'match_default');
			if (!$arm->labels) $fallback = $i;
		}
		// Preparation proves the remaining cases select the last arm of a default-free match.
		$fallback ??= array_key_last($e->arms);
		$default = $targets[$fallback];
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
				if ($i === $fallback) continue;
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
					foreach ($pattern->bindings as $position => $binding) {
						[$field] = Lowered_Declarations::payload_enum_field($binding->type_def(), $position);
						$this->locals[spl_object_id($binding)] = $this->function->field($value, $field);
					}
				}
				$write($arm->result, value_conversion::identity);
			});
			$this->jump($end);
		}
	}

	/** Test a materialized value with the type's published truthiness operation. */
	private function native_truth(type_definition $type, lowered_runtime_argument $operand, cpp_adapter_mode $mode): string
	{
		$recipe = new cpp_inline_adapter('truth', [new cpp_adapter_parameter($type, 'value', $mode)], type_bool::instance(),
			'return ' . $type->lower_cpp_condition('value') . ';', false, headers: $type->condition_headers());
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$operand], $out);
		return $this->function->load($out);
	}

	/** Use the same selected Result for the Elvis truth test and the true arm. */
	private function write_result_elvis(scalar_place $slot, ast_ternary_expression $site): void
	{
		$type = $site->type_def();
		if (!$type instanceof carrier_type_definition || $type->family !== 'result'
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
			$truth = $this->native_truth($type, new lowered_runtime_argument($left->type, $left), cpp_adapter_mode::const_reference);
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
				if ($fallback instanceof ast_throw_expression) $this->write_selected_value($slot, $fallback);
				elseif ($storage !== null) {
					$value = $this->error_value($fallback, $storage, $site->false_conversion);
					$this->function->define(scalar_opcode::error_assign, [$slot, $value]);
				} else $this->write_native_value($slot, $type, $fallback, $site->false_conversion);
			});
			$this->function->instructions[] = $done;
		});
	}

	/** Each selected arm writes the destination before releasing its temporaries. */
	private function write_conditional(ast_ternary_expression|ast_match_expression $site, \Closure $write): void
	{
		$this->begin_flow();
		if ($site instanceof ast_match_expression) {
			$end = $this->label('selected');
			$this->write_match($site, $end, $write);
			$this->function->instructions[] = $end;
			return;
		}
		if ($site->when_true === null) Scalar_Lowering::unsupported($site);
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

	/** Write required vector arms using their already resolved, identical value type.
	 * @param \Closure(ast_expression): void $write
	 */
	private function write_vector_conditional(ast_ternary_expression $source, \Closure $write): void
	{
		$this->write_conditional($source, function (ast_expression $arm, int $conversion) use ($write) {
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($arm);
			$write($arm);
		});
	}

	/** A throwing arm has no value type and never writes the destination. */
	private function write_selected_value(scalar_place $place, ast_expression $value): void
	{
		if ($value instanceof ast_throw_expression) {
			$this->function->define(scalar_opcode::error_throw, [$this->error_value($value->operand, 'exception')]);
			return;
		}
		$this->function->store($place, $this->value($value));
	}

	/** Commit only the selected value to shared result storage. */
	private function selection(ast_expression $e): string
	{
		$this->begin_flow();
		$type = $e->type_def();
		$place = $this->function->place($type instanceof record_type_definition ? $this->declarations->layout($type, $this->function)->name : 'i64');
		if ($e instanceof ast_ternary_expression && $e->when_true !== null) {
			$this->write_conditional($e, function (ast_expression $arm, int $conversion) use ($place, $type) {
				if ($conversion === value_conversion::identity || $arm instanceof ast_throw_expression) {
					$this->write_selected_value($place, $arm);
					return;
				}
				$this->function->store($place, $this->word_operand($type, $arm, $conversion));
			});
			return $this->function->load($place);
		}
		$end = $this->label('selected');
		if ($e instanceof ast_match_expression) {
			$this->write_match($e, $end, fn(ast_expression $arm) => $this->write_selected_value($place, $arm));
		} else {
			$yes = $this->label('yes');
			$no = $this->label('no');
			if ($e instanceof ast_ternary_expression) {
				if ((!self::word_scalar($e->condition->type_def()) && $e->condition->type_def() !== type_int64::instance())
					|| !in_array($e->true_conversion, [value_conversion::identity, value_conversion::boolean_integer], true)) Scalar_Lowering::unsupported($e);
				$saved = $this->value($e->condition);
				$this->function->instructions[] = new lowered_branch('ne', $saved, 0, $yes, $no);
			} else $this->condition($e, $yes, $no);
			$this->function->instructions[] = $yes;
			$this->scoped(fn() => $this->function->store($place, $e instanceof ast_ternary_expression ? $saved : 1));
			$this->jump($end);
			$this->function->instructions[] = $no;
			$this->scoped(fn() => $this->function->store($place, $e instanceof ast_ternary_expression ? ($e->false_conversion === value_conversion::identity
				? $this->value($e->when_false) : $this->word_operand($type, $e->when_false, $e->false_conversion)) : 0));
		}
		$this->function->instructions[] = $end;
		return $this->function->load($place);
	}
}
