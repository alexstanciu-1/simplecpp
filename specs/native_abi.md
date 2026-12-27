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
