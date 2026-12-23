# K-C verification on dev002

Doc Status: planning

[Goal](goal_kc.md) · [K-B](kb_results.md) · [Physical completeness follow-up](../type_family_completeness/goal_t.md)

Compared K-B `05e72ad12` with K-C through `a84dc67e7`. The two families keep separate identities, 24-byte values aligned to 8, existing C++ signatures, source permissions and defaults. Rebuild the runtime and publish matching SDKs for the additional private compiler entries.

## Decisions and checkpoints

- C1–C2 at `86fb4091c` passed 156 focused CTests and installed Element and compound tests for both SDK producers and both consumers. Lowering passes the prepared provider into input conversion. The storage registry supplies field, capture and static layout and cleanup selection. Three reverse mappings from cleanup to semantic type disappeared.
- C3 through `3c2128c3a` passed the delivery and Element checks under instrumentation. The existing fresh result path serves direct shared free calls into disjoint destinations. Register cleanup after successful construction. Existing destinations, receivers, discarded calls and argument snapshots keep their lifetime rules. Bitwise, shift and concatenation calls deliver the fixed result directly. Initial execution improved but the intermediate executables grew by about 37 KB. C4 reversed the growth.
- C4 through `a664eb63f` verifies every runtime kind, missing case, flavor and direction against the widened plan before forwarding. Incompatible metadata fails generation. The private equality entry applies the inequality flag only after successful equality. C++ uses typed calls. LLVM sends a destination, ordered operands and policy to a precompiled entry. String output is fresh, box output is live, and scalar output is a word.
- C5 through `a84dc67e7` added a direct emission check and exercised early cursor abandonment and exhaustion. See [permanent delivery gate](../../../compiler/tests/compiler_capabilities/standard_collections/boxed_delivery.py).

Selected implementation excerpts from lowering

```php
return $type instanceof boxed_type_definition ? builtin_drop::from($type->name) : null;
```

```php
if (!$signature?->shared || $signature->output !== $slot->type) return false;
$signature->construct_into($slot);
$this->scoped(fn() => $this->bound_call($source, $signature, $slot));
$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, activate_result: true);
```

[Table mutation](../../../runtime/src/boxed/boxed_value.cpp#L115) owns copy-on-write. Mixed detaches a shared table before mutation and publishes the prepared table after success. Dynamic retains shared identity. Lowering cannot generally observe all owners. Direct delivery removes a redundant temporary while preserving the original snapshot.

## Coverage

Repeat the [K-A gate](ka_results.md#integrated-verification) and [K-B commands](kb_results.md#final-integrated-checks) with numeric enabled. Include `boxed_delivery.py` in the same loop and compile [boxed_binary.cpp](../../../tools/api_generator/tests/boxed_binary.cpp) with the matching headers and runtime, boxed storage and packed storage archives.

- 156/156 focused CTests and both additional yield-foreach tests passed. The kind and generator checks and standalone native entry test passed. The generic gate passed 244 checks and 16 storage checks. Element 38/43, HashKey 11/43, Integer 7/43. Both boxes qualify for Element alone among these three.
- Each installed producer passed 141/200 construction and storage cases and 210/300 access cases, including all 20 boxed cases. The other rows are unchanged preparation diagnostics, including expected restrictions. No expansion of generic constraints.
- Both producers crossed with both consumers passed all seven installed drivers. Each pairing checked 252 scalar peer observations and seven normal and exceptional delivery outcomes. Tested negative signed and high unsigned peers, operand order, checked failures, heap strings, NUL, aliases, discarded values and cursor cleanup. ASan on instrumented IR and ASan/UBSan on C++ with the K-B libc++abi exception workaround. Exhaustive equality runs use ordinary binaries.
- Incremental edits switched the managed record field from mixed to dynamic, rejected invalid HashKey use and recovered to mixed. Recovered and edited outputs matched clean builds. Unchanged applications skipped rebuild and link.

## Matched performance

The [K-A Copyable workload](ka_results.md#matched-performance) duplicates both families and checks stdout 3000000 over one million iterations. Each side used its matching prebuilt LLVM SDK (`fddbe8027def` and `3cbaf501ce67`), Clang 18.1.3, libc++, -O1, no debug information, one job, system linker and no PCH. Separate caches, one warmup, five alternating clean application builds per variant, median of five execution medians with five runs each. Peak KiB is GNU time peak per build. Three unchanged repetitions checked output and executable timestamp. No performance claim for other workloads.

| Emitter | Clean s | Unchanged ms | Peak KiB | Run ms | Generated bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ K-B | 1.15 | 110.6 | 125952 | 45.521 | 11103 | 828488 |
| C++ K-C | 1.16 | 111.4 | 125952 | 26.708 | 11125 | 769192 |
| LLVM K-B | 0.88 | 156.6 | 113152 | 54.271 | 10266 | 842696 |
| LLVM K-C | 0.88 | 149.8 | 113408 | 29.455 | 9886 | 783416 |

Native wall includes toolchain qualification and link. C++ qualification is the reported gate and link is the Ninja program step. LLVM includes publication in link. Frontend, optimizer and code generation are separate main-unit Clang time traces, nested within compilation and unsuitable for summing with native wall. LLVM consumes IR directly.

| Emitter | Native ms | Qualification ms | Frontend ms | Optimizer ms | Code generation ms | Link ms |
|---|---:|---:|---:|---:|---:|---:|
| C++ K-B | 990.34 | 3.92 | 281.36 | 3.71 | 2.71 | 50 |
| C++ K-C | 1006.73 | 3.86 | 274.28 | 3.56 | 2.36 | 51 |
| LLVM K-B | 720.02 | 584.33 | — | 2.99 | 2.98 | 63.58 |
| LLVM K-C | 724.17 | 597.88 | — | 3.02 | 2.73 | 56.99 |

The separate duplicate/bit-and/shift probe went from 7839 IR bytes plus 977 auxiliary C++ bytes to 6905 IR bytes alone. Optimized Clang -O2 assembly calls the two checked binary entries directly. The explicit integer casts still extract. The operators no longer produce boxes for immediate extraction.

## Counts and boundaries

| Measure | K-B | K-C |
|---|---:|---:|
| Exact mixed/dynamic PHP class references in lowering and emitters | 18 | 2 |
| Reverse mappings from drop to boxed source type | 3 | 0 |
| Binary implementations with their own runtime decisions | 462 | 150 |
| Narrow forwarding functions | 0 | 312 |
| Original fixed-result signatures forwarding to direct implementations | 0 | 36 |
| Additional private LLVM C entries | 0 | 150 |
| Generated boxed.cpp lines / bytes | 4688 / 228114 | 3808 / 215072 |
| Isolated -O1 object text bytes / global text symbols | 225833 / 659 | 159759 / 845 |
| Linked scpp::boxed_ / scpp_boxed_ global text symbols in each timing binary | 522 / 0 | 558 / 150 |

The generator uses one lossless integer policy and checks directional plans. The 498 typed definitions comprise 150 canonical bodies, 312 narrow forwarders and 36 compatibility forwarders. All previously defined global symbol names in the isolated object were retained. The timing program links the entire object even when it uses no binary operators. Packaging or dead stripping could reduce retention later. The two remaining exact class references select native result payload eligibility and callback ABI kind. Five preparation references remain unchanged. These are counts of identifiers, not total family knowledge.

The four installed Element groups still have 7 generic, 2 buffer, 1 record and 0 local collection bodies and no concrete generic fallbacks. Each SDK retains 23 public collection methods and 3 private helpers. LLVM still requests 4, 2, 2 and 3 runtime adapters for generic, buffer, record and collection programs, each with one auxiliary C++ unit. Python equality, literal null identity, unary and compound paths remain separate. Refresh application C++ dependencies after T. Managed delivery to existing destinations and arbitrary method receivers needs distinct alias evidence.

Measured changes through `a84dc67e7`, pairing replacements within zero-context hunks

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 56 | 120 | 38 |
| Generator | 69 | 5 | 0 |
| Tests | 224 | 1 | 0 |
| Planning | 89 | 8 | 0 |

Mechanical style checks had the same 448 baseline lines after normalization. Independent generator and test work proceeded alongside lowering. The integrated checks covered their shared boundary. There was no serial timing control.
