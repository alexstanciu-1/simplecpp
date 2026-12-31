# Internal native C ABI declarations

Doc Status: normative

For [application ownership](ownership_slice.md#physical-ownership), a
pointer-sized slot alone does not establish binary compatibility. Producers,
consumers, imported optimization bodies and cached native objects must
agree on control layout, payload access and lifetime operations whenever
those representations cross their boundary. Reject incompatible contracts
before linking or reuse. Keep opaque provider controls within their own
declared lifecycle.

Follow [runtime implementation and authority](authored_libraries.md#runtime-implementation-and-authority). A C-compatible calling convention alone does not make an authored export an external declaration. Its compiler-produced interface owns the binding. Keep native adapters limited to the required physical or foreign operation and keep application policy in authored wrappers.

The SDK owns native metadata under runtime_next/metadata. A native declaration describes a link symbol, target C signature, typed source arguments and result, physical projections and effects. The compiler validates declarations before use. Native declarations and compiler service roles are private. Selecting a package, choosing a namespace or module name, copying a manifest, importing an alias or qualifying a name never grants access. Only SDK-authorized runtime source units can bind internal native operations. Application code sees ordinary safe library declarations. Ordinary functions outside the reserved namespace retain their existing meaning. Raw pointers are never application values.

## Native core dependency direction

The native core must build independently of the authored standard library. It may depend on qualified system and foreign services and shared physical contracts. It must not import authored library symbols, require authored library headers or interpret concrete application types. Keep process entry glue that names a particular program and C++ consumer facades outside the core.

The authored runtime consumes platform services through trusted metadata. These include memory allocation, filesystem and socket calls, clocks, processes, threads and synchronization. Bind directly when the declaration can express all safety and failure requirements. For example, a read may publish only the bytes actually initialized on success. Use a narrow adapter when a foreign layout, callback or error convention requires it. Compiler intrinsics may use core operations without making the underlying native bindings callable by applications.

The core may invoke an explicitly supplied entry point, task, foreign callback or descriptor operation through its validated contract. Respect context lifetime, retention, thread access and unwind rules. Such calls require no link-time knowledge of the concrete implementation. Boot error reporting must work without the authored library.

## Physical primitive publication

A compiler-only service binds a physical role to a qualified calling convention, argument and result representation, failure behavior and provider. It has no application or runtime source spelling. An optional trusted source mapping for other services requires separate authority. Preserve the difference between a slot address and its contents, and between initialization callbacks that may fail and nonthrowing drop callbacks.

Ship a linkable definition for every external role. Optional optimizer-visible LLVM bodies and the linkable implementation must derive from the same authoritative source and agree on target, layout, dependencies, effects and ABI. Pin the manifest, archive and visibility information together. Reject stale or incompatible deliveries before use. Address-only references and residual calls use the archive. No application C++ compilation, worker imports or cross-unit optimization are required for LLVM. Only qualified direct uses may import bodies.

## Allocation and call boundaries

Sparse storage support belongs to the independently built physical core.
Supply element evidence at the call boundary. Support may invoke validated
descriptor operations and failure hooks. It must not import authored
collection implementations or require application-specific C++ bindings.
Package and pin the support with the consuming SDK. Layout-dependent loads
must agree with the qualified target ABI.

Allocation and release belong to the same provider. A compiler service has no callable source spelling. An allocation must respect requested size, alignment and the provider's failure and release rules. The first provider can be fixed. Generic provider selection and a public unsafe language are out of scope.

Retained physical storage uses a private, build-qualified pair for ordinary and over-aligned blocks. Check nonzero power-of-two alignment and bound every size product, header offset and sum by the target pointer-difference limit before publication. Empty buffer capacity acquires no block. Preserve bootstrap allocation failure without constructing a language string. A valid release is nonthrowing and uses the original allocation family and alignment. Foreign allocations retain their own disposal rules.

Each acquired block carries one disposal obligation independent of alias count. Construction guards retain it until publication. On failure retire initialized resources before releasing the block. The allocating and disposing units, optimizer imports and installed packages must agree on provider identity before reuse. A short-lived allocation probe alone cannot establish this agreement.

The initial source boundary covers fixed C signatures with integer scalars, call-borrowed bytes, opaque handles and pointers to target-qualified records. A source operand can supply multiple physical arguments. Evaluate it exactly once in ordinary source order. Keep the captured value live through the call and release it on all exits. Byte lengths exclude any extra terminator and include embedded zeros. A C string requiring a terminator must have a proven terminator and an explicit embedded-zero policy. Do not retain call-borrowed bytes. Reject unsupported conversions and unqualified signatures before emission. Use existing checked conversions where required.

A native record can expose only selected fields. Its storage still uses the complete target size and alignment. Validate these, member offsets, member types and constants against the selected headers. Respect the published initialization, write and lifetime policy. Unlisted fields are inaccessible. A native pointer does not grant dereference, retention, copying or destruction permissions. Initial mappings exclude arbitrary pointer arithmetic, bitfields, variadic calls and by-value aggregate ABI classification.

Preparation resolves visibility, signature, permissions and projections. Lowering consumes prepared facts. Both emitters use the same physical arguments and symbol. A direct C call must agree with the qualified target ABI. A custom provider supplies its own implementation behind a validated declaration. No runtime JSON interpretation or dynamic symbol lookup is required. Native link dependencies follow the selected SDK package. A change to a declaration, its qualification or the selected provider must invalidate dependent compilation or linking as appropriate.

These declarations describe native services consumed by the SDK. The reverse direction, publishing a compiled Simple C++ library to its consumers, follows the [canonical library interface](authored_libraries.md#canonical-library-interface). Importing or linking a library never transfers its authority to call private native services.

## Failure boundaries

The calling convention determines how arguments cross a boundary. The interface must separately specify how failures cross it.

| Boundary | Required behavior |
|---|---|
| Simple C++ calling a compiled Simple C++ library | Use the agreed target exception and cleanup protocol. Reject incompatible unwind requirements before linking. |
| SDK calling a native C library | Honor the declared native error convention. Map status codes, sentinels or other error channels at the owning boundary and preserve required cleanup. |
| Independent C caller entering a future public foreign export | A fallible binding must translate exceptions into a documented C error channel such as a status and optional error output. No language exception may unwind into the C caller. Specify output validity and release duties on success and failure. |
| Runtime bootstrap | Use bounded, allocation-safe diagnostics. Propagate allocation failure without constructing a language string. Translate recoverable errors only at a safe boundary, as required by the [bootstrap contract](authored_libraries.md#isolated-sdk-string-provider-qualification). |

Internal C-linkage calls between compatible compiler-generated units may use the agreed unwind protocol. C linkage alone supplies no such guarantee. These rules add no application syntax.

## Synchronous byte projections

The trusted runtime may consume an immediate checked byte view through
`__scpp_append_bytes(destination, source, start, count)` or
`__scpp_string(source, start, count)`. These operations fuse projection,
slicing and consumption. No buffer-derived view can escape the expression.
Use a named dense compact buffer with unsigned byte storage (any supported
inline capacity and counter width) or a readonly string parameter as source.
An inline record parameter borrowed readonly may also supply a declared
buffer field through the ordinary scoped readonly field projection.
The destination is a named writable dense compact byte buffer. Ordinary
synchronous helpers can bind private fields to those parameters. Exclude
closures, suspended bodies and untrusted code.

Select owners and evaluate arguments once in written order. Project current
storage after evaluating scalar arguments. Require start in [0, initialized
length] and count in [0, initialized length minus start], using the logical
length for strings. Preserve checked byte-slice failures even for empty
ranges. Empty ranges require no data access. Preserve embedded zeros.

Append validates spare capacity before copying, raises `buffer_full` on
insufficient room and publishes the complete suffix once. It never grows.
The source lies in initialized bytes and a self-append writes only to fresh
storage. Construction produces an independent canonical string through its
ordinary fresh result contract. Keep the source intact on failure. No
terminator is required on the input. The string owns its terminator rules.
Existing partial-write semantics for native providers remain independent.

A qualified declaration may request ReadableBytes for a stable initialized
range or WritableBytes for one exclusive fresh suffix. These are internal
physical capabilities. Preserve the existing string input projection.
Initially accept writable dense byte buffers across supported inline counts
and counter widths. Neither Element nor trivial copy alone grants access.
Do not expose a source pointer, escaping view, header or count setter.

Evaluate arguments once in source order. Resolve current owner storage after
argument effects. Reject unstable, conflicting, escaping or reentrant borrows.
Validate an explicit nonnegative byte limit against spare capacity before
calling, or supply all spare capacity. The synchronous provider may initialize
only that range and must never retain it. Zero extent permits no access.
A negative signed result publishes nothing. Validate a nonnegative returned
byte count against the supplied limit before publishing that prefix once.
An invalid count or unwind publishes nothing. Preserve the old live prefix.
Authored callers own growth and retries. Trust requires a qualified provider
that actually respects the bound and initializes every reported byte.

Revision 2 of the installed Runtime 2 observation catalog accepts a single
`WritableBytes` argument in addition to the revision 1 scalar observations.
The physical signature is `int64_t(unsigned char *, int64_t)`. The second
argument is all remaining capacity. A discarded return still checks and
commits the count. The publisher checks the selected function definition
against that signature. The installed declaration and its implementing
archive are both part of the SDK identity.

A qualified binary64 input maps to C double without numeric conversion.
Private decimal providers produce bounded fixed shortest, exact terminating
or precision-controlled general digits. Presentation belongs to the caller.

## Runtime 2 scalar bootstrap

The independent LLVM target uses the Linux x86-64 system startup and C ABI.
Qualify the target triple, data layout and integer widths independently of a
C++ standard library. The compiler supplies process entry, checked scalar
failure edges and declarations for services actually used. Diagnostic output
and termination may use declared libc operations. Preserve restricted source
visibility. An external symbol, a project manifest or a copied source file does
not authorize a native call. Validate trusted bindings and target identity
before use. Keep the compiler host toolchain separate from target dependencies.

### Runtime 2 physical services

Apply the [Runtime 2 architecture checklist](authored_libraries.md#runtime-2-architecture-checklist). Earlier approval of C++ primitives for a different SDK does not transfer to this target. Record the provenance of any linked support or imported IR. Compiling a C++ implementation to bitcode does not change its origin.

A system C function can be consumed directly through a qualified ABI declaration. The scalar pilot binds `write`, `_Exit` and a private fixed-format use of `dprintf` on Linux x86-64. This grants no general variadic binding or source-level access. Keep the platform signature unchanged. Map native failure conventions at the owning boundary. Compiler-selected physical operations may use direct LLVM instructions, shared LLVM routines or authored support under the same observable contract.

For separately compiled authored calls, publish the physical failure convention as part of compatibility. A scalar-only provider that may terminate on an ordinary guard failure cannot serve a caller that must unwind live storage or run a finalizer. Reject incompatible packages before linking. Preserve allocation-independent bootstrap diagnostics. The transport encoding remains a separate decision.

#### Runtime 2 synchronous returns (R2-2)

The Linux x86-64 authored ABI uses a target-owned return description shared by definitions, imports, calls and exits. Preparation specifies semantic alternatives and lowering supplies transfers and cleanup edges. Only the physical ABI implementation encodes tags and packs results. Changing the encoding invalidates provider and consumer artifacts together, including R2-1 terminal providers. Native functions retain their own signatures.

Direct returns carry the ordinary payload and one 64-bit state word. Void and indirect delivery return only the state. An indirect callee constructs into fresh caller storage, rolls back completed acquisitions on failure and publishes an active payload only for an alternative that contains one. Callers test propagation before consuming a payload, publishing a replacement or performing the next source effect. Direct inactive payloads use defined placeholders. Merge components before packing at the return boundary. Transport need not match persistent storage.

| Low bits | Meaning |
|---|---|
| 00 | Normal return, zero by default. Upper bits may encode ordinary alternatives. |
| 01 | Propagating owned exception |
| 10 | Ordinary failed result carrying an owned exception |
| 11 | Propagating allocation-independent diagnostic with catalog ID in the upper bits |

Only bit zero requests propagation. A layout whose sole normal state is zero may test the full word for nonzero. Compact alternatives require the bit test. Both pointer tags require a non-null ownership address with at least four-byte alignment and a qualified integral pointer round trip. Each carries one strong reference. Forwarding and moving to pending storage transfer it unchanged. Taking consumes it. Discard releases it once. Non-consuming observations preserve the original owner. Retagging a consumed failed result as a throw transfers that same reference. Static diagnostics own no resources and bypass typed catches. Reserving tags grants no new source permissions.

The Runtime 2 synchronous authored `result<int>`, `result<bool>` and
`result<float>` returns carry one payload word followed by the tagged state word.
The payload is the full signed integer, the normalized boolean, or the exact
binary64 bits respectively. Success carries state zero, including successful
false and negative zero. Ordinary failure carries the owned exact-root
exception with tag `10` and a zero placeholder payload. Publish the result to
the caller's slot only after checking bit zero. The boolean and float forms
cover local bindings and synchronous authored calls. With the numeric
module, authored `result<int32>` uses the same slot and status words.
Its payload is the signed int32 value extended to that word. Complete any
checked conversion before publishing the success state.
Ordinary Runtime 2 packages use `result<int64>` and `result<bool_t>`
as the exact integer and Boolean output identities for this convention.

The synchronous authored `result_or_false<float>` uses the ordinary split
carrier. A presence word distinguishes the active float from the false
sentinel, and a separate payload word preserves the exact binary64 bits.
The absent slot has both words zero. An authored call carries the split
value and the usual separate propagation status.

The exact authored `result_or_bool<nullable<int64>>` publication uses the
existing aggregate delivery convention. Its 32-byte slot holds outer
presence, the ordinary two-word nullable integer, and the boolean alternate
word in that order. The alternate word is read only when outer presence is
clear. A successful null sets outer presence and leaves inner presence
clear. The caller supplies fresh storage and checks the separate i64 status
before publishing the result.

A pending exit survives cleanup and normally completing finalizers. A superseding exit discards the old owned state or pending return. Propagate even through frames with no local actions. A failure escaping destruction terminates. Only the outer entry reports unhandled ordinary failures after cleanup, preserving failure status if diagnostic output fails. No language failure crosses a foreign frame. Typed matching, general exception construction, suspension and worker transport require separate qualification.

#### Runtime 2 built-in errors and dense allocation

For R2-3, an intrinsic error owns one strong reference to an aligned control with a catalog diagnostic identifier in its payload. The built-in release routine identifies this closed provider. Preserve that identity and reference through propagation and pending exits. The outer boundary reports the stable diagnostic before final release. Keep its ownership tag distinct from an allocation failure. No public raw pointer, user-visible allocator, or C++ exception support is implied.

Dense byte storage uses the target allocation pair and no over-aligned provider. Empty owners acquire no block. Checked byte comparison may use the private C memcmp contract after bounds validation. Transfer may use LLVM memory intrinsics with the proven alignment and overlap semantics. Publish compatible service and layout identities for independently compiled callers and providers.

#### Runtime 2 private exact unique payloads

The `private-exact-unique` service is available for closed local groups certified
by the exact ownership proof. Each slot contains one naturally aligned payload
pointer with null as the empty value. Use the qualified target allocation pair.
A fieldless payload still reserves one byte. A nonempty borrow supplies the
payload address directly, including across a synchronous constructor or method
call. An empty borrow reports `ownership_empty_access` before argument effects.

The proof records field-only disposal for a factory guard and completed disposal
for a published owner. The nonthrowing direct transfer clears its source before
publication. Replacement publishes the completed incoming owner before retiring
the prior payload. Scope cleanup clears the slot before disposal. The private
representation is unavailable for owner parameters, owning results and groups
with escaping or unproved endpoints.

#### Runtime 2 canonical text

Use the verified dense byte owner for private string storage. The authored provider uses the same synchronous tagged return ABI as its callers. A trusted catalog failure uses tag 01 with the allocation-independent fallback from R2-3. Literal storage is immutable and does not escape into an owned value without copying. A fresh indirect text result is live only on success. A readonly reference carries the address of a live owner. Bind private roles through the compiler-owned publication and reject incompatible layout, signature, failure or lifetime facts before use.

#### Runtime 2 owned nullable storage

Compiler-owned target metadata describes the physical layout and absent
state of each published owned nullable specialization. A reserved state
must be excluded from every valid representation of the present payload,
including empty, inline and heap states where applicable. A layout can
use a separate presence field when it cannot supply a reserved state.
The nullable carrier keeps its source type and ownership contract.

Preparation and common lowering select presence observation, checked
projection, copy, move, replacement and retirement. A nullable slot owns
its payload only when present. The nullable operations check presence
before invoking ordinary payload operations. A fallible copy acquires the
replacement before retiring the prior destination. An indirect callee
constructs into fresh caller storage through the ordinary tagged return
convention. Lowering commits a live destination only after success.

For Linux x86-64, Runtime 2 `nullable<string>` uses the 24-byte canonical
text layout with alignment eight. Its target metadata reserves `0xFF` at
byte offset 23. Valid inline tags are `0x80` through `0x97`, and the final
heap capacity byte has its high bit clear. Present empty text retains its
normal encoding. Publication verifies that the metadata agrees with the
canonical text geometry and selects an unused tag. Target fingerprints
cover the nullable layout.

Runtime 2 also supports a shared `Element` call whose argument is an
optional inline struct with canonical scalar and string fields and no
authored destructor. The application supplies a descriptor for the existing
presence word and inline payload layout. Acquisition constructs a payload
only for a present source. It publishes presence after field acquisition
succeeds and retires a present destination only after successful replacement
acquisition.

The Linux x86-64 Runtime 2 compact vector pilot uses the authorized
standard authored `vector<T>` application. Its sole owned member `items`
occupies bytes 0 through 15 with alignment eight. The absent header has a
null data pointer, live count one and capacity zero. Presence compares the
complete header. Present headers keep the ordinary `live <= capacity`
invariant, including fresh empty `(null, 0, 0)` and empty storage with
reserved capacity.

Only nullable operations read the reserved header. Retirement detaches the
live owner and initializes the optional slot to absence before ordinary
payload cleanup. A consuming transfer also leaves its source absent.
Wrapping or copying finishes all fallible acquisitions before replacement.
The pilot admits local and instance storage and synchronous by-value
transport between application units. An application can pass a canonical
`nullable<vector<int>>` to a shared `Element` body, including one in an
installed archive. The application supplies the compact descriptor and its
presence-aware lifetime operations. Element lifetimes that can invoke user
cleanup callbacks, nullable collection elements, globals and concrete
nullable-vector export signatures remain outside this qualification.

The compact authored `nullable<hash<V,K>>` uses four 16-byte owners with
alignment eight. The target metadata selects `keys` at offset zero, followed
by `values`, `hashes`, and `buckets` at offsets 16, 32, and 48. Absence marks
only `keys` with `(null, 1, 0)` and leaves all sibling headers zero. Fresh and
cleared present maps retain the ordinary all-zero representation. A present
map with reserved capacity keeps its ordinary allocation and counts.

Copy acquires the complete ordered payload in private storage and rolls back
completed acquisitions in reverse order. A move consumes all four headers.
Retirement detaches the complete live payload, marks the former slot absent,
and retires buckets, cached hashes, values, then keys. The first hash slice
uses the same callback-free element lifetime and synchronous by-value
transport boundaries as the compact vector.
