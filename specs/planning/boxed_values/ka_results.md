# K-A verification on dev002

Doc Status: planning

[Goal and acceptance criteria](goal_ka.md) · [Release sequence](../v0.2_release/README.md)

The baseline is `724c7c695`. Contracts landed at `0c822dcc9`, grouped tests at `9207ed983`, provider changes at `e1faa8d4d` and the retained field fix at `fb2b9a35b`. The latter changes retained field initialization only. No default, public layout, conversion or operator changed.

## A2 checkpoint

Both public and private types passed target size and alignment checks and nonthrowing default construction, copy, move, assignment and destruction assertions. Both are 24 bytes aligned to 8. The measured provider must fit fixed scratch. Storage, transfer and range operations use the existing descriptor conventions. The two new private range symbols live in precompiled support. Each box retains its old payload and tag.

The native range check copied, relocated, retired moved-from storage, shifted and destroyed real elements under sanitizers. Mixed detached and dynamic retained identity. The generic gate passed 244 checks and 16 storage checks before collection integration. Of 43 candidates, 38 qualify for Element, 11 for HashKey and 7 for Integer. Among these three capabilities both boxes qualify only for Element. No throwing copy was simulated for a nonthrowing provider.

## Integrated verification

Run [boxed_elements.py](../../../compiler/tests/compiler_capabilities/standard_collections/boxed_elements.py) with WORK and `--sanitize` after the standard collection publications and checkout archives. Also run `boxes.py`, `generic_capabilities/run.sh` and the [eligibility matrix](../../../compiler/tests/compiler_capabilities/element_eligibility/matrix.php) with and without `--access`. SDK pins on dev002 were `d75604e39c5c` (C++) and `85c7e8f889e1` (LLVM). Each installed client used an isolated compiler and a pinned package without source files.

| Probe per installed producer | Before | K-A | Remaining preparation diagnostics |
|---|---:|---:|---:|
| Copy, buffer, list, map | 133/200 | 141/200 | 59 |
| Read, reuse and writable traversal | 198/300 | 210/300 | 90 |

All 20 boxed rows passed for each producer. The matrix counts source cases, with both emitters checked for admitted cases. It includes intentionally rejected and unpublished types. Reassess the latter in [T1](../type_family_completeness/goal_t.md) after K-C.

- Both SDK producers crossed with both application emitters passed the four PHS groups and immutable Python tuple round trips. Tuple mutations failed as expected. Twenty sanitized group executions passed. C++ used ASan and UBSan, LLVM IR used ASan instrumentation. Separate self-aliasing generic reference replacement passed all four sanitized pairings. Existing box regressions passed on checkout and all installed pairs.
- Exercises include discarded results, null, embedded NUL, heap text, mixed copy-on-write, dynamic identity, aliased growth and resize, removal, nested lists and maps, record fields and exception cleanup. A discarded generic result initially received an eight-byte destination. Managed delivery now supplies full storage and cleanup.
- Unchanged runs skipped rebuild and link. A record field and source switched from mixed to dynamic, changing output from 17 to 77. An invalid HashKey application failed during preparation. Recovery restored 17. Edited and recovered outputs matched fresh builds in each pairing. This measures behavior, not byte-identical executables.
- Installed pre-optimization counts across four groups were seven shared free bodies, two shared buffer bodies including one record method, one shared record snapshot and zero local collection algorithms. No concrete generic implementations appeared. Each archive had 23 public collection methods and three private shared helpers. The two canonical providers serve all runtime payload kinds.
- LLVM requested 4, 2, 2 and 3 runtime adapter symbols in the generic, buffer, record and collection programs respectively. Each produced one auxiliary C++ source. The scalar timing client required zero. Refresh application dependence after T.
- Checkout passed both emitters for generic values, direct buffers of each family and the reordered buffer group. Retained buffers still produced two concrete fill and two concrete relay implementations per backend. Checkout vectors lacked published specializations and the legacy typed hash initializer reached unsupported lowering. These are legacy gaps. Installed lists and maps passed without new specializations. Single-family clients passed. Single-family SDK publication remains unavailable because `sdk_boxed` currently requires both families and structural codecs.

## Matched performance

The minimal Copyable regression in the goal ran one million iterations duplicating mixed 1 and dynamic 2, adding both casts and checking stdout 3000000. Each compiler used its matching prebuilt LLVM SDK. Baseline pin `dc25f7e148b0`. Candidate `e1faa8d4d`. Clang 18.1.3, libc++, -O1, no debug flags, default system linker, one job, no PCH. Separate cache directories, one warmup, five alternating clean application builds per variant. Qualification still ran per build. Times are medians, including process startup. Execution uses the median of five runs per build. Peak RSS is the maximum reported by GNU time per build, not a simultaneous sum.

| Emitter | Wall s | Peak KiB | Execution ms | Generated source or IR bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|
| C++ baseline | 1.27 | 124672 | 46.276 | 2462 | 824456 |
| C++ shared | 1.26 | 125952 | 46.882 | 11103 | 824128 |
| LLVM baseline | 0.95 | 113408 | 35.467 | 8479 | 837392 |
| LLVM shared | 0.96 | 113152 | 48.682 | 10266 | 842432 |

| Build | Native ms | Qualification ms | Objects ms | Link/publication ms | Frontend / optimizer / codegen trace ms |
|---|---:|---:|---:|---:|---:|
| C++ baseline | 1055 | 599 | 389 | 57 | 292 / 3.9 / 4.6 |
| C++ shared | 1041 | 599 | 390 | 54 | 314 / 5.1 / 4.2 |
| LLVM baseline | 738 | 607 | 70 | 59 | n/a / 3.3 / 3.7 |
| LLVM shared | 753 | 624 | 69 | 58 | n/a / 3.6 / 3.7 |

C++ phase times come from Ninja and LLVM from the native report. Separate Clang time traces sum events across units in one replay. Nested trace events cannot be added to build wall time.

Both backends went from two concrete duplicate bodies to one shared body. The LLVM loop regressed by 37% on this workload. The emitted successful path stages a 24-byte result, move-replaces the destination and drops the temporary twice per iteration, once for each call. Check direct fresh delivery in K-C while preserving cleanup on failure and discard. The timing alone cannot attribute the entire difference to those calls.

## Change accounting

Relative to the planning commit through `fb2b9a35b`, pairing replacements within zero-context hunks, compiler changes added 73, changed 17 and removed 29 lines. Generator changes added 11. Tests added 376 and changed 3. Contracts added 35. Separate roadmap and T planning added 144 and changed 1. Generated files stayed outside Git. The mechanical style check reported the same 448 lines as baseline after normalizing paths and line numbers. No full release-suite claim is made.

The common storage provider and discarded result paths use these decisions.

```php
if ($slot = Element_Provider::managed_slot($type)) return 'element_' . $slot;
if ($destination === null && $signature->boxed_result()) return $this->box_operand($site);
```
