# Physical operation audit of types and LLVM 2

Doc Status: planning

## Coverage

P10 review against `ddd203ee8`. A second manual pass read every file in both directories in full, including the role catalog, property hooks, closures and embedded LLVM bodies. Each method was checked against its callers, the facts it owns or consumes, and any relevant publication, failure and cleanup paths. The table gives a representative finding for each file. The counts come from a separate PHP token inventory and include constructors, destructors and interface declarations. Anonymous counts include arrow functions.

Cross-checks covered preparation, lowering, reference emitters, generator templates, profile and native proof scripts, and the PHS mirror. Historical mirror declarations do not establish active PHP call sites. The classifications identify the primary reason for retaining each group of decisions.

## `compiler/types`

34 PHP files with 1,350 named declarations, 29 anonymous functions and 6 getters.

| File | Named | Anonymous | Getters | Responsibility | Finding |
| --- | ---: | ---: | ---: | --- | --- |
| `async.php` | 6 | 0 | 0 | Provider | `composed_async_task::async_task()` rechecks the payload before reusing a wrapper, including the narrower checked nullable-int and unique result cases. |
| `availability.php` | 113 | 3 | 0 | Metadata | `same_as()` now compares unit grants and archive selections. `authored_export()` rechecks the source and arity before exposing installed targets. |
| `boxed.php` | 103 | 0 | 0 | Provider | `lower_cpp_path_lookup()` stages mixed children and publishes them in reverse. `prepare_boxed_arithmetic()` intersects flavor rows with possible kinds. |
| `callback.php` | 35 | 1 | 0 | Semantic | `callable_signature_index::element()` follows weak component keys with mode branches. `require_target()` separately checks declaration modes and origin. |
| `carrier.php` | 118 | 1 | 0 | Provider | `reserved_owner()` gates cleanup on the exact compact layout. `authored_collection_service()` checks the applied identity before returning a published service. |
| `conversion.php` | 2 | 0 | 0 | Semantic | `predicate_inputs()` accepts only direct operations, while `name()` masks transport bits before displaying them. |
| `definition.php` | 257 | 0 | 0 | Semantic | `compose()` intersects positive evidence and accumulates restrictions. `prepare_conversion()` carries extraction separately from scalar work. `calculation()` requires generated binder promotion. `table_policy()` no longer parses C++ names. |
| `enum.php` | 25 | 0 | 2 | Semantic | `settle()` clears weak lookup signatures on backing changes. `prepare_binary()` widens ordered integer-backed peers only. |
| `exception.php` | 19 | 0 | 0 | Semantic | `prepare_scalar_conversion()` separates optional presence checks from ancestor view changes. `uses_handle()` includes shared descendants. |
| `fixed_array.php` | 40 | 0 | 0 | Representation | `__construct()` preflights multiplication including empty rows. `lower_cpp_store()` checks the destination before RHS evaluation. `element_value()` materializes owned text. |
| `generator.php` | 15 | 0 | 0 | Semantic | `matches()` checks producer and both outputs. `prepare_scalar_conversion()` permits inference from fresh calls or explicit cursor moves. |
| `hash.php` | 55 | 0 | 0 | Provider | `normalized_word_table()` excludes the dedicated byte table. `weak_hash_type::runtime_method()` separates observation from pruning. `key_iterable_type` remains the authorization marker. |
| `library.php` | 78 | 6 | 0 | Metadata | `authored()` rechecks family provenance and exact arguments. `installed()` enforces individual endpoint modes. `verify()` checks sparse origin, boxed services, dependency closure and archive contents. |
| `library_generic.php` | 5 | 1 | 0 | Metadata | `__construct()` rebuilds the plan and compares the full `header()` before publication. Semantic and ABI digests remain separate. |
| `library_inline_record.php` | 17 | 2 | 0 | ABI | `producer_record()` verifies readonly ownership. `read()` rebuilds ordered, typed fields and marks verified process output by declaration. |
| `library_opaque_record.php` | 8 | 0 | 0 | ABI | `record()` permits the private JSON index under its owning module. `has_single_owner_layout()` excludes that second field. |
| `library_projection.php` | 16 | 0 | 0 | ABI | `describe()` derives dense stride and owner offsets separately. `verify_declaration()` rederives the row. `reachable()` rejects cycles and `verify_archive()` demands one symbol entry. |
| `library_query.php` | 2 | 0 | 0 | Provider | `bind()` validates service and provider dependencies, all four arities, exact argument types and borrow modes. |
| `library_record.php` | 9 | 3 | 0 | Metadata | `validate_tagged_record()` checks exact ordered provider tuples. `collect()` grants standard access only to selected archive records and reconstructs physical sparse plans separately. |
| `library_regex_fixed_order.php` | 3 | 0 | 0 | Provider | `routes()` selects row versus column shape by order. `writable_slot()` accepts exact endpoint spellings and their `_from` variants. |
| `library_regex_offset.php` | 11 | 0 | 0 | Provider | `read()` keys the trusted header by declaration. `prepared_match_output()` verifies nested row payload and ordered fields. |
| `native_abi.php` | 7 | 2 | 0 | Metadata | `load()` binds an SDK path and qualifier digest. `bind_output()` requires descriptor-free dense bytes and leaves the cached declaration intact. |
| `physical_description.php` | 17 | 0 | 0 | Representation | `align()` is shared by stride and product placement. `matches()` excludes destination overrides, while `tuple()` preserves the public convention. |
| `physical_lifetime.php` | 13 | 0 | 0 | Representation | `can_discard()` checks release of staged holds. `can_retire()` also requires authored access. `guarded_fields()` restricts nested implicit initialization. |
| `physical_storage.php` | 33 | 1 | 0 | Representation | `owner_bytes()` saturates before multiplication. `record()` limits recursion and cache to the query. `compose()` places completion words last. `binding_position()` checks binders before fixed providers. |
| `position_index.php` | 8 | 0 | 0 | Semantic | `observations()` admits stable reads and pre-factory writes. `verify_scope()` checks otherwise unindexed captures and enclosing loops. |
| `record_storage.php` | 4 | 0 | 0 | Metadata | `expression()` rejects authored retirement in transparent products. `declarations()` reconstructs private products in dependency order and demands a sparse field. |
| `resolution.php` | 48 | 0 | 0 | Semantic | `type_symbol()` tracks missing names and selected providers. `resolve()` defers open record evidence and gates sparse fields. Removed an unused private specialization wrapper. |
| `runtime.php` | 51 | 5 | 2 | Metadata | `physical_signature()` includes parameter modes and ordered pack tags. `selector_type()` ranks exact overloads first. `prepared_collection_scan` distinguishes snapshots from reusable cursor output. |
| `segment.php` | 26 | 1 | 0 | Semantic | `supports_key()` restricts keyed worker segments to canonical int64 and string. `prepare_scalar_conversion()` blocks rebinding and readonly upgrades. |
| `sequence_header.php` | 8 | 0 | 0 | ABI | `layout()` checks multiplication and alignment before placing the trailing discriminator. `counter()` accounts for a retained pointer. |
| `struct.php` | 166 | 3 | 2 | Semantic | `bind_layout()` and `invalidate_dependencies()` clear publication facts. `publish_capabilities()` waits for ready fields. `source_arguments()` checks source provenance. `require_destruction()` distinguishes lexical from runtime ownership. |
| `vector.php` | 26 | 0 | 0 | Provider | `components()` rejects opaque sparse products. `runtime_method()` keeps repeated construction on non-inline compact buffers. `numeric_membership_test()` bounds float-to-int conversion. |
| `void.php` | 6 | 0 | 0 | Semantic | Both `cpp_type()` methods spell void while `instance()` preserves distinct source return semantics. |
| `sdk_roles.json` | 0 | 0 | 0 | Metadata | Separate common and source sparse grants, nullable owner range grants and cooperative input and output grants. Role signatures and archive aliases remain explicit. |

## `compiler/05_backend/emit_llvm_2`

53 PHP files with 547 named declarations, 21 anonymous functions and 0 getters.

| File | Named | Anonymous | Getters | Responsibility | Finding |
| --- | ---: | ---: | ---: | --- | --- |
| `boxed.php` | 12 | 0 | 0 | Metadata | `inline_box_to_int()` supplies safe zero on nonfloating lanes. `private_boxed_float_calculation()` checks both tags and write-back kind. Qualified its fallback `\LogicException`. |
| `boxed_tables.php` | 24 | 0 | 0 | Representation | `private_boxed_path_store()` revisits keys after RHS and publishes in reverse. `@boxed.set` reserves before commit and releases staged keys on failure. `@boxed.remove` transfers surviving rows. |
| `buffers.php` | 20 | 1 | 0 | Representation | `dense_range()` refreshes both views after growth. `buffer_delivery_reset()` excludes guarded or sparse children. `read_projected_inline_buffer()` releases acquired scratch on decoder failure. |
| `composition.php` | 16 | 0 | 0 | ABI | `geometry()` checks offsets against emitted fields. `@compound.acquire` unwinds the partial row before completed rows. `@compound.assign_range` preserves the logical lifetime on overwrite. |
| `cooperative_archive.php` | 4 | 0 | 0 | Provider | `selection()` distinguishes absence from corruption. `archive()` checks the active receipt, generation and ABI. |
| `cooperative_words.php` | 14 | 0 | 0 | ABI | `word_frame_begin()` transfers only after allocation. `word_frame_destroy()` selects saved cleanup then retires captures in reverse. `word_frame_operation()` resumes from the saved child. |
| `curl.php` | 2 | 0 | 0 | Provider | `curl_capture()` checks arity, argument and result kinds. Native captures are opaque tokens with explicit release. |
| `datetime.php` | 12 | 0 | 0 | ABI | `datetime_calendar_helper()` writes only after conversion. `datetime_clock_helper()` checks scaled i128 bounds. `datetime_sleep_helper()` validates interrupted remainders. |
| `descriptors.php` | 21 | 0 | 0 | ABI | `shared_signature()` checks provider order and scratch bounds. `forward_descriptor()` separates insertion-order retirement from private discard. `checked_element()` checks logical bounds before changing the physical width. |
| `dump.php` | 23 | 1 | 0 | Representation | `dump_fields()` walks inherited base indices in schema order. `dump_nullable()` loads only live payloads and `dump_collection_column()` uses the bound child stride. |
| `dump_box.php` | 7 | 1 | 0 | Representation | `dump_box_steps()` checks every write. `dump_path_helpers()` compares active owners only and `dump_float_helpers()` drops the temporary on all exits. |
| `entry.php` | 5 | 0 | 0 | ABI | `entry_arguments_helper()` publishes the copied prefix after each append. `entry_environment_helper()` rejects embedded NUL and moves a copy only after success. |
| `fcgi.php` | 1 | 0 | 0 | Provider | `fcgi()` distinguishes pointer tokens, integer references and counted bytes. The body length is consumed by the borrowed view and omitted from the native call. |
| `filesystem.php` | 17 | 0 | 0 | ABI | `filesystem_path_helper()` excludes the text sentinel during validation. Measurement and predicates use target offsets. `filesystem_word_call()` checks propagation before storing results. |
| `filesystem_copy.php` | 2 | 0 | 0 | Provider | `filesystem_copy_helper()` compares both open identities before truncating. `filesystem_copy_bytes()` preserves the write offset on interrupted calls. |
| `filesystem_pin.php` | 5 | 0 | 0 | Provider | `filesystem_pin_stat()` publishes fields only on success. `filesystem_pin_text_helper()` drops failed appends. Close preserves errno for the authored caller. |
| `filesystem_scan_bridge.php` | 2 | 0 | 0 | ABI | `filesystem_scan_call()` validates compact external string storage and both indices. The bridge copies each bounded name before reading the next entry and replaces the owner only on success. |
| `filesystem_snapshot.php` | 2 | 0 | 0 | Provider | `filesystem_snapshot_helper()` reads at most one extra byte. `filesystem_snapshot_match()` checks regular files, size and time, with device and inode checked again before publication. |
| `filesystem_stage.php` | 1 | 0 | 0 | Provider | `filesystem_stage_helper()` bounds the directory, separator and terminator before allocation. Seal or copy failure rolls back the reserved pathname. |
| `generators.php` | 31 | 8 | 0 | Representation | `generator()` now delivers admitted `generator_word_call` through `cursor_local_word()`. `cursor_resume_call()` routes failures through `cursor_fail()` so a staged key retires before lexical cleanup. Captures drain in reverse order. |
| `io_stdout.php` | 11 | 0 | 0 | ABI | `stdout_word_helper()` includes room for a terminator. `archive_stdout_call()` propagates ordinary failures and terminates on cleanup failure under application dispatch. |
| `io_stream_owner.php` | 4 | 0 | 0 | Provider | `io_stream_open_helper()` validates both C strings. `io_stream_read()` grows for the sentinel, publishes completed bytes and drops on empty or failed reads. |
| `io_unix.php` | 2 | 0 | 0 | Provider | `io_unix()` maps timeout bits to double and separates paths from byte spans. `io_unix_receive()` returns host status separately and drops failed text acquisition. |
| `keys.php` | 7 | 0 | 0 | Representation | `group_masks()` guards the whole group. `value_equality()` avoids absent payload loads and uses ordered float equality. `key_operation()` uses the bound role and slot. |
| `managed.php` | 7 | 0 | 0 | Representation | `range_binding()` distinguishes assignment release from private discard. `stage_range()` rolls back only completed acquisitions. `managed_range()` acquires before relocating survivors on growth. |
| `mutation.php` | 2 | 0 | 0 | Representation | `compact_owner()` restores the inline representation before freeing the heap block. `repeat_suffix()` discards a failed private suffix using the same binding as staged ranges. |
| `mysqli.php` | 12 | 2 | 0 | ABI | `mysqli_id_slice()` validates tags against prepared arguments. `mysqli_bridge_call()` restores the temporary stack before branching on failure. `mysqli_connector()` separates counted views from C strings. |
| `nullable.php` | 5 | 2 | 0 | Metadata | `nullable_type()` verifies the reserved bytes. `nullable_inline_ops()` clears presence before disposal and distinguishes rollback from authored retirement. Reserved hash commit publishes before releasing the displaced owner. |
| `numeric.php` | 9 | 0 | 0 | Representation | `float_to_integer()` bounds before conversion. `quotient()` selects a safe divisor for the signed minimum. `real_quotient()` rounds ties to even. `integer_power()` omits an unused final square. |
| `ownership.php` | 22 | 0 | 0 | Representation | `member_type()` drives both layout queries and addresses. `write_owner()` acquires before replacement. `final_release()` consults completion flags and `cleanup_actions()` preserves the selected release order. |
| `parallel.php` | 22 | 2 | 0 | ABI | `caller_segment_overlap()` exempts empty and read-only pairs. `caller_batch_delivery()` keeps the first failure after join. |
| `parallel_each.php` | 13 | 0 | 0 | Representation | `each_batch_admission()` checks bounds before overlap. `each_batch_finish()` publishes successful results in list order. |
| `process_child.php` | 2 | 0 | 0 | Provider | `process_child_capture()` releases copied host bytes even when append fails. |
| `process_current_rss.php` | 2 | 0 | 0 | ABI | `process_current_rss_reader()` closes opened files before publishing page size. |
| `process_peak_rss.php` | 1 | 0 | 0 | ABI | `process_peak_rss_kib()` reads the target offset only on success. |
| `process_shell.php` | 2 | 0 | 0 | Provider | `process_shell_read()` reserves a terminator byte and drops failed output. |
| `regex.php` | 9 | 0 | 0 | Provider | `regex_name_shape()` bounds the snapshot alongside capture pairs. `regex_search_helper()` accepts zero as a full-match hit. |
| `regex_repeat.php` | 7 | 0 | 0 | Provider | `regex_repeat_open_helper()` publishes the two handles together. `regex_repeat_next_helper()` verifies capacity before copying. |
| `renderer.php` | 19 | 1 | 0 | ABI | `reusable_scratch()` takes the largest shared width. `instruction()` releases failed staging. `operation()` consumes owner initialization evidence. |
| `returns.php` | 22 | 0 | 0 | ABI | `layout()` and `failure_test()` preserve compact even alternatives. `propagate()` emits the selected edge cleanup before transfer. |
| `root_error.php` | 17 | 0 | 0 | Representation | `derived_error_descriptor()` gates authored retirement on the armed flag. `match_language_error()` retains the catch hold independently. |
| `sparse.php` | 11 | 0 | 0 | Representation | `includes()` checks exact verified units. `sparse_transfer_helpers()` validates complete relocation before moving any live row. |
| `sparse_provider.php` | 5 | 0 | 0 | Provider | `archive_input()` rechecks the receipt, archive and module. `verify()` binds the authored source generation. |
| `target.php` | 46 | 0 | 0 | ABI | `services()` consumes published aggregate service strings. `identity()` verifies the role stamp and hashes sorted relative lowering and renderer inputs. |
| `text.php` | 34 | 3 | 0 | Provider | `text_call()` runs rollback before propagation. `enum_projection()` compares backing words before narrowing. |
| `text_archive.php` | 8 | 0 | 0 | Provider | `publish()` validates the artifact before writing its selection. `path()` binds ABI, provider and digest. |
| `text_result.php` | 6 | 0 | 0 | Representation | `indirect_result_ops()` stages wrap before overwrite and deactivates the consumed source on delivery. |
| `ui.php` | 1 | 0 | 0 | ABI | `ui_gtk()` separates title byte length from terminated title storage and checks operand kinds. |
| `webview.php` | 1 | 0 | 0 | ABI | `webview_host()` frees owned host text after copying and borrows event text. |
| `word_result.php` | 6 | 0 | 0 | Representation | `word_result_instruction()` retains a copied owner before replacement and clears a moved source. |
| `worker_archive.php` | 2 | 0 | 0 | Provider | `archive()` verifies the selected probe signature and exact collections generation. |
| `worker_binding.php` | 7 | 0 | 0 | ABI | `ir()` checks the published frame and stubs before binding acquire/release command accesses. |
| `worker_host.php` | 2 | 0 | 0 | ABI | `storage_types()` uses the probed layout. `ir()` publishes the thread word only after successful creation. |

## Decisions across files

- Preparation still observes `writable_iteration_type`, `key_iterable_type` and `destination_append_type`. Lowering owns loop effects, membership and append execution. Removed uncalled C++ emitters, their template expansions, and unused unary, empty-local, probe, byte-view and async naming helpers. Numeric membership still has a direct lowering consumer. The compiler key traversal pair and its generated spelling were unused. `tools/api_generator/tests/hash_providers.py` covers the runtime next-key path independently.
- The vector recipe validates a Boolean destination-append permission and uses it to generate the compiler marker. Removed the obsolete helper template and private friend. The live destination helper remains in `emit_cpp/destination_append.hpp`. Table policy identifiers no longer come from stripping a C++ namespace.
- The nullable owner layout requires the compact policy, a selected standard origin, the matching source unit and the published payload. Per-child cleanup and Element range transport have separate requirements. Sparse traversal checks the authorized declaration and unit, two owner fields, key and value order and traversal methods. Source-only sparse products do not gain traversal.
- `AUTHORED_DROP_MASK` combines direct and nested destructor risks only where both exclude the same path. Separate bit tests still distinguish whole-value and embedded retirement. LLVM field geometry checks compare the selected layout to actual emitted fields. Fixed-byte extents and narrow widths are IR representation spellings. Service prefixes identify lowered host operations. None recovers a generic binder from its ABI name.
- `AUTHORED_AGGREGATE_RESULTS` maps published shapes to service strings. Carrier selection and lowering use the exact shape and LLVM 2 publishes its nonempty service. The lowered indirect payload map selects representation independently.

## Correctness findings and focused evidence

- Incremental availability could equate units with different source collection grants. `compiler/tests/physical_roles.php` reproduced the mismatch before the fix. Its source, sparse, archive and I/O checks now distinguish changed grants while preserving equal selections. A separate opt-in stdout probe checked equal versus changed bindings.
- LLVM 2 skipped a direct call in a yielded word. The cursor now dispatches through `generator_word`, with void handled separately. The new `boxed_cursor/text_keyed_call.phs` observes both calls, preserves the first delivered pair after the second call fails and runs the finalizer. The dev002 boxed cursor qualification passed Debug and Release, including eight allocation denials for this case.
- A managed buffer overwrite ran the old row’s authored destructor. A failed tail acquisition could also retire a private staged prefix as published. Native stage and growth witnesses confirmed assignment must release displaced members and rollback must discard staged holds. Direct and projected LLVM 2 paths now apply these rules. `record_vector_copy/range_check.py` passed Debug and Release on dev002, including all 20 allocation denials and observable truncate, erase, clear and scope retirement. The separate native and Runtime 2 copy, assignment and replacement comparisons passed. A focused trusted repeated-construction probe also released all storage on nine injected failures. Nested compact, wide and inline owners passed 84 additional denial probes. Wide and inline descriptors can have no member entries yet still need private discard for an owned row. The resolver follows the dense child layouts and publishes that requirement for LLVM 2.
- PHP 8.5 lint, compiler publication, compiler and numeric generator checks, the quick hash-provider check, standalone fundamental publication and Runtime 2 frontend checks passed. In a reduced recipe, false and absent destination-append permissions withdrew the marker and a string failed validation. Focused compiler checks covered unary operators, integer updates, async, foreach, physical description, symbolic projections, descriptors, roles, lifetime and qualification.
- During the helper cleanup, `fixtures/lowered_ir/destination_append` with `append_rows` selected matched the baseline byte for byte in C++ and LLVM. A staged packed-history application and text provider also matched and passed `opt-18 -passes=verify` at that point. The subsequent lifetime and generator corrections intentionally change emitted LLVM. Their focused checks above cover runtime behavior.
