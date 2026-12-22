# String after C8D — copy, visibility and production readiness

Doc Status: planning

Reference 0da2bb112 against d2db9ae5f. [C8D measurements](string_c8d_results.md) · [Earlier readiness audit](string_goal_c_readiness.md) · [SDK contract](../../authored_libraries.md#installed-canonical-string-qualification)

## Findings

Focused local Clang 18.1.3, O2, libc++ builds of both provider modes at both revisions. Used the same C8D inline_bench.cpp client with matching headers and archives, GNU size, nm and objdump. Timing evidence comes from the earlier dev002 run. Local object sizes are diagnostic, not estimates of runtime savings.

### Fresh copy

Both providers use [sdk_text_copy](../../../runtime_next/string/bridge.inc) and the same C++ owner copy constructor. The previous heap-only owner called buffer_copy. Now both optimized bridges build an access object on the stack and call [inline_access::copy](../../../compiler/05_backend/native/inline_buffer.hpp#L80). It initializes an empty destination, reads the source and passes it to transfer, which decodes both headers again. The local LLVM provider's native copy helper is 853 bytes and still contains references to buffer_grow_range, buffer_stage_range and an indirect call. These are possible paths in the object, not proof they all execute for bytes. Allocation count is unchanged for long copies. The C8D benchmark includes size observation and destruction. The exact contribution of each step is unmeasured.

Proposed change in common buffer code only. Decode the source once. If live count fits, copy-construct the live prefix in fresh embedded storage and publish only on success. A short heap-backed source also qualifies. Otherwise use [buffer_copy](../../../compiler/05_backend/native/compact_buffer.hpp#L137), which acquires exactly the live extent and handles rollback. Preserve layout-specific managed copy and partial construction cleanup. Reuse the fresh-prefix operation in assignment only when the destination really is empty and its capacity policy agrees. Retain the existing overlap and staged replacement machinery for mutation. Copy does not inherit spare capacity. Move still must.

### Code size and visibility

Local GNU size text bytes include read-only and unwind sections. Archive members may share weak definitions at link time.

| Member | C8F | C8D | Change |
|---|---:|---:|---:|
| C++ provider.o including authored methods | 7366 | 12575 | +5209 |
| LLVM provider.o, native bridges | 2603 | 8056 | +5453 |
| LLVM boot.o | 7067 | 13930 | +6863 |
| LLVM storage.o, authored methods | 2203 | 3577 | +1374 |
| LLVM linked benchmark text | 17457 | 26089 | +8632 |

[boot.cpp](../../../runtime_next/string/boot.cpp) includes two compact widths and one inline policy. All 32 strong support entries survive the ordinary LLVM benchmark link. The combined other provider members reference seven directly, namely buffer bytes, buffer failure, cleanup throw and inline64 grow, range, replace and drop. The other 25 are candidates for selective packaging. Verify all permitted consumer roots, transitive calls and both success and failure paths before excluding any. Do not remove consumer buffer support on evidence from the provider alone. Prefer grouping existing definitions into independently extractable objects or emitting a checked dependency subset. Measure linked and archive size independently.

The caller, native bridge and emitted LLVM body have separate optimization boundaries. Start within the common copy operation. Preserve the existing direct join and append paths. Inspect optimized objects again before considering visibility changes. Keep ordinary Clang as reference, no required LTO, global forced inlining or per-string compiler path.

### Production gates

- The ten authored roles, ten bridges, 24/8 reservation, wide length checks, clear, move and bootstrap tests are reusable. Matching dimensions do not give binary compatibility. Production reads a leading short tag or a pointer to std::string storage. The new owner tags the last byte. The [generator validator](../../../tools/api_generator/php/submodules.php#L105) still binds the production profile. Require a new provider fingerprint and coordinated rebuild of all by-value and inline consumers.
- The previous seven missing LLVM names are down to three of 22. Compiling [cleanup.cpp](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp) with candidate headers first fails on repeat, format_uint8 and format_bool. The [production fixture](../../../runtime_next/string/tests/literals/production/use.phs) emitted as C++ fails at nullable payload equality. Both syntax checks pass with production headers. No mixed-provider executable was linked.
- All 32 bootstrap names also have production definitions. Freshly compiled compact_buffer.cpp, inline_buffer.cpp and cleanup.cpp account for 31, with scpp_buffer_failure in packs.cpp. Archive selection cannot establish correct failure semantics. Select one definition per symbol and keep static bootstrap diagnostics independent from production exceptions. Check null pointer rejection even at zero count, checked index exceptions, catchability, diagnostic allocation failure and unwind cleanup. The candidate currently accepts null plus zero and sends authored index errors to static failure handling.
- Preserve the generated public surface and [string_access](../../../tools/api_generator/templates/strings/string_storage.cpp.tpl) boundary. The local generated source has 117 read, 26 own, six init, four ascii_case and one append references. Rebind those operations centrally, including checked views, byte mutation, noexcept clear, empty, actual inline state, constructors, comparison and formatting. Account for extra copies when importing std::string results. Do not adopt a foreign allocation without a compatible release contract.
- Verify callback snapshots, pinned and borrowed views across mutation, fields, nullable and result carriers, descriptors, vector/hash keys and values, builders, exceptions, output and native modules. Include JSON and filesystem clients, feature subsets, SDK relocation, clean versus incremental builds and stale package rejection. Existing isolated tests do not establish this coverage.

## Proposed order

1. Measure fresh copy separately from assignment, destruction and views. Include empty, 21–24 bytes, truncated heap sources, large and managed values, throwing copies and self-assignment. Implement the common fresh-copy simplification and compare with C8D.
2. Establish support dependencies for provider and consumers. Reduce unused linked support, inspect optimized calls and measure rebuild cost. Verify all four backend pairings, allocation counts and sanitizers on dev002.
3. Qualify the generated production surface against the candidate in an isolated complete build. Settle failure translation and any externally observable contract changes before switching. Keep one production provider and rebuild all dependents together. Schedule final std::string comparisons separately.
