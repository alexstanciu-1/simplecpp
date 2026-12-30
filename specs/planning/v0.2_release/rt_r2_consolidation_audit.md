# RT-R2 consolidation audit — ownership, fields and destruction

Doc Status: planning

Baseline is the [RT-R2 working tree](rt_r2_results.md) on top of `25e8c667d`. This is a proposal for the isolated SDK. The standard SDK already supports a wider language surface. Its implementation is useful evidence, but its headers and runtime archives must be absent during isolation tests.

## What blocks authored storage

[Storage](../../../runtime_next/string/src/storage.phs) owns one `buffer<byte,23,64>` with a live terminator. [Vector](../../../runtime_next/src/collections/vector.phs) owns a `buffer<T>`. [Ordered hash](../../../runtime_next/src/collections/hash.phs) owns key, value, hash and bucket buffers. None requires shared allocation to hold its own storage. A heap-backed buffer can move out of a function without becoming a shared owner. Its destination must take responsibility for one final release.

The minimum path to RT-R3 is compact storage, field construction, transfer and rollback, plus a failure path that works before strings exist. General owner transport becomes necessary for owner-bearing elements and calls. A general authored destructor is needed when a payload defines one. Compiler-generated buffer cleanup must work even when no such method exists. These requirements can be qualified independently.

## Local observations

Seventeen focused PHS inputs were built separately with the staged RT-R2 scalar SDK, general API enabled, Clang -O1, C++ and LLVM. Both targets agreed on all 17. Four executable runs succeeded. The other 30 builds stopped before execution. These are first failures, not evidence that the next layer is ready.

| Inputs | Count | First observation on both targets |
| --- | ---: | --- |
| Local exact shared record echoing its integer field at destruction, ordinary void helper called from entry | 2 | Printed 8 and 4 respectively |
| Return shared, return unique, read shared parameter, return weak from shared parameter | 4 | Bootstrap signature admission rejects owner storage |
| Destructor with a conditional or call to a scalar helper | 2 | Bootstrap rejects lowered_destructor |
| Nested integer record, shared, weak, string, vector of int, hash of int to int, private default byte buffer | 7 | Managed record fields diagnostic, even for the trivial nested record |
| Default byte buffer local | 1 | Sequence storage unavailable |
| Inline wide byte buffer local or field | 2 | Descriptor-free storage required during type resolution |

The weak-return case crosses two boundaries. The field-only wide declaration fails even without constructing an owner. The [build driver](../../../compiler/host/build_records.php) selects compact storage from collection publication. The [string publisher](../../../runtime_next/string/package.php) already needs compact storage before collections. Bind storage to a pinned physical service independently of collection availability and include that selection in reuse checks. A process environment override would leave installed clients dependent on build configuration.

## One lifetime plan, three consumers

1. **Construction and field composition.** [Bootstrap validation](../../../compiler/host/bootstrap_sdk.php) accepts only i64 field layouts and a narrow set of executable steps. [Lowered layouts](../../../compiler/05_backend/lowering/declarations.php) already describe subobjects, buffers, fallible copies and reverse release order through `release_fields()`. Reuse these facts for required operations on each reachable layout, including implicit construction, replacement, cleanup and callbacks. Traverse inline fields recursively, stop at indirect handles and track visited operations to handle recursive records. Report the first missing operation with its field path. Require copy only where a copy is performed. Keep C++ RAII and explicit ordered release mutually exclusive for each field. LLVM must honor the same completion state.
2. **Escaping ownership.** [Exact ownership](../../../compiler/05_backend/lowering/exact_ownership.php) proves a closed alias group. Crossing a signature or field loses that proof. Preserve this decision for the entire connected group. [Signatures](../../../compiler/05_backend/lowering/scalar_ir.php) already carry payload and result information. Reuse the [general control and disposal contracts](../../../compiler/05_backend/native/owner_support.hpp) and [LLVM owner lowering](../../../compiler/05_backend/emit_llvm/owners.php) for escaping groups. Publish only required provider operations. Preserve general shared control, direct local unique and the existing escaping unique ABI separately. Never reinterpret the exact two-count prefix as a general control. Keep identity-sensitive operation tables and callback addresses canonical across units. Verify allocation and release in different modules. Defer foreign controls, polymorphic casts and suspended or captured owners until their additional services qualify.
3. **General destruction.** [Lowering](../../../compiler/05_backend/lowering/cleanup.php) already falls back from simple outputs to an ordinary method body. Validate that body's reachable calls and hidden cleanup like any other function. C++ has a nonthrowing boundary. [LLVM](../../../compiler/05_backend/emit_llvm/cleanup.php) calls `scpp_destructor_call` in [cursor_cleanup.inc](../../../compiler/05_backend/emit_llvm/native/cursor_cleanup.inc). Publish that small noexcept trampoline independently of cursors and managed strings. A nounwind declaration alone cannot implement termination. Preserve [destructor semantics](../../destructors_v0_2.md) for body and member failures. No additional destructor body patterns are needed.

### Shared invariants

- [Typed guards](../../../runtime_next/bootstrap/scpp/owned_record.hpp) restrict value byte copies to trivially copyable payloads. Use final-storage initialization callbacks for fresh managed payloads and qualified construction for copies. Never duplicate a live buffer header by raw copy.
- On successful final release run the authored body once while fields are live, then reverse field cleanup. On failed construction skip the incomplete enclosing destructor and unwind only initialized members under existing completion rules. Internal unpublished copies release resources without observable inline destruction. A genuine last strong release still destroys its completed target. Relocation transfers the obligation once.
- Preserve [ownership rules](../../ownership_slice.md) for construction publication, reentrant destruction, weak expiry and unique consumption. Test failed construction with an escaped weak self, attempted lock during final release and surviving observers. Use existing owner permissions. A physical capability cannot grant a new source operation.

## Native dependency boundaries

| Existing reusable code | Isolation work |
| --- | --- |
| [String boot helpers](../../../runtime_next/string/boot.cpp) and [sequence boot include](../../../compiler/05_backend/native/sequence.hpp) | Extract the shared element layout and required byte, range and inline lifetime operations. [Storage](../../../runtime_next/string/storage.hpp) currently imports vector application storage. Avoid pulling in the complete compact buffer translation unit and its carrier layouts. |
| [Static failure payload](../../../runtime_next/string/boot.hpp) and [bootstrap entry](../../../runtime_next/bootstrap/core.cpp) | Entry catches standard exceptions, while the standalone boot failure is a separate struct. Bridge it explicitly, preserving message length and location through unwinding without constructing a managed string. |
| Existing sequence handle callbacks and ownership provider | The owner-enabled sequence path accesses application control counts directly. Use the same qualified provider actions for fields, slots and standalone owners. Verify actual final release during failed element copying. |
| RT-R2 SDK publication and LLVM visibility | Keep application-specific construction and destruction in emitted callbacks. Publish small physical operations once, with archive fallback. Check transitive includes, undefined references, archive extraction and LLVM application object provenance. |

## Proposed sequence for discussion

1. Qualify reachable lifetime operations through ordinary lowered layouts and functions. Start with trivial nesting and general destructor bodies, including termination tests.
2. Enable compact buffers independently of collection publication. Exercise a private inline byte field, heap growth, return, move, rollback and failure reporting. **Checkpoint 1** requires a relocated SDK running these cases with legacy inputs unavailable. This unlocks string storage work. It does not certify the full string interface.
3. Publish the general owner operations required for direct calls, returns and shared or weak fields. Keep closed groups unchanged. **Checkpoint 2** requires cross-unit ownership, aliasing, expired observation, constructor failure and reentrancy on both targets.
4. Compose buffers of managed records with owner fields and authored destruction. Test success, partial failure, replacement, relocation, erase and final release. Run installed C++ and LLVM tests, application and provider sanitizers, incremental versus clean equivalence and dependency checks on dev002. Compare empty, byte-only and owner-bearing clients against RT-R2. Track helper and callback counts separately.

Keep string algorithms in RT-R3 and collection algorithms in RT-R4. Repeat the composition tests with actual authored types as those packages become available. Any missing service must fail closed with a diagnostic. Keep production defaults and public permissions unchanged.
