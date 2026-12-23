# B0 · Dead code before optimizer visibility

Doc Status: planning

2026-12-17 · Baseline `434d01f65` · [Goal queue](physical_type_descriptors.md#goal-queue)

## What qualified for removal

I screened 241 handwritten compiler PHP files for declarations and calls, including 745 class, interface, trait and enum declarations and 1,077 private methods. The initial reference scan included 515 PHP files across compiler and tools, including generated output and tests. I checked candidate names across the repository, including test scripts, templates, metadata and the separate PHS mirror, and traced the former consumers to the retired C++ emitter. The frozen archive was excluded. Text searches identify candidates and can miss computed names or hide unused methods with common names.

| Removed from the active PHP compiler | Evidence |
|---|---|
| `cpp_declaration_requirements`, `cpp_generator_layout`, `cpp_resume_context`, `cpp_resume_loop` | No remaining construction or consumers. The loop type appeared only in the obsolete context's annotations. Partitioning still uses `cpp_scoped_declaration` and `cpp_program_output`. |
| `ast_resume_scope` and two implements clauses | Only the discarded context described this interface. The live AST still owns `lexical_root()`. [Generator transfers](../../../compiler/05_backend/lowering/generator_control.php) use live depths and parent links. |
| `borrowed_snapshot()`, `in_nullsafe_index_run()`, `cpp_case()`, `lower_cpp_invoke()`, record `uses_helper()` | Commit `36db302c4` removed the calling emitter. No current callers, generated references or test hooks were found. Dependency watches and the private collection reader remain live. |

The only remaining caller of `reads_collection` passes a parameter. A local declaration is a disjoint AST class. This eliminates the snapshot-only branch and leaves the parameter case intact.

```php
private function reads_collection(ast_expression $value, ast_parameter_declaration $collection, ?ast_parameter_declaration $key): bool
```

```php
if ($key !== null) return $index instanceof ast_name_expression && $index->refers_to($key);
return $index === null || $index->is_effect_free_literal();
```

## Retained for review

- **Async binding.** The old promise header, forward declaration and C++ naming helpers lost their emitter. Preparation still calls `async_task()` for admission. Decide whether to retain a canonical binding or use a capability query before removing identity construction and caching.
- **Generated strategies.** Review `cpp_direct_binary`, `cpp_value_helper`, `cpp_compound_operator` and `cpp_unary_reorderable` against their metadata and generator tests. Some tests inspect emitted text. Other apparently unused collection methods have executable callers in Python-hosted PHP, including `lower_cpp_store` and `list_initialization`.
- **Native and runtime.** Of 430 distinct literal C-linkage `scpp_*` definitions or declarations scanned in compiler and runtime C++ sources, 282 names appeared just once in the scanned code. LLVM constructs names such as `scpp_{$kind}_init`. This count cannot establish dead exports. Keep vector storage's `append_trivial` and `try_append_spare` until B2 reviews header consumers and checked append.
- **Public tools and mirror.** Keep `collect_file` and `require_one` pending an API review. The separate PHS migration stubs and historical inventories remain unchanged.
- **Confirmed live.** All 129 scalar opcodes had a lowering reference when the IR builder was included. It emits `union_require` itself. The async runtime test constructs `VoidConcreteType` outside the generator directory.

## Verification on dev002

- `ctest --preset default -j24` passed 952 of 977 in 100.67 seconds. The 25 failing test IDs and names matched A4–A6. The nullsafe vector test still fails at revision zero with the same indexed-read diagnostic at 1:139.
- After removing three obsolete callback group markers, reran the 26 capability tests and native named callbacks. All 27 passed. The separate style check still fails. The nine edited files pass PHP lint and have the same 33 style findings as baseline after normalizing line numbers. Generator finally passed alone in 1.63 seconds.
- Re-emitted 146 batches per backend from the [A4–A6 replay](physical_descriptor_a4_a6.md). File sets and bytes matched for 79,606 C++ and 79,751 LLVM-side files. Nine additional grouped fixtures including generator finally matched across 41 files. This is emission equivalence. The matrix executables were not rebuilt or rerun for B0.
- No changes to tests, generated output, runtime ABI or source contracts. No performance claim. No observed API retry or unexplained interval over four minutes.
