# Goal 11 — Forwarding physical capabilities through record methods

Doc Status: planning

The reference is Goal 10 at `e2d066fff` on `codex/unified-generics`. The [original matrix](goal10.md) had 18 accepted applications that needed concrete bodies. Seven involved whole values, seven involved Integer calculations and four involved HashKey. All 233 admitted applications now use shared lowering. The original seven semantic diagnostics and 132 declaration-limit cases are unchanged.

## How the compiler selects operations

The receiver and method type parameters occupy distinct declaration positions. In a method on `Duo<A,B>` with parameter `C`, slot 2 remains C even when the caller uses the same concrete type for A and C. The parser retains receiver parameter names during initial parsing and body reparsing so a cast to A works inside the method.

[Preparation](../../../compiler/04_analyze/prepare/element_contract.php) records operations, inputs written by the body and required projections. A [record projection](../../../compiler/04_analyze/prepare/record_projection.php) maps those demands to the actual arguments, receiver fields and output places. The existing call graph propagates demands until stable. Graph publication clones the mutable projection so an edit can remove a transitive demand. Incremental callers observe the published convention.

```php
$this->providers["d$index"] = [$index, generic_projection::element];
if ($equal) $this->providers["eq$index"] = [$index, generic_projection::equality];
```

* An Element descriptor supplies storage and lifetime operations for a particular binder. Only written by-value inputs need a private mutable place. Free functions and methods share result delivery, including physical subword reloads and managed members.
* Integer operations use the descriptor for the actual calculation or destination. Same-binder operands retain width. A widened result uses the prepared conversion before publication. Failures leave caller storage unchanged.
* Equality is independent of byte size. Nullable equality tests presence before payload access, skips inactive bytes and ignores padding. Floating equality compares values, including signed zero and NaN. Integer-backed enums use the compact value width.
* Indexed operations request slot stride separately. An enum in a vector can occupy a wider slot than the scalar stored in a field. A helper returning its fallback argument needs no stride. A subsequent edit reading a slot adds the stride through both forwarding methods.
* Hash operations select the policy of the table they access. Identical symbolic tables share one policy. Swapping the order of independent tables or mixing a vector with a hash does not change the key or value binding.
* Ordinary concrete traversal also uses the existing checked sequence and scalar wrapper operations. Owner-key membership scopes its temporary retain. Three stale record iteration calls now use the existing sequence publication operation.

[Lowering](../../../compiler/05_backend/lowering/scalar_ir.php) binds each projection in the existing scalar signature. Both emitters consume the same operations. The private generated convention changed where extra providers are needed. Rebuild callers and callees together. The public runtime ABI and source contracts are unchanged.

```php
$physical->bind_projection($kind, $type, $i === $plan->result);
```

## Verification

The [per-suite counts](goal11_matrix.csv) come from independent source programs. Each program is prepared separately, lowered and emitted on both targets. An application counts as shared only when the probe and its required helpers share and no concrete implementation remains. A successful emission alone says nothing about runtime behavior. The [runner](../../../compiler/tests/compiler_capabilities/unified_composition/run.sh) then groups compatible cases into native executables and checks values, effects, failure messages and exit codes.

| Application outcome | Goal 10 | Goal 11 |
|---|---:|---:|
| Shared throughout | 379 | 1,767 |
| At least one concrete implementation | 1,307 | 0 |
| Unexpected frontend rejection | 10 | 0 |
| Lowering failure | 71 | 0 |
| Expected semantic diagnostic | 16 | 16 |
| Unpublished vector application | 4 | 4 |
| Outside declaration arity | 132 | 132 |
| Total | 1,919 | 1,919 |

Tests cover transferred and borrowed scalars, handles, native and inline values, managed field construction, independently constrained operands, subword reloads, iteration, control flow, checked operations, collection mutation, aliasing and forwarding. The final 112 mixed cases combine HashKey, Element with Equatable, and Integer across one method, checking both the result and the exact list of forwarded providers. All 112 requested three descriptors, one slot stride and one table policy. Only the 84 using equality requested a comparator. In the layout suite eight length-only cases needed no such provider. The original matrix is included once. The ten initial frontend gaps were seven receiver-binder casts and three owner-reference applications. The latter now prepare and execute symbolically. The concrete control still rejects them.

All 253 native groups passed on C++ and LLVM for each of `shared`, `visible` and `inline`, for 1,518 executions. Each policy produced identical individual verdicts and projection counts. Eight groups per backend and policy require checked failure, the exact message and the original value or ordered effects. The lifetime harness separately injects failure at each of five acquisitions and checks successful delivery, LIFO release, no partial result and unchanged caller values. The native tests used Clang 18.1.3, C++23, libc++, -O2 and ASan/UBSan. LLVM IR explicitly received address instrumentation. UBSan covers Clang-compiled sources. Reused runtime archives were not rebuilt with sanitizers. The existing libc++ allocation mismatch workaround was active and leak checking remained enabled.

A further 240 sanitizer executions passed across the combined, boundary, optional and indirect suites. Each of 30 groups ran on both targets with opaque and visible shared bodies at both `-O0` and `-O3`. Another 76 passed with `-Os` on the combined, optional and effects suites under both policies. To repeat, set `OPT` to the desired level and run `native.sh` against a fresh copy of the corresponding generated suite directory with `SCPP_GENERIC_VISIBILITY` set to `shared` or `visible`.

The [incremental replay](../../../compiler/tests/compiler_capabilities/unified_composition/edits.php) matched fresh output through eight original and eighteen method edits in each backend and policy, including failed publication, recovery and no-op rebuilds. It checks the transitive stride in the outer method's actual signature. The eight-fixture census retained 104 ordinary shared algorithms and no concrete fallbacks. Nine related capability suites and six authored generic checks passed, including incremental records.

The clean default preset on dev002 passed 962/982, up from 957/982. Every remaining failing name was present on the reference. The five recovered tests were `compiler_collection_subset`, `compiler_collection_transforms`, and the three record filter, map and transform lowerings. The two default CTest runs took 90.03 s and 140.41 s respectively. These single parallel suite runs include tests and native builds under varying load. Use the paired compilation measurements below for performance comparisons. The local mechanical style comparison produced 413 findings before and after with identical messages and paths after line-number normalization.

<details>
<summary>Twenty failing CTest names shared by both revisions</summary>

- `compiler_style`
- `compiler_list_initialization`
- `compiler_list_initialization_native`
- `compiler_list_initialization_ownership`
- `compiler_keyed_initialization`
- `compiler_keyed_initialization_ownership`
- `compiler_vector_operations`
- `compiler_vector_operations_native`
- `compiler_indexed_updates`
- `compiler_indexed_updates_native`
- `compiler_lowered_ir_flow`
- `compiler_lowered_ir_cleanup`
- `compiler_php_nullsafe_call_index_vector`
- `vector_provider_exports`
- `runtime_provider_application_cache`
- `runtime_submodule_providers`
- `generator_parity`
- `runtime_family_contract`
- `scalar_contract`
- `native_qualification_cache`

</details>

### Many applications of the same declaration

The [split-source grids](../../../compiler/tests/compiler_capabilities/unified_composition/scale.php) call the same four methods repeatedly with distinct and repeated choices for A, B and C. Each cohort is a separate build. A count summed across cohorts includes independent compilations of the same source. The specialization control can reuse concrete receiver-only methods inside a cohort.

| Grid | Substitutions | Cohorts | Shared bodies per cohort | Concrete bodies per shared build | Concrete control total |
|---|---:|---:|---:|---:|---:|
| Whole values | 4,096 | 64 | 4 | 0 | 16,576 |
| Integer widths | 343 | 7 | 4 | 0 | 1,372 |
| Equatable | 512 | 8 | 4 | 0 | 2,048 |
| Nullable scalars and floating point | 1,000 | 20 | 4 | 0 | 4,000 |

These 5,951 substitutions are separate from the independent matrix. Both routes run on both targets. Three axes are possible through a two-parameter receiver and a method parameter. Direct declarations with three type parameters still require a language decision. Four independent applications remain unpublished across `vector<int8>`, `vector<int16>` and `vector<byte>`. The test driver keeps all generated cases outside the worktree.

## Differential findings and boundaries

Forced specialization (`SCPP_SHARED_GENERICS=0`) is an additional control. Its 1,764 emitted applications include no lowering failures. During development the control exposed 34 unsupported concrete traversals and three unavailable owner-key membership calls. The final replay eliminated those 37 lowering failures. This control still has two distinct issues.

1. Three applications in `compareForward` and `compareMixed` fail preparation with `Reference argument requires exact storage type Box`. Passing an implicit class handle field through a concrete const-reference helper encounters the declared type versus storage type distinction. Preserve exact borrowing until there is a common proof across the concrete call boundary.
2. On LLVM the two control groups first fail at `byte,Shade,uint32`. The caller passes a compact field address and the concrete helper loads i64. A separate probe reproduces this with an ordinary function and a byte or compact integer enum field. Both shared generic targets pass. The plain C++ value check passed, which does not prove live aliasing for all argument orders. A temporary copy would violate [reference lifetime](../../native_reference_safety.md) when another argument changes the selected field. Review the ordinary physical reference convention for normalized locals, compact fields and onward forwarding together. The test stops at the first discrepancy in each executable, so later checks in these two control groups are inconclusive.

A minimal plain reference probe follows. Replacing the helper with a shared `compare<T>` constrained by `Element,Equatable` and calling `compare<byte>` preserves the one-byte read.

```php
function compare(const byte &$a, const byte &$b):bool { return $a === $b; }
struct Probe {
    public byte $x;
    public byte $next;
    public function inspect(const byte &$arg):bool { return compare($this->x, $arg); }
}
$x byte = 11;
$p Probe;
$p->x = $x;
$y byte = 99;
$p->next = $y;
if (!$p->inspect($x)) { return 1; }
return 0;
```

The first boundary draft required signed int32 maximum plus one to wrap. The specialization control exposed native signed overflow under UBSan. The [Integer contract](../../metaprogramming_contract.md) makes no such guarantee. The final cases approach both signed endpoints from within range and separately verify unsigned wrapping, explicit range checks and zero divisors.

The first timing fixture also exposed a bool result reloaded as a full uninitialized word on the reference opaque route. The permanent `resultWidth/flag` case checks both boolean values after a cast. The timing control uses the same integer constant workload on both revisions.

## Compilation and execution

The [method benchmark](goal11_methods.csv) uses four algorithms in a different source unit from their callers. With default visibility the implementation count changed from two shared and five concrete to four shared and zero concrete. The forced reference built nine concrete algorithms. The [composition benchmark](goal11_composition.csv) retained three shared and zero concrete, with eight concrete in the forced reference.

The tables compare Goal 10 and Goal 11 with default visibility on dev002. The CSV files also contain the opaque builds (`old` and `shared`) and the forced specialization reference (`spec`). Each fixture used three campaigns, each with ten configurations shuffled within each round. Each cell reports the pooled median of nine builds, 33 executions or three size inspections per configuration. Each workload checks 250,000 calls on CPU 6.

Clang 18.1.3, C++23, libc++, `-O2 -g0`, no LTO, serial builds and single-threaded LLD. Each build reused the driver object and runtime archives with no PCH or compilation cache. Total wall includes PHP and the native build through linking. Lowering and emission are inside PHP. Frontend and backend are cumulative Clang trace times, with optimization inside the backend. Link wall includes the driver invocation. Medians need not add up.

| Split method fixture | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| PHP wall, ms | 123.927 | 126.149 | 122.892 | 127.102 |
| Lower and emit, ms | 3.097 | 2.881 | 2.867 | 2.775 |
| PHP peak, bytes | 23998208 | 24122968 | 24154712 | 24268584 |
| Native wall, ms | 453.239 | 397.067 | 154.747 | 156.994 |
| Total wall, ms | 576.778 | 523.369 | 278.786 | 280.863 |
| Clang frontend, ms | 329.46 | 271.392 | 24.4 | 23.253 |
| LLVM backend including code generation, ms | 24.296 | 31.759 | 24.906 | 24.341 |
| Optimizer, ms | 12.778 | 19.67 | 12.418 | 13.113 |
| Link wall, ms | 46.979 | 45.32 | 48.658 | 46.492 |
| Emitted source and IR, bytes | 46096 | 44847 | 27186 | 29989 |
| Optimized IR text, bytes | 41629 | 35603 | 24952 | 20135 |
| .text, bytes | 422569 | 422649 | 538137 | 542377 |
| Stripped file, bytes | 638960 | 638976 | 829336 | 834968 |
| Shared calls left in nine callers | 0 | 0 | 0 | 0 |
| Constant selection, ns | 1.095 | 1.105 | 1.116 | 1.326 |
| Read, ns | 1.095 | 1.114 | 1.112 | 1.314 |
| Constant int8 increment, ns | 3.742 | 1.752 | 4.614 | 1.976 |
| int64 increment, ns | 2.639 | 1.752 | 2.858 | 1.971 |
| uint32 increment with casts, ns | 4.395 | 2.858 | 6.368 | 3.736 |
| Integer table creation and lookup, ns | 81.085 | 79.903 | 83.325 | 85.767 |
| Branch, ns | 1.761 | 1.753 | 1.752 | 1.971 |
| String table creation and lookup, ns | 115.231 | 110.559 | 121.293 | 115.191 |
| Managed output and comparison, ns | 108.961 | 109.386 | 111.448 | 111.447 |

C++ build time fell 9.3% on this fixture. LLVM build time rose 0.7% and the stripped file grew 5,632 bytes despite smaller optimized IR. In the LLVM executable the constant int8 caller now returns 12 immediately and the int64 caller returns its argument. Both previously set up stack storage. The uint32 caller still calls a checked conversion helper. The constant selection, read and branch microbenchmarks ran slower in LLVM even though the corresponding short instruction sequences matched. These measurements do not establish a cause.

Visibility matters. With shared bodies hidden, the nine callers retain nine shared calls, up from four. The int64 workload rose from 2.848 to 6.798 ns in C++ and from 2.629 to 7.222 ns in LLVM. The shared call count excludes specialized and runtime calls. Each table workload includes creation and cleanup, so the numbers cannot isolate probing cost.

On the existing composition fixture total wall changed from 334.146 to 341.335 ms in C++ and from 231.869 to 228.838 ms in LLVM. Stripped sizes stayed at 638,736 and 644,720 bytes respectively. Pair selection stayed at 1.752 and 1.971 ns. String output changed from 98.235 to 98.226 ns and 98.663 to 98.627 ns.

## Change inventory

Counts compare working files with `e2d066fff` using line sequences per file. Each replacement pairs the shorter side as changed and counts excess lines as added or removed. New files are included. Generated test applications are excluded.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 522 | 216 | 81 |
| Tests and benchmark harness | 1,290 | 58 | 1 |
| Planning and evidence | 262 | 1 | 0 |

All 48 compiler and test files in the change matched the SHA-256 checksums of the dev002 test copy. The two-hour working interval includes remote builds, test campaigns and benchmark runs. No observable API retry or unexplained interval over four minutes was identified. The measurements above come from commands and benchmark logs.

## Reproduction

Run from the root on dev002 with a fresh disposable directory below the user's home. Set `REFERENCE` to an absolute path for a clean snapshot of `e2d066fff` with the same generated runtime modules. Generated applications, logs and build products stay outside Git.

```bash
mkdir -p "$HOME/tmp"
out=$(mktemp -d "$HOME/tmp/goal11.XXXXXXXX")
export TMPDIR="$out" ASAN_OPTIONS=alloc_dealloc_mismatch=0
cmake --preset default -DSCPP_ENABLE_JSON=ON -DSCPP_ENABLE_PROCESS=ON -DSCPP_ENABLE_FILESYSTEM=ON
cmake --build --preset default -j24
src=compiler/tests/compiler_capabilities/unified_composition
for policy in shared visible inline; do
    SCPP_GENERIC_VISIBILITY="$policy" bash "$src/run.sh" "$out/$policy"
done
for route in unified 0; do
    for grid in values integers predicates optional; do
        options=()
        if [[ $grid != values ]]; then options+=("--$grid"); fi
        SCPP_SHARED_GENERICS="$route" bash "$src/scale.sh" "$out/$grid-$route" "${options[@]}"
    done
done
for suite in $(php "$src/matrix.php" --list); do
    php "$src/matrix.php" "$out/before-$suite" "$REFERENCE/compiler" '/.*/' "--$suite"
    SCPP_SHARED_GENERICS=0 php "$src/matrix.php" "$out/control-$suite" compiler '/.*/' "--$suite"
    SCPP_SHARED_GENERICS=0 bash "$src/native.sh" "$out/control-$suite" || echo "Review $suite"
done
for fixture in methods composition; do
    for round in 1 2 3; do
        python3 compiler/tests/compiler_capabilities/unified_generics/measure.py "$out/bench-$fixture-$round" "$REFERENCE" "--$fixture"
    done
done
```

The full suite used separate clean default configurations for both revisions with `cmake --preset default`, `cmake --build --preset default -j24` and `ctest --preset default -j24`. The focused module configuration above is for the independent matrices.
