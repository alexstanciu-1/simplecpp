# R2-8 · Standard vector integration

Doc Status: planning

[Audit](runtime_2_r28_audit.md) · [R2-7 baseline](runtime_2_r27_results.md) · [Grouped tests](../../../runtime_2/vector_checks.py) · [Measurements](../../../runtime_2/measure_vector.py)

## Implementation and checkpoints

1. The opt-in source package uses the same standard collection selection, symbol watches and applied record identity as compiled declarations. A trusted unit must satisfy the Element binder, private buffer projection, adoptions and method signatures. It receives no installed implementation plans. The authored vector body is unchanged.
2. Typed literals, indexing, presence and mutation use the existing collection calls. The provider publishes has for present-only elements. LLVM 2 emits canonical boolean output and preserves the checked list diagnostic. Checkpoint 1 passed locally. A mixed-spelling const parameter and explicit and bracket calls produced 474truefalse9 with four shared methods and no native collection imports.
3. Preparation checks declared observation permissions against prepared effects, including propagated mutations. LLVM 2 transports already acquired snapshots by address. Existing lowering owns acquisition, delivery and release. Checkpoint 2 passed locally. Growth on the RHS preserved the original operand. Removal on the RHS failed at checked write-back. Failing the snapshot allocation or either managed copy skipped the callee and preserved the two caller elements. Traversal covered growth, shrink, temporaries, writable references, break and continue.
4. The isolated dev002 suite ran without the reference renderer or legacy runtime. As in R2-7 the staging copy excluded unrelated working tree changes. It reported 197 build attempts, 162 executions, 31 expected rejections, 106 distinct sanitizer fixture executables and 241 inspected object/archive paths. ASan with leak checks and UBSan linkage passed. The fixtures checked warm reuse, edited methods, broken layout, signature and effect contracts, recovery, clean IR equality and last-use removal. Regular applications required only libc. No C++ units or native collection helpers were linked.

## Physical coverage

| Fixture | Owned shared methods | Visible copies | Descriptor constants | Concrete method fallbacks |
|---|---:|---:|---:|---:|
| All eleven operations across five families | 11 | 8 | 3 | 0 |
| Standard typed literals, updates and traversal | 4 | 4 | 3 | 0 |
| Mixed spellings, const and writable parameters | 6 | 6 | 1 | 0 |

The last fixture also defines two ordinary application functions. Counts are per fixture. Int and float share eight-byte trivial storage, byte and bool share one-byte trivial storage, and string uses managed storage. The grouped tests exercise representative operations per family. Nested vectors and records containing strings still fail physical qualification. An unqualified int32 also requires runtime-numeric. Uncontextualized list inference, hash publication, general installed library signatures and recursive storage remain outside this goal.

## Performance

Dev002 CPU 11, Clang -O1, no LTO. Same workload as R2-7 using vector<T> and direct reserve, append and at calls. One warm-up, eleven alternating timed samples including startup. One million integers or 150,000 strings. Allocation counts came from separate relinks. Build times and RSS are single observations.

| Workload | Median ns/element | malloc calls | Cold / warm ms | Cold KiB | IR bytes | Binary bytes |
|---|---:|---:|---:|---:|---:|---:|
| Integer buffer | 4.00 | 1 | 363 / 242 | 86784 | 14414 | 16264 |
| Integer vector | 4.44 | 1 | 419 / 248 | 87040 | 38360 | 16848 |
| 22-byte buffer | 26.02 | 1 | 470 / 246 | 88320 | 69961 | 22448 |
| 22-byte vector | 36.42 | 1 | 503 / 246 | 88320 | 93724 | 27152 |
| 23-byte buffer | 53.95 | 300002 | 459 / 243 | 88320 | 69964 | 22448 |
| 23-byte vector | 82.55 | 450002 | 495 / 242 | 88320 | 93727 | 27152 |

R2-7 vector medians were 4.43, 36.05 and 82.02 ns/element. Binary sizes and allocation counts were unchanged. The measured function retained reserve outside the loop and no indirect calls. Keep the extra heap-string acquisition as optimization debt. The existing style checker reports 18 findings. PHP syntax and whitespace checks passed.

Recommend R2-9 for recursive physical descriptors before expanding provider selection. Keep the production default unchanged.
