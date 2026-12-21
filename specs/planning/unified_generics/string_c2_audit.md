# C2 — Authored string storage and bootstrap

Doc Status: planning

Baseline `a0f4b2556`. Discussion only. The [C1 binding](string_provider_results.md) selects the existing SDK implementation. The [library audit](string_library_audit.md), [provider probes](string_provider_audit.md) and [boot audit](boot_runtime_audit.md) are inputs. No production switch, public second string, new intrinsic or changed error policy is approved by this note.

## Evidence after C1

Two disposable local PHS entries used numeric dependencies, general_api, SCPP_COMPACT_BUFFER=1, ordinary compiler/tools/lowered_ir.php cpp and llvm emission, Clang -O2 and nm -Cu. C++ used C++23 and libc++. This is object inspection, not a standalone runtime execution or a benchmark.

1. Grow a byte buffer to eight slots, construct 41 and zero, grow_and_copy_from(16,1,self,0,2), read index 1. No explicit string or throw.
2. Copy the [B5 record](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/byte_text/ops.phs) up to from_text. Push 41, append self range (0,1), read index 1. This includes explicit range exceptions.

| Object | Relevant undefined symbols |
|---|---|
| Minimal C++ | operator new/delete, string(char const*), string destructor, make_exception, throw_exception, exception destructor and entry support |
| Full C++ | Also the length-aware string constructor |
| Minimal LLVM | scpp_buffer_grow, scpp_buffer_grow_and_copy_from, scpp_buffer_failure, scpp_buffer_drop and scpp_scalar_exit |
| Full LLVM | Also scpp_buffer_bytes and scpp_cleanup_throw |

Compiled [compact_buffer.cpp](../../../compiler/05_backend/emit_llvm/native/compact_buffer.cpp), [packs.cpp](../../../compiler/05_backend/emit_llvm/native/packs.cpp) and [cleanup.cpp](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp) separately with the same C++ flags. All three reference native string constructors and language exception creation. The first two also reference nullable string operations. The compact unit defines managed descriptor globals alongside the byte operations. Separating error reporting alone leaves these dependencies. Object references are evidence of coupling, not proof every symbol survives linker dead stripping.

## Reuse and gaps

| Concern | Reuse | Gap or decision |
|---|---|---|
| Identity and publication | Keep canonical string, C1 fingerprint and the R2/R3 library build, generation and dependency checks. | The provider needs private operations on a private record. The public export checker and reader do not express this interface. Bind SDK-only roles to ordinary prepared functions with checked signatures. Generate internal entry points from actual declarations, no application import of the record. |
| Storage | [Compact header](../../../compiler/05_backend/native/compact_buffer.hpp) already owns pointer, live count and capacity, with copy, no-throw relocation, staged assignment and drop. | Freeze compact mode for the isolated provider and record its layout. Verify the complete authored record including any compiler-added state. Never cast the published 24-byte object to a 16-byte header. |
| Algorithms | B5 supports growth, append of ranges including self, byte read and write, truncation and clear. [Range transfer](../../../compiler/05_backend/native/buffer_range.hpp) already checks live ranges. | Exclude from_text as a bootstrap constructor. Use a bounded byte input for literals and native data. Preserve embedded zeros and a trailing zero. Empty can have zero live slots with a static zero for synchronous C access. Maximum candidate length is 4,294,967,294. B5 clear retains capacity, current native clear releases it. Qualify release/reset separately. |
| Operations | [Prepared text lowering](../../../compiler/05_backend/lowering/strings.php) already chooses borrow, materialization, transfer and final store. | Verify empty, fresh copy/move, live replacement, self-assignment, drop, length, checked access, append and comparison. Start with private static observers using explicit const references. Existing method receiver rules reject ordinary calls through const references. Keep formatting, parsing and higher algorithms above this boundary. |
| Interop | [R1](../../../runtime_next/metadata/core.json) handles existing strings as data plus length. Literal emission already has bytes and length. | R1 assumes an existing string. For the reverse direction qualify an SDK-only bounded copy from trusted input and a synchronous borrowed span out. Use an existing native adapter when possible. Discuss new intrinsic needs first. No exposed raw pointers. |
| Lifetime | Existing [view checks](../../../compiler/04_analyze/prepare/byte_view.php) and carrier pins remain applicable. | A pin retains the owner, not a relocated data pointer. Probe mutation through aliases during [callback scans](../../../tools/api_generator/templates/strings/string_byte_find_if.cpp.tpl). Prove stability or snapshot before holding data across callbacks. |
| Linking | [Library_Build](../../../compiler/host/library.php) prepares and emits ordinary units. LLVM apps already add the support archive. | Propagate required support through installed packages, including LLVM provider to C++ consumer. Split the minimal operations from managed descriptor definitions and heavy includes. Avoid relying on source availability, archive order or dead stripping. |

## Bootstrap and failure

Declaration resolution can precede bodies. Compile the private record using ordinary preparation, lowering and emission. Its implementation depends on buffer operations, never on a constructed canonical string. Keep the public declaration available during SDK generation. Reject recursive provider dependencies and inspect emitted objects and the final link.

Three distinct edges need separate tests.

- [Buffer checks](../../../compiler/05_backend/native/sequence.hpp#L23) currently construct a string. Authored throw literals can also reach [scpp_cleanup_throw](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp#L41). Replace dependencies inside the isolated boot closure with static error identifiers and bounded source information. Keep ordinary buffers' observable failures intact.
- [Allocation](../../../compiler/05_backend/native/compact_buffer.hpp#L17) calls operator new. Allocation failure can already unwind as std::bad_alloc. It does not go through buffer_failure. R1 malloc roles do not change this. Preserve the allocation/free pair. Do not retry failed allocation to construct an error.
- [Language exceptions](../../../runtime/src/sequence/exception_impl.hpp#L68) allocate a payload with owned message and file. Translate a recoverable low-level error once at the outer boundary when safe. If translation itself fails, unwind to the existing native [entry boundary](../../../tools/api_generator/templates/core/entry_exception_boundary.cpp.tpl) without recursively translating. Check source catch behavior explicitly. No new public exception class or guarantee that native exception machinery never allocates.

## Proposed work and gates

1. **Boot closure first.** Separate reusable buffer operations and low-level diagnostics, verify both backends with the old string provider absent from a minimal link. Exercise forced allocation failure, invalid range, rollback, nested unwinding and final release. Check unresolved symbols and link map. Stop for any change to source catch behavior.
2. **Private implementation.** Reuse the B5 record algorithms and ordinary storage contracts. Qualify empty, embedded zeros, 21/22/23 bytes, self-append, copy independence, aliasing, moved-from state and failed assignment. Agree on any missing byte bridge before introducing it.
3. **Isolated SDK binding.** Generate only required private roles, layout and support dependencies. Check source and installed archive use across both consumer backends, stale interface rejection, relink and incremental equivalence. Keep the current production provider selected.
4. **Qualification.** Group lifetime and sanitizer tests, inspect both optimized outputs and compare allocations, compile and execution times with equivalent Clang C++ workloads. Record the zero-inline cost separately. Review the new maximum length, clear behavior, inline API and migration of all native clients before a coordinated ABI switch.

The first decision is whether to require a string-independent minimal link before building out the authored implementation. Recommended yes. This does not require the entire application SDK or all native algorithms to be independent of string.
