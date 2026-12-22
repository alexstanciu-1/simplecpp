# G2E — Element eligibility and capability flags

Doc Status: planning

Baseline 5564fceb6. Contracts d7a389e95. Integrated code 7b5f269e4.
The user-facing constraint vocabulary, shared ABI and production policy are unchanged.

## Checkpoint and implementation

1. Metadata defines seven source constraints and ten internal observations. The generator validates the graph and computes transitive implications in a logical 32-bit mask. An omitted constraint has a separate declaration sentinel. Records publish copy and element evidence with layout completion, invalidate both on rebinding and retain collection adoption bits on the family. Other facts are queried on demand. A PHP integer is still a PHP integer.
2. [Element_Provider](../../../compiler/04_analyze/prepare/element_provider.php) separates fixed scratch, addressable values, record projection and range operations. Type resolution preserves explicit inline class arguments. At the checkpoint 233 capability checks and 16 storage checks passed. Four provider/client pairs passed the inline versus shared identity test, sanitizer runs, reordered layouts, invalidation, recovery and semantic denials.
3. Nested storage retains its policy through stride and result projections. LLVM reuses record range operations for nested owners. Nullable records use their existing presence word and inert member storage. The SDK and ordinary runtime now share the string reset definition. Native slots use generated storage facts, existing lifetime operations and the provider's element layout. Retained buffers keep their original sequence representation. A retained-buffer sanitizer failure during development caught a compact layout escaping its mode. The full retained sweep passed after correction.
4. [Permanent probes](../../../compiler/tests/compiler_capabilities/element_eligibility/) cover native execution, SDK emission and unchanged semantic restrictions. Generated clients and publications remain disposable.

The same descriptor selection reaches projected methods and free calls. For example, the physical method signature now carries the caller's buffer facts via `buffers: $this->buffers`. Empty nested buffers also register their child header dependencies before C++ emission.

## Eligibility

With numeric and JSON publication the semantic matrix is unchanged at 36/43 Element, 7/43 Integer and 11/43 HashKey. Seven Element denials cover unique, authored destruction, transitive and nullable authored destruction, mixed, dynamic and nullable integer enum. The last is a conservative evidence gap.

The separate SDK probe uses those 43 spellings plus seven managed or nested cases. Each operation has its own source. A pass means preparation, lowering and both emitters completed. Native linking is measured separately. Baseline replay used the old compiler sources with the regenerated registry and baseline SDK. Both new SDK publications gave identical stage outcomes.

| Operation | Baseline / 50 | G2E / 50 |
|---|---:|---:|
| Generic copy | 30 | 32 |
| Buffer construction and read | 19 | 29 |
| List append and read | 20 | 29 |
| Map insertion and read | 20 | 29 |
| Total | 89 | 119 |

Thirty gains, no losses. The remaining 81 stop in preparation. Eleven module-dependent spellings account for 44 cases, seven semantic denials for 28, and Exception, nullable Exception and callback ranges for nine. Direct callback buffer spelling encounters a type argument diagnostic. Single-value copy succeeds for all three. Compatibility uint64 also lacks a range in the numeric runtime test. No source permission was widened to hide these gaps.

Six gains involve the two builders in buffer, List and Map positions. The minimal SDK lacks their native headers. Full runtime builder buffers and the installed RuntimeVector and RuntimeHash text builder client passed. Packaging is still required for standalone use. Guarded native members inside arbitrary composed records and unrestricted generic forwarding are separate work.

## dev002 verification

- Five SDK groups times four C++/LLVM pairs passed regular and instrumented execution, including the final empty nested owner check. Sanitizers cover C++ address and undefined behavior and LLVM address instrumentation. The ordinary surface, failure, no-op, scaling and explicit collection suites passed. The two incremental capability and storage scripts passed.
- Both archives retain 21 exported methods plus three shared helpers. The explicit client census found zero concrete collection bodies at 187 sites. The eight-shape test used eight layouts, 32 sites and zero typed hooks. The separate forwarding probe still has four concrete user generic bodies per pairing.
- Compact and retained buffers each passed 32 native executions across four optimizer levels, four visibility policies and both backends. Edits passed 76 and 32 per backend respectively. Native tests cover independent builders, shared JSON parser state and lifetime after release. Sixteen available profiles passed on both backends including JSON, regex, filesystem and process. All 19 local profiles qualify. Three FastCGI profiles lack dev002 execution because fcgiapp.h was unavailable.
- The default preset initially passed 979/986 in 99.98 s at 24 jobs. Both initialization ownership tests and native qualification cache passed with CPLUS_INCLUDE_PATH unset. The four outstanding tests match [G2](collections_g2_results.md) — compiler_style, generator_parity, runtime_family_contract and scalar_contract. Normalized local style output has no added findings. The last isolated empty-owner dependency correction was verified with the four SDK pairings after the default run.

## Isolated performance

Existing coordinator benchmark, C++ SDK, 100,000 appends and inserts followed by indexed reads. Median of three fresh builds and nine executions. The benchmark preceded the final empty-owner header discovery correction. Times are milliseconds. Small variations overlap substantially.

| Standard client | Fresh build | No-op | Execution | Peak program KiB | Binary bytes |
|---|---:|---:|---:|---:|---:|
| C++ | 1089.64 → 1076.70 | 106.59 → 116.57 | 21.63 → 21.71 | 8084 → 8088 | 61616 unchanged |
| LLVM | 847.68 → 814.40 | 129.43 → 134.67 | 21.75 → 19.79 | 8340 → 8336 | 86824 unchanged |

Explicit client execution went from 21.03 to 22.17 ms and 21.60 to 22.37 ms. No consistent speedup is established. The 200-case compiler process using the same baseline SDK took a median 0.78 → 0.82 s and 74684 → 74940 KiB peak RSS over three runs. G2E completes 30 more cases.

## Integration

The flags and grouped test worktrees started at the contracts commit. The coordinator reviewed both branches, integrated the changes, implemented provider qualification and backend work and ran final verification. Parallel fixtures caught missing forwarding and lifetime coverage early. No serial control quantifies speedup. About 24 minutes elapsed including verification.

Counts through 7b5f269e4 use zero-context diff hunks pairing deleted and inserted lines as changes. Added / changed / removed are 274 / 56 / 91 in handwritten compiler code, 14 / 11 / 0 in generator code and templates, 13 / 0 / 0 in metadata, 544 / 5 / 0 in tests and 29 / 0 / 0 in contracts. Generated registry outputs are build artifacts.
