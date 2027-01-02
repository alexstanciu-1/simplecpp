<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolves call targets and binds arguments in source order.
 * Stage 3. Converge ordinary and generic calls on one resolved target and argument contract.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::CONVERSIONS, Responsibility::EVALUATION)]
#[MigrationPending('M09')]
trait Preparation_Calls
{
	/**
	 * Resolve only the published signature, then validate and convert arguments in source order.
	 * Stage 3. Converge ordinary and generic calls on one resolved target and argument contract.
	 */
	#[Action('call')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function call(ast_call_expression $call, ?string $initializing = null, ?dependency_use $async_use = null): void
	{
		if ($this->observation_calls !== null) $this->observation_calls[] = $call;
		if ($call instanceof ast_file_call) {
			$symbol = $this->symbols->entry('file:' . $call->path);
			$this->dependencies?->watch_call($symbol, $this->owner);
			$function = $symbol->declaration();
			if (!$function instanceof ast_file_body) throw new diagnostic($call->source(), $call->byte_start(), 'Missing selected file body: ' . $call->path);
			if ($call->once && $function->return_type_def()->return_behavior() !== return_behavior::no_value) {
				throw new diagnostic($call->source(), $call->byte_start(), 'require_once requires a void file body');
			}
			if ($this->enclosing_lambda !== null) $this->dependencies?->closure_call($this->enclosing_lambda, $symbol);
			$this->source_call($call, $symbol, $function, $initializing);
			return;
		}
		if ($call instanceof ast_provider_call) {
			$provider = $call->source()->expressions->providers[$call->name];
			if ($provider instanceof Pipe_Provider && $provider->collecting) {
				$types = [];
				foreach ($call->arguments as $capture) {
					$local = $this->find_local($capture->name) ?? throw new diagnostic($call->source(),$capture->byte_start(),'Expected local provider capture: ' . $capture->name);
					$types[] = $local->type_def()->name;
				}
				$provider->generate($call,$types,$this->symbols);
			}
			$factory = $provider->bind($call->syntax,$this->symbols,$call);
			$symbol = $this->symbols->entry('func:' . ltrim($factory,'\\'));
			$function = $symbol->declaration();
			if (!$function instanceof ast_function_declaration || $function->is_implicit_entry || $function->parent instanceof ast_method_owner) {
				throw new diagnostic($call->source(),$call->byte_start(),'Unknown provider factory: ' . $factory);
			}
			if ($function->returns_reference) throw new diagnostic($call->source(),$call->byte_start(),'Provider factory must return an owned value');
			foreach ($function->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value) throw new diagnostic($call->source(),$call->byte_start(),'Provider captures require value parameters');
			}
			foreach ($call->arguments as $capture) {
				if ($this->find_local($capture->name) === null) throw new diagnostic($call->source(),$capture->byte_start(),'Expected local provider capture: ' . $capture->name);
			}
			$this->dependencies?->watch_call($symbol,$this->owner);
			if ($this->enclosing_lambda !== null) $this->dependencies?->closure_call($this->enclosing_lambda,$symbol);
			$this->source_call($call,$symbol,$function,$initializing,async_use: $async_use);
			return;
		}
		if ($call instanceof ast_parallel_expression) {
			if (!type_registry::HAS_MT_SEGMENTS && !$call->root()->type_availability->caller_vector_segment) {
				throw new diagnostic($call->source(), $call->byte_start(), 'MT segments unavailable in this runtime');
			}
			$this->joined_batch($call, $initializing);
			return;
		}
		if ($call->qualifier === call_qualifier::stored_value) {
			$this->value($call->receiver, $initializing);
			$type = $call->receiver->type_def();
			if (!($type instanceof stored_callable_source)) throw new diagnostic($call->source(), $call->byte_start(), 'Invocation requires an owned callable: ' . $call->name);
			$this->dependencies?->invocation($this->owner, $this->enclosing_lambda ?? $this->owner, $type);
			$signature = $type->invocation_signature();
			$call->settle_callable_call(null, $signature, $this->bind_arguments($call, $signature, $initializing));
			return;
		}
		$type_symbol = null;
		$class = null;
		if ($call->source()->flavor === flavor::python && $call->receiver === null && $call->member_separator === null) {
			$type_symbol = $this->symbols->entry($call->lexical_root()->type_key($call->name));
			$this->dependencies?->watch($type_symbol, $this->owner);
			$candidate = $type_symbol->declaration();
			if ($candidate instanceof ast_record_declaration && $candidate->kind === record_kind::class_type) {
				$class = $candidate;
			}
		}
		$binding = null;
		if ($call->receiver === null && $call->member_separator === null
			&& ($call->qualifier === call_qualifier::local || ($call->qualifier === call_qualifier::ordinary && $call->source()->flavor !== flavor::php))) {
			$binding = ($this->has_lambda_local || $call->qualifier === call_qualifier::local)
				? $this->find_local($call->name) : ($this->local_frames[0][$call->name] ?? null);
		}
		$type = $binding?->type_def();
		$signature = $type instanceof callable_signature_source ? $type->invocation_signature()
			: ($type instanceof callback_view_type ? $type->signature : null);
		if ($signature instanceof callback_type_definition && $this->find_local($call->name) === $binding) {
			if ($class !== null) $this->ambiguous_construction($call);
			$this->name_lookups++;
			$target = $type instanceof lambda_type_definition ? $binding->initializer : $signature;
			$call->settle_callable_call($binding, $signature, $this->bind_arguments($call, $target, $initializing),
				ordinary: $this->requirements && $binding->ordinary_storage());
			if ($target instanceof ast_lambda_expression) {
				$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $target);
				if (Generic_Policy::projected_locals() && $call->qualifier === call_qualifier::local
					&& $signature->variadic_slot === null && $signature->reference_origin === null
					&& Type_Resolution::lexical_value_transport($signature->result)
					&& array_all($signature->inputs, Type_Resolution::lexical_value_transport(...))
					&& Type_Resolution::lexical_capture_transport($target)) {
					$target->settle_lexical_capture_call();
				}
				if (Generic_Policy::projected_locals() && $call->source()->flavor === flavor::php
					&& $call->qualifier === call_qualifier::local && $binding instanceof ast_local_declaration
					&& $binding->type_reference === null && !$type->has_capture && !$type->has_defaults
					&& $signature->result->signed_word_scalar() && $signature->reference_origin === null
					&& $signature->variadic_slot === null && count($signature->inputs) === 1
					&& $signature->input_mode(0) === passing_mode::value
					&& ($input = library_collection::authored($signature->inputs[0])) !== null
					&& $input->collection_key() === null && $input->collection_element()->signed_word_scalar()) {
					$target->settle_direct_collection_call();
				}
			} elseif (!($type instanceof callback_view_type)) $this->dependencies?->invocation($this->owner, $this->enclosing_lambda ?? $this->owner, $type);
			if ($target instanceof ast_lambda_expression && $target->borrowed_writes !== []) {
				$this->invalidate_references($call, $target->borrowed_writes);
			}
			return;
		}
		if ($call->qualifier === call_qualifier::local) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Invocation requires a typed callable local: ' . $call->name);
		}
		if ($call->qualifier === call_qualifier::lexical_parent) {
			$this->ancestor_call($call, $call->name, null, $initializing);
			return;
		}
		$receiver = $call->receiver;
		if ($receiver !== null) {
			$separator = strrpos($call->name, '\\');
			$member = $separator === false;
			if (!$member && $receiver instanceof ast_name_expression) {
				$member = $this->has_receiver($receiver);
			}
			if ($member) {
				$name = $separator === false ? $call->name : substr($call->name, $separator + 1);
				$static = $call->expression_qualified();
				if ($static) $record = $this->static_qualifier($receiver, $initializing, $call->source()->flavor === flavor::php);
				else {
					if (!$call instanceof ast_collection_call) $this->value($receiver, $initializing);
					$type = $receiver->type_def();
					if ($call->member_separator === token_kind::member
						&& !($name === 'error' && $type->result_protocol()?->has_error_alternative())) {
						$receiver->prepare_member_borrow();
					}
					$record = $receiver->member_type();
					$record = $record->receiver_record() ?? $record;
				}
				if ($call->generic_arguments !== [] && (!$record instanceof record_type_definition || $record->declaration->generic_origin === null)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic method: ' . $name);
				}
				if (!$static && ($reader = $call->root()->type_availability->json_pull_reader_operation($record, $name)) !== null) {
					$dot = in_array($call->source()->flavor, [flavor::js, flavor::python], true);
					if ($call->member_separator !== ($dot ? token_kind::dot : token_kind::member)) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Native receiver methods use -> in PHP/C++ and . in JS/Python');
					}
					$this->runtime_call($call, $reader, $receiver);
					return;
				}
				if (!$static && $call->member_separator === token_kind::member) {
					$availability = $call->root()->type_availability;
					$flavor = $call->source()->flavor;
					$operation = in_array($name, ['renew', 'step', 'close'], true) ? $availability->process_channel_operation($record, $name, $flavor) : null;
					$operation ??= $availability->mysqli_member($record, $name, $flavor, 'method');
					if ($operation !== null) {
						$this->runtime_call($call, $operation, $receiver);
						return;
					}
				}
				if ($record instanceof record_type_definition || $record instanceof enum_type_definition) {
					if ($call->source()->flavor === flavor::cpp && $call->member_separator === token_kind::dot) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Struct methods use -> in the C++ flavor');
					}
					$inferred = $family = null;
					if ($record instanceof record_type_definition) {
						$family = $record->declaration->generic_origin;
						if (Collection_Roles::standard($record, Generic_Capabilities::MAP) && !$call instanceof ast_collection_call) {
							if ($record->application?->weak_cache && !$static && !$call instanceof ast_named_call && $call->generic_arguments === []) {
								if ($name === 'lock' && count($call->arguments) === 1) {
									$this->require_weak_cache_write($call, $receiver);
									$call->settle_runtime($this->map_lookup($call, $receiver, $call->arguments[0], $initializing));
									return;
								}
								if ($name === 'has' && count($call->arguments) === 1) {
									$inner = $this->collection_call($call, $receiver, 'live_has', $call->arguments, $initializing);
									$call->settle_runtime(new runtime_function($name, [$inner->arguments[0]->type_def()], type_registry::boolean(), '', ''));
									return;
								}
								if ($name === 'prune_expired' && !$call->arguments) {
									$this->require_weak_cache_write($call, $receiver);
									$method = Resolved_Value::shared_payload($record->application->arguments[1]) !== null
										? 'live_prune_owned_keys' : 'live_prune';
									$this->collection_call($call, $receiver, $method, [], $initializing);
									$call->settle_runtime(new runtime_function($name, [], type_registry::integer(), '', ''));
									return;
								}
							}
							$provider = $receiver instanceof ast_this_expression && $call->lexical_root()->type_availability->source_collection === 'hash';
							if (!$provider && ($record->application?->weak_cache || str_starts_with($name, 'cache_')
								|| in_array($name, ['live_has', 'live_count', 'live_prune', 'live_prune_owned_keys', 'reserve_storage', 'put_storage', 'remove_position', 'prune_storage'], true))) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $record->diagnostic_name() . '::' . $name);
							}
						}
						if ($family?->standard_family !== null && !$call instanceof ast_collection_call) {
							$profile = $call->root()->type_availability;
							if (!$profile->explicit_collections && $profile->source_collection === null && $family->method($name)
								&& !isset($profile->collection_methods[$family->standard_family][$name])) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $record->diagnostic_name() . '::' . $name);
							}
							if (!$static && ($family->role_mask & Generic_Capabilities::POSITIONAL) && $name === 'compact'
								&& !$call->arguments && !$call->generic_arguments) {
								$zero = new ast_integer_expression($call->start, $call->end);
								$zero->attach($call);
								$zero->settle_integer(0);
								$inner = new ast_collection_call($call->start, $call->end, $name, token_kind::member, [$zero], $receiver);
								$inner->attach($call);
								$target = $record->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $inner);
								if ($target instanceof generic_call_binding) {
									Readonly_Access::write($receiver, true);
									$this->retain_member_place($receiver);
									$inner->settle_function($target, [value_conversion::identity]);
									$call->select_collection_call($inner);
									$call->settle_function($target, []);
									return;
								}
							}
						}
						if (!$static && $call->generic_arguments === [] && $family !== null
							&& ($template = $family->method($name)) !== null && $template->generic_parameters !== []) {
							$this->dependencies?->watch($this->symbols->entry($family->symbol_key()), $this->owner);
							if ($call instanceof ast_unpacked_call) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Generic methods require fixed arguments: ' . $name);
							}
							$inferred = $this->infer_first_generic_argument($call, $template, $initializing);
						}
						$symbol = $record->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $call, $inferred);
					} else {
						$symbol = $this->symbols->entry('method:' . $record->name . '::' . $name);
					}
					$binding = $symbol instanceof generic_call_binding ? $symbol : null;
					if ($binding) $symbol = $binding->generic_family;
					if ($symbol !== null) $this->dependencies?->watch($symbol, $this->owner,
						$call instanceof ast_named_call ? Dependency_Watches::PARAMETER_NAMES : 0);
					$method = $symbol?->declaration();
					// Installed fields can publish members without a generated native collection type.
					if ($method === null && !$static && $record instanceof record_type_definition && $call->member_separator === token_kind::dot
						&& ($published = library_collection::authored($record) ?? Type_Resolution::published_collection($record)) !== null) {
						$availability = $call->root()->type_availability;
						$key = $call->source()->flavor->name . ':' . $published->name . ':' . $name;
						$installed = $record->source_arguments() ? $availability->runtime_field_member($key) : null;
						$binding = $installed ?? runtime_functions::resolve($key);
						if ($binding instanceof runtime_function && ($installed !== null || Collection_IO::published($binding, $availability))) {
							$this->runtime_call($call, $binding, $receiver);
							return;
						}
					}
					if ($method === null && !$static && $record instanceof record_type_definition && $record->exception_descendant()) {
						$binding = type_registry::exception()->runtime_method($name);
						if ($binding !== null) {
							if ($receiver instanceof ast_this_expression) $this->constructor_initialization?->complete($call);
							$this->runtime_call($call, $binding);
							return;
						}
					}
					if ($method === null || $method->is_constructor()) {
						$owner = $record instanceof record_type_definition && $record->application?->origin->standard_family !== null
							? $record->diagnostic_name() : $record->name;
						throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $owner . '::' . $name);
					}
					$static_interface = $static && $record instanceof record_type_definition && $record->declaration->kind === record_kind::interface_type;
					if ($static_interface && Resolved_Value::storage_mode($receiver->type_def()) === value_storage_mode::weak) {
						throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Lock the weak interface qualifier before calling a static contract');
					}
					$interface_dispatch = $static_interface || (!$static && $record instanceof record_type_definition && $record->interface_dispatch($name));
					if ($static !== $method->is_static) {
						$message = $static ? 'Expression-qualified call requires a static method: ' : 'Static method requires a type-qualified call: ';
						throw new diagnostic($call->source(), $call->byte_start(), $message . $method->name());
					}
					if (!$static) {
						$this->retain_member_place($receiver);
						$projection = $record instanceof record_type_definition ? ($record->declaration->generic_origin->installed[$name]->record ?? null) : null;
						if ($family && Collection_Roles::is_sparse_cursor_provider($family)) {
							$observes = $call instanceof ast_collection_call && $call->parent instanceof ast_foreach_statement
								&& Collection_Roles::sparse_traversal_observation($family, $name);
						} else $observes = $projection ? !$projection->mutates_receiver : ($family && Collection_Roles::source_observation($family, $name));
						if (!$observes) {
							$live = !$call instanceof ast_collection_call && $method->supports_scoped_borrow()
								&& $method->variadic_slot() === null ? ast_writable_element::projection($receiver) : null;
							Readonly_Access::write($receiver, true, borrow: $live);
							if (($projection || $family?->standard_family) && !$call instanceof ast_collection_call && $receiver instanceof ast_name_expression) {
								$this->require_collection_available($call, $receiver->local_binding());
							}
						}
						if ($receiver instanceof ast_this_expression) $this->constructor_initialization?->complete($call);
					}
					$this->source_call($call, $symbol, $method, $initializing,
						called: $static && !$static_interface ? $record->declaration : null, inferred: $inferred, binding: $binding);
					if (!$static && $observes && $call instanceof ast_collection_call && Collection_Roles::standard($record, 0)) {
						$call->settle_observation();
					}
					if (!$static && !$observes && ($live !== null || $call->receiver_access === record_access::inline) && !$call instanceof ast_collection_call) {
						$this->prepare_inline_method_receiver($call, $method, $receiver);
					}
					$call->interface_dispatch = $interface_dispatch;
					return;
				}
				$key = $call->source()->flavor->name . ':' . $receiver->member_type()->name . ':' . $name;
				if ($name === 'construct_repeated' && $receiver->member_type() instanceof buffer_type_definition
					&& !$call->lexical_root()->type_availability->buffer_operations) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Unknown buffer method construct_repeated');
				}
				$runtime = $receiver->member_type()->runtime_method($name)
					?? $call->root()->type_availability->runtime_field_member($key) ?? runtime_functions::resolve($key);
				if ($runtime === null) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Member calls: unknown method ' . $name . ' on ' . $receiver->type_def()->name);
				}
				if ($runtime->receiver_method || ($runtime instanceof runtime_function && $runtime->free_receiver)) {
					$expected = in_array($call->source()->flavor, [flavor::js, flavor::python], true) ? token_kind::dot : token_kind::member;
					if ($call->member_separator !== $expected) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Native receiver methods use -> in PHP/C++ and . in JS/Python');
					}
				}
				elseif ($call->member_separator === token_kind::member) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Arrow method call requires a struct or collection receiver');
				}
				$this->runtime_call($call, $runtime);
				if ($receiver->member_type() instanceof weak_identity_provider) $this->dependencies?->use_weak_identity($this->owner);
				return;
			}
		}
		$this->name_lookups++;
		$file = $call->lexical_root();
		if ($call->member_separator === token_kind::scope) {
			$this->qualified_call($call, $call->name, $initializing, true);
			return;
		}
		$key = $file->function_key($call->name);
		$symbol = $file->type_availability->imported($key)?->entry ?? $this->symbols->entry($key);
		$function = $symbol->declaration();
		$uses = $call instanceof ast_named_call ? Dependency_Watches::PARAMETER_NAMES : 0;
		if ($function instanceof ast_function_declaration && $function->is_generic_template()) {
			$this->dependencies?->watch($symbol, $this->owner, $uses);
			$this->generic_call($call, $symbol, $function, $initializing);
			return;
		}
		if ($call->generic_arguments !== [] && $function instanceof ast_function_declaration) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
		}
		if ($function instanceof ast_function_declaration && $this->enclosing_lambda === null) {
			$this->dependencies?->watch_call($symbol, $this->owner, $uses);
		} else {
			$this->dependencies?->watch($symbol, $this->owner, $uses);
			if ($function instanceof ast_function_declaration) $this->dependencies?->closure_call($this->enclosing_lambda, $symbol);
		}
		if ($class !== null && $function instanceof ast_function_declaration) $this->ambiguous_construction($call);
		if (!($function instanceof ast_function_declaration)) {
			// PHP has distinct type qualification. C++ and JS first try an existing namespace function.
			if ($call->source()->flavor !== flavor::php && ($last = strrpos($call->name, '\\')) > 0) {
				$qualified = substr($call->name, 0, $last) . '::' . substr($call->name, $last + 1);
				if ($this->qualified_call($call, $qualified, $initializing, false)) return;
			}
			if ($call->unpacked ?? false) throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires a variadic target');
			$runtime = $file->type_availability->imported($key)
				?? $file->type_availability->runtime_function($file->runtime_function_key($call->name, $key), $file->source()->flavor);
			if ($runtime !== null && $class !== null && $file->type_availability->allows_call($runtime)) {
				$this->ambiguous_construction($call);
			}
			if ($runtime !== null && $class === null) {
				if ($call->generic_arguments !== [] && !$runtime instanceof json_decoder_contract) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
				}
				if (!($runtime instanceof inferred_runtime_factory) && !$file->type_availability->allows_call($runtime)) {
					throw new diagnostic($call->source(), $call->byte_start(),
						$file->type_availability->unavailable_call($call->name, $runtime));
				}
				if ($runtime instanceof collection_fill_factory) {
					if ($call instanceof ast_named_call) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
					if (count($call->arguments) !== 2) throw new diagnostic($call->source(), $call->byte_start(), $runtime->name . ' requires a count and fill value');
					$fill = $call->arguments[1];
					$this->value($fill, $initializing);
					if (($vector = Type_Resolution::standard_collection($runtime->family, $fill->type_def(), null,
						$call, $this->symbols, $this->owner, $this->dependencies))) {
						$this->value($call->arguments[0], $initializing);
						$literal = new ast_collection_expression($call->start, $call->end);
						$literal->attach($call);
						$this->literal($literal, $vector, $initializing);
						self::initializer_call($literal, 'resize', $call->arguments, $this->symbols, $this->owner, $this->dependencies);
						$call->settle_runtime(new prepared_collection_factory($runtime->name, $literal));
						return;
					}
					$binding = $runtime->bind($fill->type_def());
					if ($binding === null) throw new diagnostic($fill->source(), $fill->byte_start(), 'Unsupported ' . $runtime->name . ' element type');
					$this->runtime_call($call, $binding, $fill);
					return;
				}
				if ($runtime === runtime_factory::in_array) {
					$this->collection_membership($call);
					return;
				}
				if ($runtime === runtime_factory::entry_arguments || $runtime === runtime_factory::entry_mixed_arguments) {
					$vector = Type_Resolution::standard_collection('vector', type_registry::string(), null,
						$call, $this->symbols, $this->owner, $this->dependencies);
					if ($vector === null) throw new diagnostic($call->source(), $call->byte_start(), $call->name . ' requires the canonical vector provider');
					if ($runtime === runtime_factory::entry_arguments) {
						$this->runtime_call($call, new runtime_function('cli_arguments', [], $vector, 'entry.arguments', '',
							fresh_owner: true, service_name: 'entry-arguments'));
					} else {
						$list = self::structural_collection($vector, $call);
						if ($list === null || $list->keys !== null || $list->element->scalar_kind() !== value_kind::string) {
							throw new diagnostic($call->source(), $call->byte_start(), $call->name . ' requires a packed text vector provider');
						}
						$mixed = type_registry::resolve('mixed');
						$this->require_inline_box_body($mixed, $call);
						$this->watch_encode_schema($vector);
						$this->runtime_call($call, new prepared_mixed_arguments($call->name, $mixed, $vector,
							$vector->declaration->fields[$list->values]->type_def()));
					}
					return;
				}
				if ($runtime instanceof runtime_factory) {
					$this->collection_transform($call, $runtime, $initializing);
					return;
				}
				$this->runtime_call($call, $runtime);
				return;
			}
			if ($call->generic_arguments !== []) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
			}
			if ($call instanceof ast_named_call && $class === null) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
			$builtin = $file->imported_function_target($call->name) === null ? ltrim($call->name, '\\') : null;
			if ($builtin !== null && ($query = layout_query::tryFrom($builtin)) !== null) {
				if ($class !== null) $this->ambiguous_construction($call);
				$this->prepare_layout_query($call, $query);
				return;
			}
			if ($builtin === 'index_positions' && in_array($file->source()->flavor, [flavor::cpp, flavor::php], true)) {
				if ($class !== null) $this->ambiguous_construction($call);
				$ids = $call->arguments[0] ?? null;
				$strategy = $call->arguments[1] ?? null;
				$mode = $strategy instanceof ast_name_expression ? match (str_replace('\\', '::', $strategy->name)) {
					'index_strategy::hash' => 0, 'index_strategy::direct' => 1, default => null,
				} : null;
				if ($mode === null || count($call->arguments) > 2 + $mode || $call instanceof ast_named_call || ($call->unpacked ?? false)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'index_positions requires IDs, index_strategy::hash or index_strategy::direct, and an optional direct byte budget');
				}
				$this->value($ids, $initializing);
				$type = $ids->type_def();
				$published = Type_Resolution::published_collection($type) ?? $type;
				$key = $published instanceof position_index_source ? $published->write_type() : null;
				if ($key === null || !isset(type_registry::POSITION_INDEX_KEYS[$key->name])) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'index_positions requires an int32, uint32 or int64 ID vector');
				}
				if (!isset($call->root()->type_availability->position_index_keys[$key->name])) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'Position indexes are unavailable in this collection provider');
				}
				$local = $call->parent;
				if ($local::class !== ast_local_declaration::class || $local->initializer !== $call
					|| !($local->parent instanceof ast_statement_block) || $this->enclosing_lambda !== null
					|| $this->owner->parent->is_async || ast_function_declaration::produces_iterator($this->owner->parent)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Position index requires a synchronous local initializer');
				}
				if ($mode === 0 && !($ids instanceof ast_name_expression && $ids->local_binding() !== null
					&& ($ids->local_binding()::class === ast_local_declaration::class
						|| ($ids->local_binding() instanceof ast_parameter_declaration && $ids->local_binding()->mode === passing_mode::value)))) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'Hash position index requires an owned ID vector local');
				}
				$integer = type_registry::integer();
				$strategy->settle_runtime_constant(new runtime_integer_constant($strategy->name, $mode));
				$params = [$type, $integer];
				if (isset($call->arguments[2])) {
					$budget = $call->arguments[2];
					$this->value($budget, $initializing);
					if (!$budget->type_def()->signed_word_scalar()) throw new diagnostic($budget->source(), $budget->byte_start(), 'Direct byte budget requires int64');
					$params[] = $integer;
				}
				$call->settle_runtime(new runtime_function($builtin, $params, new position_index_type($key), 'scpp::index_positions',
					position_index_type::HEADER, const_reference_mask: 1));
				$this->position_indexes[] = $call;
				return;
			}
			$lookup = type_registry::COLLECTION_LOOKUPS[$builtin ?? ''] ?? null;
			if ($lookup !== null) {
				if ($class !== null) $this->ambiguous_construction($call);
				if (count($call->arguments) !== 2) throw new diagnostic($call->source(), $call->byte_start(), $builtin . ' requires a collection and key');
				$receiver = $call->arguments[0];
				$this->value($receiver, $initializing);
				$type = $receiver->type_def();
				if (Collection_Roles::standard($type, Generic_Capabilities::MAP)) {
					$value = $type->application->arguments[0];
					if ($lookup === 'key_presence') {
						$method = $type->application?->weak_cache ? 'live_has' : 'has';
						$has = $this->collection_call($call, $receiver, $method, [$call->arguments[1]], $initializing);
						$call->settle_runtime(new runtime_function($builtin, [$type, $has->arguments[0]->type_def()], type_registry::boolean(), '', ''));
						return;
					}
					if (($lookup === 'shared_lookup' && Resolved_Value::shared_payload($value) !== null)
						|| ($lookup === 'copied_lookup' && self::copied_lookup_available($type, $call->root()->type_availability))) {
						$call->settle_runtime($this->map_lookup($call, $receiver, $call->arguments[1], $initializing));
						return;
					}
				}
				$binding = match ($lookup) {
					'key_presence' => $type instanceof key_presence_type ? $type->presence_function() : null,
					'shared_lookup' => $type instanceof shared_value_lookup_type ? $type->shared_lookup_function() : null,
					'copied_lookup' => $type instanceof key_lookup_type ? $type->lookup_function() : null,
				};
				if ($binding === null) throw new diagnostic($receiver->source(), $receiver->byte_start(), match ($lookup) {
					'key_presence' => $builtin . ' requires a key-presence collection',
					'copied_lookup' => $builtin . ' requires a collection with published optional lookup',
					'shared_lookup' => $builtin . ' requires a hash with shared class values',
				});
				$this->runtime_call($call, $binding, $receiver);
				return;
			}
			if ($builtin === 'mt_join' && (type_registry::HAS_MT_SEGMENTS || $call->root()->type_availability->caller_vector_segment)) {
				if ($class !== null) $this->ambiguous_construction($call);
				$this->joined_batch($call, $initializing);
				return;
			}
			if ($builtin === 'async_wait') {
				$producer = $call->arguments[0] ?? null;
				if (count($call->arguments) !== 1 || !($producer instanceof ast_call_expression)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'async_wait requires one direct async call');
				}
				$this->async_producer($producer, $initializing, dependency_use::async_wait, $call);
				$call->settle_blocking_wait($producer);
				return;
			}
			if ($builtin === 'enum_from_value' || $builtin === 'enum_try_from_value') {
				if ($class !== null) $this->ambiguous_construction($call);
				$nullable = $builtin === 'enum_try_from_value';
				if (count($call->arguments) !== 2 || !($call->arguments[0] instanceof ast_type_marker)) {
					throw new diagnostic($call->source(), $call->byte_start(),
						$builtin . ' requires an enum type marker and one ' . ($nullable ? 'string' : 'integer'));
				}
				$marker = $call->arguments[0];
				$entry = $this->symbols->entry($file->type_key($marker->name));
				$use = $nullable ? dependency_use::enum_try_from_value : dependency_use::enum_from_value;
				$this->dependencies?->watch($entry, $this->owner, $use->value);
				$enum = $entry->declaration();
				if (!($enum instanceof ast_enum_declaration)) throw new diagnostic($marker->source(), $marker->byte_start(), $builtin . ' target must be an enum');
				$string_backing = $enum->definition->backing()->scalar_kind() === value_kind::string;
				if ($nullable && !$string_backing) throw new diagnostic($marker->source(), $marker->byte_start(), $builtin . ' requires a string-backed enum');
				$argument = $call->arguments[1];
				$this->value($argument, $initializing);
				$input = $argument->type_def();
				if ($string_backing) {
					if ($input->scalar_kind() !== value_kind::string) throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires a string');
				} elseif (!$input->integer_fits_int64()) {
					throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires an integer');
				}
				$binding = $enum->definition->helper_function($use);
				$conversion = $this->value_argument($argument, $binding->parameters[0]);
				$call->settle_runtime($binding, [$conversion]);
				return;
			}
			if ($builtin === 'enum_value' || $builtin === 'enum_name') {
				if ($class !== null) $this->ambiguous_construction($call);
				if (count($call->arguments) !== 1) throw new diagnostic($call->source(), $call->byte_start(), $builtin . ' requires one enum argument');
				$argument = $call->arguments[0];
				$this->value($argument, $initializing);
				$type = $argument->type_def();
				if (!($type instanceof enum_type_definition)) throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires an enum');
				$call->settle_runtime($this->enum_projection($type, $builtin === 'enum_name' ? dependency_use::enum_name : dependency_use::enum_value));
				return;
			}
			$operation = match ($builtin) {
				'count' => collection_cardinality::count,
				'empty' => collection_cardinality::empty,
				default => null,
			};
			if ($operation === null) {
				if ($class !== null) {
					$this->construction($call, $class->definition->required, $initializing, $type_symbol);
					return;
				}
				throw new diagnostic($call->source(), $call->byte_start(), 'Unknown function: ' . $call->name);
			}
			if ($class !== null) $this->ambiguous_construction($call);
			if (count($call->arguments) !== 1) {
				throw new diagnostic($call->source(), $call->byte_start(), $operation->name . ' requires one argument');
			}
			$receiver = $call->arguments[0];
			$this->value($receiver, $initializing);
			$type = $receiver->type_def();
			$payload = Resolved_Value::implicit_nullable_payload($type);
			if ($payload instanceof counted_collection_type || ($payload && (Collection_Roles::mask($payload) & Generic_Capabilities::COLLECTION))) {
				$receiver->prepare_member_borrow();
				$type = $receiver->member_type();
			}
			if ($type instanceof record_type_definition && $type->application?->weak_cache) {
				$this->collection_call($call, $receiver, 'live_count', [], $initializing);
				$call->settle_cardinality($operation, $operation === collection_cardinality::empty ? type_registry::boolean() : type_registry::integer());
				return;
			}
			$roles = Collection_Roles::mask($type);
			if ($operation === collection_cardinality::empty && $type->scalar_kind() === value_kind::string
				&& $receiver instanceof ast_index_expression && $receiver->receiver instanceof ast_index_expression
				&& !$receiver->member_borrow && self::native_probe_path($receiver)) {
				$call->settle_cardinality($operation, type_registry::boolean(), project: true);
				return;
			}
			if ($operation === collection_cardinality::empty && $receiver instanceof ast_index_expression
				&& $receiver->receiver instanceof ast_index_expression && self::projectable_path($receiver)
				&& ($type->scalar_kind() === value_kind::string || ($roles & Generic_Capabilities::COLLECTION))) {
				$this->prepare_projection($receiver);
				if ($roles & Generic_Capabilities::COLLECTION) $this->collection_call($call, $receiver, 'size', [], $initializing);
				$call->settle_cardinality($operation, type_registry::boolean(), project: true);
				return;
			}
			if ($roles & Generic_Capabilities::COLLECTION) {
				$this->collection_call($call, $receiver, 'size', [], $initializing);
				$call->settle_cardinality($operation, $operation === collection_cardinality::empty ? type_registry::boolean() : type_registry::integer());
				return;
			}
			$result = $type instanceof counted_collection_type ? $type->cardinality_result($operation) : null;
			if ($result === null) {
				$message = $operation === collection_cardinality::empty
					? 'empty requires a string or collection' : 'count requires a type that supports counting';
				throw new diagnostic($receiver->source(), $receiver->byte_start(), $message);
			}
			$call->settle_cardinality($operation, $result);
			return;
		}
		$this->source_call($call, $symbol, $function, $initializing, async_use: $async_use);
	}

	/**
	 * Share arity, conversions and reference effects between functions and constructors.
	 * Stage 3. Preserve named argument order and borrow checks when binding substituted signatures.
	 * @return int[]
	 */
	#[Action('bind_arguments')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function bind_arguments(ast_invocation_expression $call, ast_function_declaration|ast_lambda_expression|callback_type_definition|data_constructor_signature $function,
		?string $initializing, ?ast_expression $prepared = null, ?generic_call_binding $binding = null): array /** list<uint16> */
	{
		$supplied = count($call->arguments);
		if ($call instanceof ast_collection_call && $call->parent instanceof ast_binary_expression && $call->parent->operator->membership()) {
			$prepared = $call->parent->left;
		}
		$callback = $function instanceof callback_type_definition;
		$variadic = $callback ? $function->variadic_slot : ($function instanceof data_constructor_signature ? null : $function->variadic_slot());
		$unpacked = $call->unpacked ?? false;
		if ($unpacked && ($variadic === null || $supplied !== $variadic + 1)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires one vector after all fixed arguments of a variadic target');
		}
		$slots = null;
		if (isset($call->named)) {
			if ($callback) throw new diagnostic($call->source(), $call->byte_start(), 'Typed callback calls require positional arguments');
			// Inference has already bound the labels to locate its prepared operand.
			if ($prepared === null) $call->named->bind_slots($call, $function, $variadic);
			$slots = $call->named->slots;
		}
		$accepted = $callback
			? ($variadic === null ? $supplied === count($function->inputs) : $supplied >= $variadic)
			: ($function instanceof data_constructor_signature || $function->accepts_argument_count($supplied));
		if (!$accepted) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . ($function instanceof ast_function_declaration ? $function->name() : $call->name));
		}
		$conversions = [];
		$writes = [];
		foreach ($call->arguments as $index => $argument) {
			$slot = $slots[$index] ?? $index;
			if ($variadic !== null && $slot >= $variadic) $slot = $variadic;
			$parameter = $callback ? null : $function->parameters[$slot];
			$type = $binding?->parameter_type($slot) ?? ($parameter === null ? $function->inputs[$slot] : $parameter->type_def());
			if ($slot === $variadic && !$unpacked) $type = Type_Resolution::pack_element($type);
			if ($type instanceof callback_view_type) {
				// The first binding accounts for the closure’s writes. Forwarding carries that same view.
				$local = $argument::class === ast_name_expression::class && !$argument->constant_only && $argument->name !== $initializing
					? $this->find_local($argument->name) : null;
				if ($local instanceof ast_local_declaration && $local->type_reference === null && $local->type_def() instanceof lambda_type_definition
					&& $local->initializer instanceof ast_lambda_expression && $type->signature->matches($local->type_def()->signature)) {
					$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $local->initializer);
					array_push($writes, ...$local->initializer->borrowed_writes);
				} elseif (!($local instanceof ast_parameter_declaration && $local->type_def() instanceof callback_view_type)) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'A callback view requires a named local closure with the exact void() signature or a callback view parameter');
				}
				$this->expression_visits++;
				$this->name_lookups++;
				$argument->settle_local($local, unknown: true);
				$conversions[] = value_conversion::identity;
				continue;
			}
			$mode = $parameter instanceof ast_instance_field ? passing_mode::value : ($parameter?->mode ?? $function->input_mode($slot));
			if ($argument !== $prepared) {
				$cooperative_argument = $argument instanceof ast_await_expression
					&& $type->signed_word_scalar() && $binding === null && $function instanceof ast_function_declaration
					&& $call instanceof ast_call_expression && $this->prepare_cooperative_argument($call, $function, $index);
				$this->value($argument, $initializing, allow_callback: $type instanceof callback_type_definition,
					destination: $type, cooperative_argument: $cooperative_argument, use: match ($mode) {
						passing_mode::value => expression_use::value,
						passing_mode::reference => expression_use::mutable_reference,
						passing_mode::readonly_reference => expression_use::readonly_reference,
					});
			}
			if ($argument->completion() === return_behavior::no_continuation && $call instanceof ast_call_expression
				&& $function instanceof ast_function_declaration && !$function->has_receiver() && $call->receiver === null
				&& $binding === null && $variadic === null) {
				$call->stop_at_argument($index);
				$conversions[] = value_conversion::identity;
				continue;
			}
			if ($slot === 0 && $call instanceof ast_collection_call) self::prepare_collection_key($call, $argument, $type);
			if ($unpacked && $slot === $variadic && $argument->type_def() !== $type) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Unpacked argument requires ' . $type->diagnostic_name());
			}
			if (value_delivery::of($argument, $mode) === value_delivery::borrow) {
				foreach (self::destination_leaves($argument) as $leaf) {
					if ($leaf->reference_origin() !== null) $borrows[] = $leaf;
				}
				if ($this->bind_reference($argument, $type, $writes, $mode === passing_mode::readonly_reference,
					$function instanceof ast_function_declaration ? $function : null)) $projected[] = $index;
				$conversions[] = value_conversion::identity;
			}
			else {
				$conversions[] = $this->value_argument($argument, $type);
			}
		}
		if ($variadic !== null && !$unpacked) {
			$vector = $callback ? $function->inputs[$variadic] : $function->parameters[$variadic]->type_def();
			$pack = ast_collection_expression::argument_tail($call, $variadic);
			if ($vector instanceof record_type_definition) {
				self::standard_literal($pack, $vector, null, $this->symbols, $this->owner, $this->dependencies,
					array_slice($conversions, $variadic));
			} else {
				$pack->settle_collection($vector, array_slice($conversions, $variadic));
			}
			$call->settle_pack($pack);
		}
		foreach ($projected ?? [] as $selected) {
			$proof = new Storage_Stability(storage_interval::reference, $call->arguments[$selected], $this->dependencies !== null);
			$live = ast_writable_element::projection($call->arguments[$selected]);
			if ($live !== null && (!$call instanceof ast_call_expression || $call->receiver !== null
				|| $function->parent instanceof ast_method_owner || $call->terminal_argument !== null)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Iteration field borrowing requires a direct free function');
			}
			$shared = $live !== null;
			foreach (self::destination_leaves($call->arguments[$selected]) as $leaf) {
				if ($live === null && ast_writable_element::projection($leaf) !== null) {
					throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Cannot prove a single writable iteration borrow');
				}
				if (self::projection_root($leaf) === record_access::checked_shared) $shared = true;
			}
			foreach ($call->arguments as $index => $argument) {
				if ($index === $selected) continue;
				$slot = $call->named->slots[$index] ?? $index;
				if (($function->parameters[$slot]->mode ?? null) !== passing_mode::value
					|| ($shared && !Storage_Stability::plain($argument->type_def()))
					|| (($live !== null || $index > $selected) && (!$proof->observe($argument) || !$proof->conversion($conversions[$index])))) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'Cannot prove the projected reference survives the call');
				}
			}
			$this->check_borrow_defaults($call, $function, $proof);
			if ($shared) $this->require_projection_call($call);
			$proof->publish($this->owner, $this->dependencies);
			if ($live !== null) $call->borrow_iteration($live);
		}
		// A reference selected earlier must still name a live value when invocation begins.
		foreach ($borrows ?? [] as $borrow) $this->require_storage_available($borrow, $borrow->reference_origin());
		// Invocation follows every argument evaluation. Preserve earlier snapshots, invalidate future reads.
		if ($writes !== []) $this->invalidate_references($call, $writes);
		// Check the edge after ordinary admission even when a prior operation prevented a shared summary.
		if ($function instanceof ast_function_declaration && ($caller = $this->owner->parent)->is_symbolic_generic()) {
			if ($binding?->receiver && $function->generic_method_origin && $caller->generic_method_origin === $function->generic_method_origin
				&& $binding->generic_arguments !== record_projection::binders($caller)) {
				throw new diagnostic($call->source(), $call->byte_start(),
					'Recursive generic method calls cannot change the specialization: ' . $function->generic_method_origin->name());
			}
			if ($function->physical_specialization && !$caller->physical_specialization && !$binding?->closed_specialization()) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Shared generic call requires a physical adapter for specialized target: ' . $call->name);
			}
		}
		return $conversions;
	}
}
