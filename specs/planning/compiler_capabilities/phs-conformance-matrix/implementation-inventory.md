# PHS capability and trait implementation inventory

Doc Status: planning

[Scope and sizing](README.md) · [Contract inventory](capabilities.tsv) · [Existing audit](/home/alexv/__AI/simple_cpp/simple_cpp_04/specs/planning/compiler_capabilities/README.md)

Source baseline `16f2acb55` on `v0.2/develop-php`. This is a source inventory of mechanisms relevant to the PHP-flavor audit. A listed interface, trait, hook, catalog key, or generated binding records a location to trace. Source-language admission comes from the owning contract.

## Coverage of this inventory

| Layer | Interfaces | Traits | How it was counted |
|---|---:|---:|---|
| Active compiler handwritten PHP | 98 | 80 | Tracked production PHP declarations at the pinned revision |
| Generated PHP, base publication | 0 | 4 | Regenerated in isolation from the checked-in base request |
| Generated PHP, all module switches enabled | 0 | 4 | Regenerated in isolation from CMake's composed request using the same target facts |
| Tracked PHS compiler mirror | 121 | 78 | Separate source inventory for parity leads, including the tracked generated PHS directory |

PHP host implementation traits and PHS user-authored traits are different subjects. A worker trait such as `Lowered_Boxes` shares compiler code. A capability such as checked indexed replacement describes behavior. Source traits have their own rules for composition, requirements, visibility, constructors, default destructors and diagnostics.

The code inventory matches declaration lines in production `.php` or `.phs` files, anchored at the start of the line after whitespace. It excludes tests, examples, documentation, tools and the historical archive. It includes shared and other-flavor mechanisms in the active host or mirror to make exclusions visible. For example, `python_index_read_type` and `python_snapshot_index_read_type` contribute no PHS requirement through those interfaces. `membership_type` has Python consumers, while PHS membership contract cases use their own published functions. Use the contract catalog to select PHS behavior.

## Handwritten active compiler

| Owner directory | Interfaces | Traits |
|---|---:|---:|
| `01_prepare_inputs/` | 4 | 0 |
| `03_parse/` | 24 | 9 |
| `05_backend/` | 4 | 57 |
| `compiler/` | 5 | 0 |
| `types/` | 61 | 14 |

| File | Interfaces | Traits |
|---|---|---|
| [compiler/01_prepare_inputs/expression_provider.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/01_prepare_inputs/expression_provider.php) | `expression_provider` | — |
| [compiler/01_prepare_inputs/project_records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/01_prepare_inputs/project_records.php) | `bundle_record` | — |
| [compiler/01_prepare_inputs/provider_records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/01_prepare_inputs/provider_records.php) | `provider_cache_record`<br>`provider_operation` | — |
| [compiler/03_parse/collect/structures.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/collect/structures.php) | `declaration_sink` | — |
| [compiler/03_parse/parser.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/parser.php) | `statement_grammar` | — |
| [compiler/03_parse/structures/abstract.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/structures/abstract.php) | `ast_dispatch_clause`<br>`ast_declaration_interface`<br>`ast_declaration_site`<br>`ast_file_declaration`<br>`ast_record_member`<br>`ast_interpolation_part`<br>`ast_take_output`<br>`ast_resume_scope`<br>`prepared_name_target`<br>`name_binding`<br>`local_scalar_fact`<br>`ast_local_binding`<br>`ast_closure_body`<br>`ast_transfer_destination`<br>`ast_chain_site`<br>`ast_member_site`<br>`boxed_key_site`<br>`ast_type_declaration`<br>`ast_method_owner` | `trait_member_origin`<br>`direct_name_target`<br>`indirect_call_target`<br>`ast_declaration`<br>`ast_methods` |
| [compiler/03_parse/structures/collections.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/structures/collections.php) | — | `prepared_index_mutation` |
| [compiler/03_parse/structures/functions.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/structures/functions.php) | `callable_signature`<br>`statement_return_target` | `ast_parameter_list` |
| [compiler/03_parse/structures/object_access.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/structures/object_access.php) | `narrowed_record_view` | — |
| [compiler/03_parse/structures/strings.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/03_parse/structures/strings.php) | — | `ast_string_part_range`<br>`ast_interpolation_conversion` |
| [compiler/05_backend/cpp_support/bundle.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/cpp_support/bundle.php) | `cpp_bundle_prior` | — |
| [compiler/05_backend/cpp_support/bundle_records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/cpp_support/bundle_records.php) | `cpp_partition` | — |
| [compiler/05_backend/emit_cpp/boxed.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/boxed.php) | — | `Cpp_Boxes` |
| [compiler/05_backend/emit_cpp/conditions.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/conditions.php) | — | `Cpp_Conditions` |
| [compiler/05_backend/emit_cpp/dump.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/dump.php) | — | `Cpp_Dumps` |
| [compiler/05_backend/emit_cpp/errors.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/errors.php) | — | `Cpp_Errors` |
| [compiler/05_backend/emit_cpp/function.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/function.php) | — | `Scalar_Cpp_Function` |
| [compiler/05_backend/emit_cpp/generators.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/generators.php) | — | `Cpp_Generators` |
| [compiler/05_backend/emit_cpp/hashes.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/hashes.php) | — | `Cpp_Hashes` |
| [compiler/05_backend/emit_cpp/packs.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/packs.php) | — | `Scalar_Cpp_Packs` |
| [compiler/05_backend/emit_cpp/parallel.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/parallel.php) | — | `Cpp_Parallel` |
| [compiler/05_backend/emit_cpp/record_decoder.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/record_decoder.php) | — | `Scalar_Cpp_Record_Decoder` |
| [compiler/05_backend/emit_cpp/sequences.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_cpp/sequences.php) | — | `Cpp_Sequences` |
| [compiler/05_backend/emit_llvm/boxed.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/boxed.php) | — | `Llvm_Boxes` |
| [compiler/05_backend/emit_llvm/cleanup.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/cleanup.php) | — | `Llvm_Cleanup`<br>`Llvm_Cleanup_Unit` |
| [compiler/05_backend/emit_llvm/function.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/function.php) | — | `Scalar_Llvm_Function` |
| [compiler/05_backend/emit_llvm/generators.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/generators.php) | — | `Llvm_Generators` |
| [compiler/05_backend/emit_llvm/hashes.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/hashes.php) | — | `Llvm_Hashes` |
| [compiler/05_backend/emit_llvm/owners.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/owners.php) | — | `Llvm_Owners` |
| [compiler/05_backend/emit_llvm/packs.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/packs.php) | — | `Scalar_Llvm_Packs` |
| [compiler/05_backend/emit_llvm/parallel.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/parallel.php) | — | `Llvm_Parallel` |
| [compiler/05_backend/emit_llvm/sequences.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/sequences.php) | — | `Llvm_Sequences` |
| [compiler/05_backend/emit_llvm/tasks.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/tasks.php) | — | `Llvm_Tasks` |
| [compiler/05_backend/lowering/boxed.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/boxed.php) | — | `Lowered_Boxes` |
| [compiler/05_backend/lowering/callables.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/callables.php) | — | `Lowered_Closures` |
| [compiler/05_backend/lowering/calls.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/calls.php) | — | `Scalar_Calls` |
| [compiler/05_backend/lowering/carriers.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/carriers.php) | — | `Lowered_Carriers` |
| [compiler/05_backend/lowering/collection_algorithms.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/collection_algorithms.php) | — | `Lowered_Collection_Algorithms` |
| [compiler/05_backend/lowering/collections.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/collections.php) | — | `Lowered_Collections` |
| [compiler/05_backend/lowering/control.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/control.php) | — | `Lowered_Control` |
| [compiler/05_backend/lowering/dump.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/dump.php) | — | `Lowered_Dumps` |
| [compiler/05_backend/lowering/effects.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/effects.php) | `lowered_operation` | — |
| [compiler/05_backend/lowering/errors.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/errors.php) | — | `Lowered_Errors` |
| [compiler/05_backend/lowering/expressions.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/expressions.php) | — | `Scalar_Expressions` |
| [compiler/05_backend/lowering/fixed_arrays.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/fixed_arrays.php) | — | `Lowered_Fixed_Arrays` |
| [compiler/05_backend/lowering/foreach.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/foreach.php) | — | `Lowered_Foreach` |
| [compiler/05_backend/lowering/generator_control.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/generator_control.php) | — | `Generator_Control` |
| [compiler/05_backend/lowering/generator_records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/generator_records.php) | — | `Generator_Records` |
| [compiler/05_backend/lowering/generator_words.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/generator_words.php) | `generator_word` | `Generator_Words` |
| [compiler/05_backend/lowering/generators.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/generators.php) | — | `Lowered_Cursors` |
| [compiler/05_backend/lowering/handlers.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/handlers.php) | — | `Lowered_Handlers` |
| [compiler/05_backend/lowering/hashes.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/hashes.php) | — | `Lowered_Hashes` |
| [compiler/05_backend/lowering/methods.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/methods.php) | — | `Lowered_Methods` |
| [compiler/05_backend/lowering/native_fields.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/native_fields.php) | — | `Lowered_Native_Fields` |
| [compiler/05_backend/lowering/native_values.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/native_values.php) | — | `Lowered_Native_Values` |
| [compiler/05_backend/lowering/numeric.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/numeric.php) | — | `Lowered_Numeric` |
| [compiler/05_backend/lowering/object_access.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/object_access.php) | — | `Lowered_Object_Views` |
| [compiler/05_backend/lowering/optional_records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/optional_records.php) | — | `Lowered_Optional_Records` |
| [compiler/05_backend/lowering/owners.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/owners.php) | — | `Lowered_Owners` |
| [compiler/05_backend/lowering/parallel.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/parallel.php) | — | `Lowered_Parallel` |
| [compiler/05_backend/lowering/record_values.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/record_values.php) | — | `Lowered_Record_Values` |
| [compiler/05_backend/lowering/records.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/records.php) | — | `Lowered_Records` |
| [compiler/05_backend/lowering/returns.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/returns.php) | — | `Lowered_Returns` |
| [compiler/05_backend/lowering/runtime_calls.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/runtime_calls.php) | — | `Lowered_Runtime_Calls` |
| [compiler/05_backend/lowering/selection.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/selection.php) | — | `Lowered_Selection` |
| [compiler/05_backend/lowering/sequences.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/sequences.php) | — | `Lowered_Sequences` |
| [compiler/05_backend/lowering/storage.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/storage.php) | — | `Lowered_Storage` |
| [compiler/05_backend/lowering/strings.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/strings.php) | — | `Lowered_String_Output` |
| [compiler/05_backend/lowering/structured.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/structured.php) | — | `Structured_Lowering` |
| [compiler/compiler/dependencies.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/compiler/dependencies.php) | `dependency_watcher`<br>`reference_call_node`<br>`reference_call_target`<br>`prepared_call_target`<br>`named_callable_target` | — |
| [compiler/types/async.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/async.php) | — | `concrete_async_task`<br>`nominal_async_task` |
| [compiler/types/definition.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/definition.php) | `default_reset_type`<br>`presence_test_type`<br>`private_value_transfer_type`<br>`keyed_initializer_type`<br>`application_collection_type`<br>`destination_append_type`<br>`borrowed_append_cursor_type`<br>`collection_value_source`<br>`container_type`<br>`runtime_kind_type`<br>`collection_entry_source`<br>`subset_source`<br>`map_source`<br>`collection_map_source`<br>`sequence_map_source`<br>`keyed_map_source`<br>`same_family_map_source`<br>`entry_result_builder`<br>`keyed_result_builder`<br>`collection_filter_source`<br>`sequence_filter_source`<br>`keyed_filter_source`<br>`iterable_type`<br>`writable_iteration_type`<br>`key_iterable_type`<br>`counted_collection_type`<br>`membership_type`<br>`indexed_presence_type`<br>`application_indexed_presence_type`<br>`key_presence_type`<br>`coalescing_index_read_type`<br>`key_lookup_type`<br>`shared_value_lookup_type`<br>`text_builder_type`<br>`runtime_handle_type`<br>`runtime_field_type`<br>`runtime_field_getters`<br>`index_read_type`<br>`literal_key_interpolation_type`<br>`readonly_index_lookup_type`<br>`readonly_collection_slot`<br>`python_index_read_type`<br>`python_snapshot_index_read_type`<br>`scoped_byte_read_type`<br>`indexed_collection_type`<br>`sequence_initializer_type`<br>`native_sequence_type`<br>`filled_collection_type`<br>`appendable_collection_type`<br>`index_write_type`<br>`inserting_index_store_type`<br>`index_replace_type`<br>`indexed_mutation_type`<br>`nested_index_storage_type`<br>`conditional_index_store_type` | `concrete_value_storage`<br>`collection_specializations`<br>`hash_key_specializations`<br>`append_entry_insert`<br>`keyed_entry_insert`<br>`positional_subset`<br>`positional_entry_key`<br>`same_type_subset`<br>`indexed_entry_read`<br>`checked_indexed_mutation`<br>`collection_keyed_store`<br>`ordered_keyed_store` |
| [compiler/types/position_index.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/position_index.php) | `position_index_source` | — |
| [compiler/types/runtime.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/runtime.php) | `published_runtime_call`<br>`inferred_runtime_factory` | — |
| [compiler/types/segment.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/segment.php) | `segment_source`<br>`read_segment_source`<br>`write_segment_source` | — |

## Generator-owned contracts

- Top-level authored metadata fields. `aliases`, `boxed`, `capabilities`, `carriers`, `checked_conversions`, `compiler`, `construction`, `core_integers`, `datetime`, `deferred_text_casts`, `filesystem`, `floating`, `hash`, `integer_aliases`, `json`, `operations`, `output`, `ownership`, `promotion_policies`, `regex`, `representation`, `scalar_casts`, `scalar_providers`, `source_types`, `string`, `submodules`, `text_builders`, `text_helpers`, `type_exports`, `types`, `values`, `vector`, `version`
- Compiler policy fields. `arithmetic`, `comparisons`, `concatenation`, `conditions`, `conversion_families`, `division`, `entry`, `exception`, `floating_literals`, `generic_syntax`, `integer_literals`, `integer_operators`, `interfaces`, `lowering_strategies`, `mixed_numeric_operators`, `modules`, `output`, `php_builtin_admission`, `php_kind_predicates`, `php_scalar_output`, `positional_subset_family`, `power`, `published_transport_types`, `runtime_bindings`, `strict_identity`, `three_way`, `unary`, `updates`, `value_types`
- Named source-interface capability. `capabilities.to_string` declares the Stringable interface, method, result and supported formatter and builder routes. `compiler.interfaces` also declares compiler-visible standard interface contracts.
- Collection and carrier capabilities come from provider properties and recipes: access contracts and family access contracts, construction and initialization, reader/writer bindings, transform domain, key eligibility, cursor and iteration modes, presence or missing-entry policy, transfer, copy, count and reset. The generator validates and projects these to compiler type contracts. Structural reader and encoder plans produce additional codec capabilities.
- Declared built-in type facts include activation, aliases and semantic family, literal parsing, target representation, local/global/field/static/enum-payload admission, conversions by direction and context, operator group and bound execution, condition and output policy, arguments/results, and native/runtime bindings.

[Metadata](/home/alexv/__AI/simple_cpp/simple_cpp_04/runtime/metadata/runtime.json) · [Capability interface projection](/home/alexv/__AI/simple_cpp/simple_cpp_04/tools/api_generator/php/render_compiler_vectors.php) · [Type and recipe generation](/home/alexv/__AI/simple_cpp/simple_cpp_04/tools/api_generator/php/render_compiler.php) · [Generator templates](/home/alexv/__AI/simple_cpp/simple_cpp_04/tools/api_generator/templates)

### Actual generated declaration names

| File | Interfaces | Traits |
|---|---|---|
| `types/hashes.php` | — | `writable_iteration_live_key_cursor`<br>`entry_presence_key_lookup` |
| `types/vectors.php` | — | `writable_iteration_dense_index`<br>`entry_presence_checked_slot` |

The four names in the all-module projection also occur in the base projection. The generation inputs are `runtime/metadata/runtime.json`, the base request or an all-switches request composed by `cmake/RuntimePublication.cmake`, and the local Clang target's existing `build/clang/native-layout/facts.json` and `context.json`. Both projections used `emit-compiler` and `prepare-runtime`. The output is an x86-64 publication observation.

## Capability hooks beyond interfaces

The following index also finds public/protected hooks declared in active handwritten `compiler/types`. The discovery pattern covers `supports_`, `admits_`, `allows_`, `accepts_`, `requires_`, `prepare_`, `has_`, and `can_`, plus named result, specialization, reader, and storage queries. Some methods listed here are query or processing mechanisms. The [contract inventory](capabilities.tsv) describes the source behavior to test, including operations implemented in workers or code without these hook names.

| File | Hook names |
|---|---|
| [compiler/types/async.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/async.php) | `supports_async_storage` |
| [compiler/types/boxed.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/boxed.php) | `admits_scalar_crossing`, `prepare_binary`, `prepare_compound`, `prepare_index`, `prepare_key`, `prepare_membership`, `prepare_scalar_conversion`, `prepare_unary`, `structural_encoding`, `supports_inferred_local`, `supports_output`, `supports_record_export` |
| [compiler/types/callback.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/callback.php) | `admits_pointer`, `prepare_condition`, `prepare_scalar_conversion`, `supports_inferred_local`, `supports_instance_field` |
| [compiler/types/carrier.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/carrier.php) | `accepts_empty`, `can_hold_null_payload`, `concrete_storage_support`, `prepare_condition`, `prepare_construction`, `prepare_literal`, `runtime_method`, `structural_encoding`, `supports_coalescing`, `supports_homogeneous_coalescing`, `supports_inferred_local`, `supports_instance_field`, `supports_output`, `supports_value_copy` |
| [compiler/types/definition.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/definition.php) | `accepts_name`, `binary_result`, `binary_syntax_allowed`, `collection_type`, `concrete_storage_support`, `keyed_collection_type`, `prepare_binary`, `prepare_compound`, `prepare_condition`, `prepare_index`, `prepare_key`, `prepare_literal`, `prepare_membership`, `prepare_scalar_conversion`, `prepare_unary`, `runtime_method`, `structural_encoding`, `structural_reader`, `supports_async_parameter`, `supports_compound`, `supports_default_static_property`, `supports_enum_payload`, `supports_global_storage`, `supports_indexed_presence`, `supports_inferred_local`, `supports_instance_field`, `supports_output`, `supports_scalar_condition`, `supports_static_property`, `supports_update`, `supports_value_copy` |
| [compiler/types/enum.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/enum.php) | `binary_result`, `supports_async_parameter`, `supports_global_storage`, `supports_inferred_local`, `supports_instance_field` |
| [compiler/types/exception.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/exception.php) | `prepare_condition`, `prepare_scalar_conversion`, `runtime_method`, `supports_inferred_local`, `supports_instance_field` |
| [compiler/types/fixed_array.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/fixed_array.php) | `prepare_key`, `prepare_scalar_conversion`, `supports_instance_field`, `supports_static_property` |
| [compiler/types/generator.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/generator.php) | `prepare_scalar_conversion`, `supports_inferred_local` |
| [compiler/types/hash.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/hash.php) | `prepare_index`, `prepare_key`, `prepare_membership`, `runtime_method`, `structural_encoding`, `supports_inferred_local`, `supports_instance_field` |
| [compiler/types/position_index.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/position_index.php) | `runtime_method`, `supports_inferred_local` |
| [compiler/types/resolution.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/resolution.php) | `supports_variadic_pack` |
| [compiler/types/segment.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/segment.php) | `prepare_index`, `prepare_key`, `prepare_scalar_conversion`, `supports_inferred_local` |
| [compiler/types/struct.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/struct.php) | `concrete_storage_support`, `has_arm`, `prepare_binary`, `prepare_condition`, `prepare_iterator`, `prepare_layout`, `prepare_scalar_conversion`, `requires_constructor_inputs`, `runtime_method`, `structural_encoding`, `supports_async_parameter`, `supports_async_storage`, `supports_inferred_local`, `supports_static_property` |
| [compiler/types/vector.php](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/types/vector.php) | `prepare_membership`, `structural_encoding` |

## Profile-sensitive API surface

| Inventory counter | Base | All module switches |
|---|---:|---:|
| Runtime plan source-type entries | 34 | 36 |
| Core vector publication rows | 4 | 4 |
| Core hash publication rows | 5 | 5 |
| Core carrier publication rows | 25 | 27 |
| Generated lookup keys: bare free | 3 | 3 |
| Generated lookup keys: general free | 49 | 252 |
| Generated lookup keys: php constructor | 0 | 4 |
| Generated lookup keys: php free | 79 | 141 |
| Generated lookup keys: php member | 62 | 131 |

The lookup sweep counts distinct literal case labels in the generated `runtime_functions::resolve` match. PHS and general entries have different admission paths. General spellings belong to PHS only through its explicit general API surface, and module requirements still apply. Keys can name aliases or select overload sets. Provider methods supplied directly by a type, such as generated vector or hash methods, sit outside this match. Special module families can publish collections and carriers beyond the core plan rows. These counts size a provider inventory and cannot define expected call coverage.

[Runtime module contracts](/home/alexv/__AI/simple_cpp/simple_cpp_04/specs/runtime_api_summary.md) · [Publication composition](/home/alexv/__AI/simple_cpp/simple_cpp_04/cmake/RuntimePublication.cmake) · [Common registry template](/home/alexv/__AI/simple_cpp/simple_cpp_04/tools/api_generator/templates/core/type_registry.php.tpl)

## Tracked PHS mirror declarations

This index records the corresponding PHS implementation declarations by file. It is an input to a possible implementation-parity pass. The PHS compiler source in this table is distinct from using PHS as the input flavor on the active PHP compiler.

| Owner directory | Interfaces | Traits |
|---|---:|---:|
| `01_prepare_inputs/` | 5 | 0 |
| `03_parse/` | 28 | 7 |
| `04_analyze/` | 4 | 0 |
| `05_backend/` | 16 | 56 |
| `compiler/` | 6 | 0 |
| `types/` | 62 | 15 |

| File | Interfaces | Traits |
|---|---|---|
| [compiler-scpp/01_prepare_inputs/expression_provider.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/01_prepare_inputs/expression_provider.phs) | `expression_provider`<br>`provider_parse_result` | — |
| [compiler-scpp/01_prepare_inputs/project_records.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/01_prepare_inputs/project_records.phs) | `bundle_record` | — |
| [compiler-scpp/01_prepare_inputs/provider_records.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/01_prepare_inputs/provider_records.phs) | `provider_cache_record`<br>`provider_operation` | — |
| [compiler-scpp/03_parse/collect/structures.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/collect/structures.phs) | `declaration_sink` | — |
| [compiler-scpp/03_parse/parser.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/parser.phs) | `statement_grammar` | — |
| [compiler-scpp/03_parse/structures/abstract.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/structures/abstract.phs) | `ast_closure_body`<br>`ast_dispatch_clause`<br>`ast_declaration_interface`<br>`ast_declaration_site`<br>`ast_file_declaration`<br>`ast_record_member`<br>`ast_interpolation_part`<br>`ast_take_output`<br>`ast_resume_scope`<br>`prepared_name_target`<br>`indirect_name_target`<br>`name_binding`<br>`local_scalar_fact`<br>`ast_local_binding`<br>`boxed_key_site`<br>`ast_chain_site`<br>`ast_member_site`<br>`invocation_target`<br>`argument_binding_target`<br>`named_argument_target`<br>`ast_transfer_destination`<br>`ast_type_declaration`<br>`ast_method_owner` | `trait_member_origin`<br>`ast_declaration`<br>`ast_methods` |
| [compiler-scpp/03_parse/structures/collections.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/structures/collections.phs) | — | `prepared_index_mutation` |
| [compiler-scpp/03_parse/structures/functions.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/structures/functions.phs) | `callable_signature`<br>`statement_return_target` | `ast_parameter_list` |
| [compiler-scpp/03_parse/structures/object_access.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/structures/object_access.phs) | `narrowed_record_view` | — |
| [compiler-scpp/03_parse/structures/strings.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/03_parse/structures/strings.phs) | — | `ast_string_part_range`<br>`ast_interpolation_conversion` |
| [compiler-scpp/04_analyze/prepare/mt_provisioning.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/04_analyze/prepare/mt_provisioning.phs) | `mt_operand_preparer`<br>`mt_index_operation`<br>`mt_index_preparer` | — |
| [compiler-scpp/04_analyze/prepare/structures.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/04_analyze/prepare/structures.phs) | `prepared_lowering_input` | — |
| [compiler-scpp/05_backend/cpp_support/bundle.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/cpp_support/bundle.phs) | `cpp_bundle_prior` | — |
| [compiler-scpp/05_backend/cpp_support/bundle_records.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/cpp_support/bundle_records.phs) | `cpp_partition` | — |
| [compiler-scpp/05_backend/emit_cpp/boxed.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/boxed.phs) | — | `Cpp_Boxes` |
| [compiler-scpp/05_backend/emit_cpp/conditions.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/conditions.phs) | — | `Cpp_Conditions` |
| [compiler-scpp/05_backend/emit_cpp/dump.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/dump.phs) | — | `Cpp_Dumps` |
| [compiler-scpp/05_backend/emit_cpp/errors.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/errors.phs) | — | `Cpp_Errors` |
| [compiler-scpp/05_backend/emit_cpp/function.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/function.phs) | — | `Scalar_Cpp_Function` |
| [compiler-scpp/05_backend/emit_cpp/generators.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/generators.phs) | — | `Cpp_Generators` |
| [compiler-scpp/05_backend/emit_cpp/hashes.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/hashes.phs) | — | `Cpp_Hashes` |
| [compiler-scpp/05_backend/emit_cpp/packs.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/packs.phs) | — | `Scalar_Cpp_Packs` |
| [compiler-scpp/05_backend/emit_cpp/parallel.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/parallel.phs) | — | `Cpp_Parallel` |
| [compiler-scpp/05_backend/emit_cpp/record_decoder.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/record_decoder.phs) | — | `Scalar_Cpp_Record_Decoder` |
| [compiler-scpp/05_backend/emit_cpp/sequences.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_cpp/sequences.phs) | — | `Cpp_Sequences` |
| [compiler-scpp/05_backend/emit_llvm/boxed.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/boxed.phs) | — | `Llvm_Boxes` |
| [compiler-scpp/05_backend/emit_llvm/cleanup.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/cleanup.phs) | — | `Llvm_Cleanup`<br>`Llvm_Cleanup_Unit` |
| [compiler-scpp/05_backend/emit_llvm/function.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/function.phs) | — | `Scalar_Llvm_Function` |
| [compiler-scpp/05_backend/emit_llvm/generators.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/generators.phs) | — | `Llvm_Generators` |
| [compiler-scpp/05_backend/emit_llvm/hashes.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/hashes.phs) | — | `Llvm_Hashes` |
| [compiler-scpp/05_backend/emit_llvm/owners.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/owners.phs) | — | `Llvm_Owners` |
| [compiler-scpp/05_backend/emit_llvm/packs.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/packs.phs) | — | `Scalar_Llvm_Packs` |
| [compiler-scpp/05_backend/emit_llvm/parallel.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/parallel.phs) | — | `Llvm_Parallel` |
| [compiler-scpp/05_backend/emit_llvm/sequences.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/sequences.phs) | — | `Llvm_Sequences` |
| [compiler-scpp/05_backend/emit_llvm/tasks.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/tasks.phs) | — | `Llvm_Tasks` |
| [compiler-scpp/05_backend/emit_llvm/unit.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/emit_llvm/unit.phs) | `llvm_runtime_adapter` | — |
| [compiler-scpp/05_backend/lowering/boxed.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/boxed.phs) | — | `Lowered_Boxes` |
| [compiler-scpp/05_backend/lowering/callables.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/callables.phs) | `owned_invocation_source` | `Lowered_Closures` |
| [compiler-scpp/05_backend/lowering/calls.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/calls.phs) | — | `Scalar_Calls` |
| [compiler-scpp/05_backend/lowering/carriers.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/carriers.phs) | — | `Lowered_Carriers` |
| [compiler-scpp/05_backend/lowering/cleanup.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/cleanup.phs) | `lowered_drop_action` | — |
| [compiler-scpp/05_backend/lowering/collection_algorithms.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/collection_algorithms.phs) | — | `Lowered_Collection_Algorithms` |
| [compiler-scpp/05_backend/lowering/collections.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/collections.phs) | — | `Lowered_Collections` |
| [compiler-scpp/05_backend/lowering/control.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/control.phs) | — | `Lowered_Control` |
| [compiler-scpp/05_backend/lowering/dump.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/dump.phs) | — | `Lowered_Dumps` |
| [compiler-scpp/05_backend/lowering/effects.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/effects.phs) | `lowered_step`<br>`lowered_condition`<br>`lowered_operation` | — |
| [compiler-scpp/05_backend/lowering/errors.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/errors.phs) | — | `Lowered_Errors` |
| [compiler-scpp/05_backend/lowering/expressions.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/expressions.phs) | — | `Scalar_Expressions` |
| [compiler-scpp/05_backend/lowering/fixed_arrays.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/fixed_arrays.phs) | — | `Lowered_Fixed_Arrays` |
| [compiler-scpp/05_backend/lowering/foreach.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/foreach.phs) | — | `Lowered_Foreach` |
| [compiler-scpp/05_backend/lowering/generator_control.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/generator_control.phs) | `generator_frame_drop`<br>`generator_state_step` | `Generator_Control` |
| [compiler-scpp/05_backend/lowering/generator_records.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/generator_records.phs) | — | `Generator_Records` |
| [compiler-scpp/05_backend/lowering/generator_words.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/generator_words.phs) | `generator_word` | `Generator_Words` |
| [compiler-scpp/05_backend/lowering/generators.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/generators.phs) | `generator_key_value`<br>`generator_owner_source` | `Lowered_Cursors` |
| [compiler-scpp/05_backend/lowering/handlers.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/handlers.phs) | — | `Lowered_Handlers` |
| [compiler-scpp/05_backend/lowering/hashes.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/hashes.phs) | — | `Lowered_Hashes` |
| [compiler-scpp/05_backend/lowering/methods.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/methods.phs) | — | `Lowered_Methods` |
| [compiler-scpp/05_backend/lowering/native_fields.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/native_fields.phs) | — | `Lowered_Native_Fields` |
| [compiler-scpp/05_backend/lowering/native_values.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/native_values.phs) | — | `Lowered_Native_Values` |
| [compiler-scpp/05_backend/lowering/numeric.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/numeric.phs) | — | `Lowered_Numeric` |
| [compiler-scpp/05_backend/lowering/object_access.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/object_access.phs) | — | `Lowered_Object_Views` |
| [compiler-scpp/05_backend/lowering/owners.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/owners.phs) | — | `Lowered_Owners` |
| [compiler-scpp/05_backend/lowering/parallel.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/parallel.phs) | — | `Lowered_Parallel` |
| [compiler-scpp/05_backend/lowering/record_values.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/record_values.phs) | — | `Lowered_Record_Values` |
| [compiler-scpp/05_backend/lowering/records.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/records.phs) | — | `Lowered_Records` |
| [compiler-scpp/05_backend/lowering/returns.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/returns.phs) | — | `Lowered_Returns` |
| [compiler-scpp/05_backend/lowering/runtime_calls.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/runtime_calls.phs) | — | `Lowered_Runtime_Calls` |
| [compiler-scpp/05_backend/lowering/scalar_ir.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/scalar_ir.phs) | `ir_decode_default` | — |
| [compiler-scpp/05_backend/lowering/selection.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/selection.phs) | — | `Lowered_Selection` |
| [compiler-scpp/05_backend/lowering/sequences.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/sequences.phs) | `lowered_sequence_instruction` | `Lowered_Sequences` |
| [compiler-scpp/05_backend/lowering/storage.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/storage.phs) | — | `Lowered_Storage` |
| [compiler-scpp/05_backend/lowering/strings.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/strings.phs) | — | `Lowered_String_Output` |
| [compiler-scpp/05_backend/lowering/structured.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/05_backend/lowering/structured.phs) | `structured_symbol` | `Structured_Lowering` |
| [compiler-scpp/compiler/dependencies.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/compiler/dependencies.phs) | `dependency_watcher`<br>`reference_callable_site`<br>`reference_call_node`<br>`reference_call_target`<br>`prepared_call_target`<br>`named_callable_target` | — |
| [compiler-scpp/types/async.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/types/async.phs) | — | `async_task_storage`<br>`concrete_async_task`<br>`nominal_async_task` |
| [compiler-scpp/types/definition.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/types/definition.phs) | `default_reset_type`<br>`presence_test_type`<br>`private_value_transfer_type`<br>`keyed_initializer_type`<br>`application_collection_type`<br>`destination_append_type`<br>`borrowed_append_cursor_type`<br>`collection_value_source`<br>`container_type`<br>`runtime_kind_type`<br>`collection_entry_source`<br>`subset_source`<br>`map_source`<br>`collection_map_source`<br>`sequence_map_source`<br>`keyed_map_source`<br>`same_family_map_source`<br>`entry_result_builder`<br>`keyed_result_builder`<br>`collection_filter_source`<br>`sequence_filter_source`<br>`keyed_filter_source`<br>`iterable_type`<br>`writable_iteration_type`<br>`key_iterable_type`<br>`counted_collection_type`<br>`membership_type`<br>`indexed_presence_type`<br>`application_indexed_presence_type`<br>`key_presence_type`<br>`coalescing_index_read_type`<br>`key_lookup_type`<br>`shared_value_lookup_type`<br>`text_builder_type`<br>`runtime_handle_type`<br>`runtime_field_type`<br>`runtime_field_getters`<br>`index_read_type`<br>`literal_key_interpolation_type`<br>`readonly_index_lookup_type`<br>`readonly_collection_slot`<br>`python_index_read_type`<br>`python_snapshot_index_read_type`<br>`scoped_byte_read_type`<br>`indexed_collection_type`<br>`sequence_initializer_type`<br>`native_sequence_type`<br>`filled_collection_type`<br>`appendable_collection_type`<br>`index_write_type`<br>`inserting_index_store_type`<br>`indexed_mutation_type`<br>`nested_index_storage_type`<br>`conditional_index_store_type` | `concrete_value_storage`<br>`collection_specializations`<br>`hash_key_specializations`<br>`append_entry_insert`<br>`keyed_entry_insert`<br>`positional_subset`<br>`positional_entry_key`<br>`same_type_subset`<br>`indexed_entry_read`<br>`checked_indexed_mutation`<br>`collection_keyed_store`<br>`ordered_keyed_store` |
| [compiler-scpp/types/position_index.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/types/position_index.phs) | `position_index_source` | — |
| [compiler-scpp/types/runtime.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/types/runtime.phs) | `published_runtime_call`<br>`runtime_export`<br>`runtime_call_candidate`<br>`inferred_runtime_factory` | — |
| [compiler-scpp/types/segment.phs](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler-scpp/types/segment.phs) | `segment_source`<br>`read_segment_source`<br>`write_segment_source` | — |
