# Goal 10 — Generic composition

Doc Status: planning

Reference revision `debc12911` on `codex/unified-generics`. The [declaration contract](../../type_use_modifiers.md#authored-generic-free-functions) permits one or two parameters on a free function or data struct. A method can add one independent parameter to its receiver. No source permission, public ABI or type constraint changed.

## 1. Independent expectations

[Cases](../../../compiler/tests/compiler_capabilities/unified_composition/cases.php) supply source, expected values, effects or diagnostic fragments independently of compiler registries. The matrix separates source validity from the expected route through the compiler. It prepares each program independently, lowers and emits both targets, then generates joined programs outside Git for native execution. Repeated and distinct substitutions, argument order, two branches, loops, managed locals, reference reads, replacement, reordered forwarding, projection, checked failure and exception cleanup are exercised. Integer covers five compound operations at seven widths. HashKey covers lookup and insertion with integer and string keys, including an embedded zero.

## 2. Baseline and final counts

| Independent cases | Goal 9 | Goal 10 |
|---|---:|---:|
| Shared for all probed operations | 176 | 215 |
| Specialized | 57 | 18 |
| Expected semantic diagnostic | 7 | 7 |
| Outside declaration arity | 132 | 132 |
| Total | 372 | 372 |

The 233 accepted cases include 35 three-type methods on a two-parameter receiver. Of those, 17 share and 18 specialize. Direct declarations with three type parameters stop at the parser in 129 function cases and three struct cases. Their bodies are unverified proposals. The seven semantic negatives check insufficient evidence, independent parameter identities and invalid arithmetic or equality. The counts measure individual applications. They do not measure unique function bodies.

## 3. Compiler changes

Ordinary statement preparation now records the providers needed by each whole-value local and assignment, including through branches and loops with fixed bool or integer arguments. Independent binders use physical Element providers. Composed container shapes retain their storage providers. The two-type count fixture has two Element descriptors over two existing copy providers, up from just the two copy providers. Its algorithm count stays at two.

Each argument selects its own managed member. Only the result provider sets the reload representation. Replacement uses the destination binder. The integer parameter snapshot is limited to the calculation binder. Plain record places already have declarations, so only managed lifetimes begin lexically. An explicit output survives staged arguments. The ordinary temporary used when no output is supplied now preserves the result representation.

```php
if ($layout->managed_value) $this->function->instructions[] = new lowered_record_begin($slot);
$result = $this->function->place($signature->result_slot);
```

The first visibility trial left nine shared calls in the timed callers. The existing bounded visibility selection now also requests inlining for small whole-value bodies without composed shapes. A direct replacement from a name needs no additional snapshot. The existing chain, cost, frame and recursion limits remain. No body recognition or specialized source implementation was added.

## 4. Permanent checks

Use a fresh disposable directory under the build user's home on dev002. Configure the root default preset with JSON, process and filesystem modules enabled for the focused tests. Reuse its built archives. The benchmark reference needs matching generated modules and an unmodified Goal 9 compiler.

```bash
src=compiler/tests/compiler_capabilities/unified_composition
out=$(mktemp -d "$HOME/tmp/composition.XXXXXXXX")
export TMPDIR="$out" ASAN_OPTIONS=alloc_dealloc_mismatch=0
php "$src/matrix.php" "$out/matrix" compiler --verify
bash "$src/native.sh" "$out/matrix"
for backend in cpp llvm; do
    for policy in shared visible inline; do
        php "$src/edits.php" "$out/$backend-$policy" "$backend" "$policy"
    done
done
python3 compiler/tests/compiler_capabilities/unified_generics/measure.py "$out/bench" "$REFERENCE" --composition
```

All 28 groups passed on both targets with ASan and UBSan enabled in the Clang build. LLVM IR received address instrumentation. UBSan covers Clang-compiled sources. The existing libc++ allocation mismatch workaround was active. Leak detection remained enabled. The overflow group requires exit 1, the unchanged input 127 from finally and the exact `integer_cast_out_of_range` diagnostic. The other groups require clean exit and empty output. Incremental and fresh outputs agreed through eight steps per backend and visibility policy, including failure without publication, recovery, body edits, removal, restoration and no-op replay.

On Goal 9 the C++ copy, replacement and choice groups each failed to build because a plain record temporary was declared twice. All 28 LLVM groups built and passed. Existing focused generic, collection, record and callback tests also ran during consolidation. The clean default preset suite on dev002 passed 957 of 982 on both revisions with the same 25 failing names under `ctest --preset default -j24`. The local mechanical style comparison against a clean Goal 9 compiler archive produced the same 413 findings after normalizing paths and line numbers.

## 5. Measurements and remaining gaps

[Full medians](goal10_composition.csv) use Clang 18.1.3, libc++, C++23, -O2 -g0, no LTO, one job, single-threaded LLD, prebuilt driver and reused runtime archives without PCH or compilation cache. Three interleaved builds and eleven executions per configuration on dev002. Each workload checks 250,000 calls on CPU 6. The default visible split-build results follow. Optimizer time is nested within the backend trace. Medians do not add directly.

| Metric | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| PHP wall ms | 116.66 | 114.95 | 121.61 | 121.63 |
| Lower and emit ms | 2.38 | 1.74 | 2.26 | 1.73 |
| Clang frontend ms | 96.34 | 98.02 | 0 | 0 |
| Backend ms | 18.95 | 25.51 | 18.66 | 23.41 |
| Optimizer ms | 8.79 | 14.74 | 7.87 | 13.36 |
| Link ms | 47.48 | 44.26 | 39.26 | 45.88 |
| Native wall ms | 212.58 | 217.30 | 103.84 | 108.98 |
| Total wall ms | 329.24 | 332.21 | 215.76 | 231.50 |
| Optimized IR bytes | 26,416 | 24,617 | 12,933 | 20,068 |
| Stripped bytes | 638,648 | 638,736 | 644,320 | 644,720 |
| Pair ns | 5.710 | 1.764 | 5.925 | 1.972 |
| Replace ns | 1.971 | 1.752 | 1.971 | 1.972 |
| True arm ns | 1.320 | 1.095 | 1.314 | 1.552 |
| String input ns | 12.964 | 11.874 | 13.636 | 13.191 |
| String output ns | 79.171 | 98.338 | 99.613 | 98.663 |

The split benchmark went from one shared and seven specialized definitions to three shared and zero specialized definitions. The specialization control has eight. Visible builds reduced calls to shared algorithms in the nine optimized callers from one to zero. Opaque builds still have nine. C++ string output, LLVM branch cost, optimization time and LLVM IR size need investigation. The experiment measures one fixture, and does not establish a general speedup.

The record projection convention still excludes seven method substitutions involving nullable, inline and container results. It also lacks shared integer calculation and table access for the additional method binder, affecting seven Integer and four HashKey cases. They run through ordinary specialization. Revisit provider forwarding through projected methods separately. Direct three-parameter declarations need a language decision first.
