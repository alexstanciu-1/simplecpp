# G2 ordinary collection operations

Doc Status: planning

Baseline `460ae0434`. Contracts first in `53de7615d`. [Audit](collections_g2_audit.md) · [Binding contract](../../authored_libraries.md#standard-collection-operations) · [Grouped tests](../../../compiler/tests/compiler_capabilities/standard_collections/run.py).

## Local checkpoint

The distribution default is unchanged. The collections SDK resolves contextual literals, field defaults, fill and compaction through the applied record. It publishes additional internal operations, while standard method visibility follows the profile. Explicitly importing the provider exposes its methods in that compilation because both names have the same canonical identity. Copied lookup still queries the generated publication for permission. Storage and execution use the applied provider. Keep this dependency visible until the publication migration.

The integer append algorithm lives in [a private Simple C++ unit](../../../runtime_next/src/ordinal/next.phs). The compiler evaluates the value, projects the selected key buffer, then calls the algorithm and the existing put method. The method inspects only live keys, with no overflow or insertion on failure. The validated SDK metadata names key and value fields. PHP isset observes a present slot before any intervening source operation. Owned lookup calls value_at on the hit edge. The key expression may release the containing object. Both lookup and ordinary calls now retain that owner through argument evaluation.

[Receiver selection](../../../compiler/05_backend/lowering/methods.php) uses the ordinary retained field projection.

```php
if ($receiver instanceof ast_field_expression) return $this->record_field_place($receiver, retain_shared: true);
```

[Presence](../../../compiler/05_backend/lowering/hashes.php) uses the existing slot selection and carrier representation.

```php
$this->sequence_op(sequence_action::select, $type, $values, $slot, $index);
```

| Evidence | Local result |
|---|---|
| 35 original PHS preparation comparisons | 26 accepted by both, eight rejected by both, one SDK-only acceptance for vector of byte. All nine previous omissions now prepare. |
| Index and conversion parity | All 12 additional preparation comparisons agree after restoring exact keys for index syntax. Both cross-backend pairings printed 5810 for explicit and present nullable indices. Absent nullable indices now exit 1 with carrier_no_value instead of aborting at the SDK boundary. Both cross-backend failures also passed sanitizer checks after republishing. The generator accepts the existing boot failure function for SDK carriers. Ordinary generation retains its existing exception. |
| Provider census and both archives | 21 record methods plus three shared helpers. Zero concrete implementations in the provider census. One additional private integer scan outside the generic archive. |
| Grouped surface on C++ and LLVM clients with each SDK | Four matching outputs. ASan with leak detection disabled, UBSan for compiled C++ and address instrumentation of LLVM units. Repeated no-op builds settled without rebuilding or linking. |
| Static calls for the grouped source | Both emitters produced 18 position calls, ten value_at calls, four has calls and two compact calls. Eight presence-only checks needed no owned copy. |
| Other source flavors | C++ and JS syntax with populated literals, compact and integer append passed on both emitters against the LLVM SDK. |
| Failures | Missing key, bounds and integer append overflow produced the expected stderr and status in both cross-backend directions. Both SDKs passed nine re-pinned package rejection checks. |

The initial terminal catch reproduced a local libc++ allocation mismatch in ASan when releasing the exception message. A standalone throw and catch of std::runtime_error reproduced it without compiler or SDK code. The revised SDK uses the static boot failure message and keeps allocation mismatch detection enabled. The permanent runner also instruments the absent index failure. The four grouped sanitizer pairings passed again with the republished archives.

The focused builds used disposable copies with regenerated publication, Clang, libc++ and C++23. No speed comparison. The compiler style check matched all 427 baseline findings after removing line numbers. Pairing lines within zero-context hunks against the baseline, excluding this note and unrelated local work, gives added / changed / removed totals of 421 / 33 / 19 compiler, 101 / 2 / 0 runtime library, 20 / 1 / 2 regenerated string include, 2 / 3 / 0 generator, 185 / 24 / 0 tests and 90 / 0 / 0 contracts and audit.

## Integrated verification on dev002

Run the [G1 verification commands](collections_g1_results.md) with a fresh client tree and fresh package rejection directories. Repeat standard_collections/run.py with --reuse --sanitize against the same published archives. For explicit E/F controls use SANITIZE=1 bash compiler/tests/compiler_capabilities/runtime_collections/run.sh. The host needed its user-local Clang 18 libc++ headers and libraries. Shorten TMPDIR under the user's home to stay within the Unix socket path limit.

- Both source-free SDKs passed both client backends. Twelve sanitizer executions cover ordinary names, the grouped surface and the absent nullable index, with ASan leak detection enabled and UBSan on compiled C++. The normal builds check the C++ and JS syntax fixtures as well as PHS. No-op object stamps, clean versus incremental layout edits, restoration, alias removal and recovery passed.
- Both SDKs rejected nine re-pinned invalid packages each. The repeat required fresh scratch paths because the check deliberately rejects a pre-existing directory. Native collection I/O passed in both directions. The helper library passed all four pairs, rejected an incompatible transitive generation and recovered.
- The default profile lacks copied hash_find for a vector of strings. It rejected that call and supported ordinary coalescing for the same payload. With numeric, JSON and regex publication enabled, all four pairs returned an independent copied vector after the map was cleared.
- The explicit application reached all 21 methods in 187 calls. There were three extra shared helpers, zero concrete provider algorithms and zero typed lifetime hooks for one, four and eight records. Descriptor layouts grew 1, 4, 8 and client call sites grew 4, 16, 32. The separate forwarding example still contains four concrete application functions. Provider source edits, invalid declarations, restoration and narrow keys passed. Compatibility uint64 remains physically unavailable.
- The initial default run exposed an SDK-only class dependency in ordinary library emission, stale string support generated from the buffer headers, and overly broad diagnostic naming for ordinary records. Repaired these before the final replay. The first explicit method census expected 19 methods. Extended it and its independent trace to verify compact and position.

- The default suite at 24 jobs passed 979/986 in 99.88 seconds. Both initialization ownership tests and native qualification cache passed in isolation after removing CPLUS_INCLUDE_PATH. The other four failures (compiler_style, generator_parity, runtime_family_contract and scalar_contract) reproduced in a separate build of 460ae0434. The baseline selection ran 55 tests. No new failing test remains in this suite.
- The independent vector and hash suites passed. Buffer and compact checks passed 32 executions each across O0, O2, O3, Os and four sharing policies, including the native lifetime checks. The extra inline sweep encountered the libc++abi allocator mismatch on its unrelated narrow cast failure. A standalone C++ exception reproduced it on dev002. Without that case the inline, lifetime and two descriptor permutation groups passed all 32 executions under sanitizers. The narrow case passed without instrumentation on both backends at O0 with stdout 77, stderr integer_cast_out_of_range and status 1. The sanitizer limitation remains open. No sanitizer mismatch suppression was used.

## Isolated application comparison

[Measurement script](../../../compiler/tests/compiler_capabilities/runtime_collections/coordinator/measure.py), Clang 18.1.3, libc++, C++23, O2, no debug symbols or PCH, GNU ld 2.42, two jobs, reused C++ SDK archives and shared qualification cache. The application writes and reads 100,000 integers per collection and checks output 9999900000. Milliseconds below. Fresh application medians use three builds. Frontend and code generation are cumulative Clang trace times from separate replays, with zero C++ frontend time reported for the LLVM replay. Link time is a separate wall clock measurement. These cannot be summed into parallel wall time. No-op and peak executable RSS are single observations. Runs use nine alternating samples after the other test jobs completed.

| Client | Overall | Native | No-op | Frontend | Code generation | Link | Run median (range) | Bytes | RSS KiB |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ standard | 1071 | 933 | 99 | 293 | 17.5 | 38.2 | 19.27 (17.69–22.44) | 61616 | 8084 |
| C++ explicit | 1063 | 927 | 93 | 292 | 15.3 | 37.8 | 21.78 (18.03–27.73) | 61616 | 8080 |
| LLVM standard | 805 | 673 | 126 | 0 | 10.9 | 41.9 | 18.23 (17.76–22.25) | 86824 | 8088 |
| LLVM explicit | 863 | 719 | 135 | 0 | 11.5 | 38.8 | 21.91 (17.93–22.31) | 86824 | 8076 |

Standard and explicitly imported names produced equal executable sizes within each backend. The runtime ranges overlap. The G1 LLVM standard binary was 72968 bytes and the C++ standard binary was 57112 bytes. Track archive and link size separately from specialization counts.

## Coordination and remaining scope

The compact agent supplied a patch reviewed and applied locally after sibling worktree permissions timed out. The coordinator implemented lookup and the permanent grouped tests in the integration checkout. No serial control establishes a parallel speedup. Remote approval timeouts interrupted verification until explicit approval and a successful SCP transfer. The 35 preparation probes sample the domain and leave broader eligibility to G2E.

G2E remains ahead of G3. Separate semantic Element permission from physical support for a buffer layout. A future wider capability mask can cache settled semantic properties. Derive the bits from the existing implication and adoption contracts, invalidating on rebinding or layout changes. Keep key and element types, mutation permissions, method bindings and physical evidence available separately. No new runtime flags in G2.
