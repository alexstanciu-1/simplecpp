# Authored libraries

Doc Status: normative

An authored module declares `"kind":"library"` in module.json. It owns sources and explicit dependencies, has no application entry and performs no top-level execution or global initialization. A dependency can supply source or a matched installed package. Resolve the same public declarations for both. Existing applications retain their entry, runtime and within-module lookup.

A top-level declaration belongs to its module. Only an individual declaration prefixed by `export` is published to direct dependents. For example, PHP flavor admits `export function plusone(int $x): int { return helper($x); }`. A helper without the modifier remains accessible across files of its module. A namespace, import, alias or dependency edge cannot re-export declarations. Reject ambiguous identities, exports of internal signature types, export blocks and namespace exports. Public members require a visible owner and retain their own visibility. Keep exports even without a local caller. The manifest contains no export list.

## Ordinary binary exports

An installed record can carry private dense and [sparse storage](buffer_storage.md#private-sparse-storage).
Derive field order, storage kind and canonical element expressions from the
prepared declaration. Bind fixed types and ordered binder references,
including repeated arguments, through validated descriptors. Keep child
layouts and field offsets for projections even when copying is trivial.
Reject inconsistent declarations, dependencies, storage and provider pins
before use. Existing compact32 declarations retain their meaning. Imported
private storage grants no source privileges. The consumer must be able to
own, transfer and unwind the record without access to the producer source.

Ordinary profiles publish synchronous free functions with fixed required arguments. Preserve parameter names and declaration order across syntax flavors. Apply the usual source rules for named arguments, evaluation order and reference binding. Diagnose unsupported exports during preparation, before publishing a generation. Defaults, variadic parameters, writable references other than synchronous int64 slots, returned references, asynchronous operations, callbacks, arbitrary records and a general cross-provider exception protocol remain outside these profiles.

The original profile uses only by-value signed 64-bit integers and a signed 64-bit result. Keep its existing interface rows with no per-function ABI field. An original row using any managed input or result requires `"abi":"managed-v1"`. Use the same profile for ordinary and SDK exports. The ABI version and ordered canonical signature determine all physical slots and ownership obligations.

| Canonical type | Parameter mode and physical slot | Result |
|---|---|---|
| `int64` | `value`, one signed 64-bit word | Direct signed 64-bit return |
| `string` | `readonly_reference`, address of the canonical string | Construct into fresh, uninitialized caller storage |
| `vector<string>` | `readonly_reference`, address of the selected standard vector | Deliver into a fresh caller-owned empty vector with guarded storage |

Additional ordinary signatures use the same validated interface. Validate each ordered type and mode independently and reject unknown combinations. A signature using these additions requires the explicit `ordinary-v2` ABI marker. Preserve previously admitted rows unchanged.

- A bool argument or result uses the ordinary normalized scalar truth representation.
- A writable int64 reference borrows an exact writable slot for the call. It may be modified and must never escape. Preserve argument evaluation and alias rules. Such calls cannot claim pure reader effects.
- A nullable int64 or string input is a synchronous readonly reference. Respect absence without reading an inactive payload.
- A result_or_false of int64 or string may be returned through the ordinary carrier delivery convention. Preserve the active alternative independently of payload truth. Only a live payload needs cleanup. Return the split integer alternative directly. Deliver the managed alternative by assignment into a caller-owned live empty carrier passed first. Both backends use that explicit destination for the managed alternative. Whole-result inputs remain forbidden.

Runtime 2 also admits `nullable<int64>` as an ordinary result. The
`ordinary-v2` interface uses the existing signed word and explicit presence
layout inside the tagged call return. An absent result does not expose a
payload, and present zero remains distinct from absence.

For a managed result the physical return is void. Place the destination address first, followed by one slot per parameter in declaration order. A readonly borrow is synchronous and cannot escape. Preserve each selected owner through the call. The caller takes ownership of a completed result only on success. On failure unwind constructed state exactly once, preserve any live destination being replaced and propagate the original failure. Use the existing target's checked failures and exception ABI. The producer must check its lowered entry against the same physical contract used for imported calls.

Ordinary exports may borrow a published standard collection as a synchronous readonly input. Identify the application by its standard family and ordered canonical arguments, resolve it against the exact pinned provider and use its ordinary record storage. Revalidate each argument and mode on import. Do not infer identity from record shape or collection capabilities alone. Preserve earlier vector<string> rows and result permissions. Other collection results and writable collection parameters require separate qualification.

The Runtime 2 LLVM profile also publishes `result<vector<string>>` and
`result_or_false<vector<string>>` as `ordinary-v2` returns. Use the existing
caller-owned tagged aggregate with its destination address first. The pinned
collections generation supplies the success payload, including successful
empty vectors. Only success constructs that payload. The checked alternative
owns its error, while the false alternative stores the sentinel. Existing
tagged failure delivery preserves the caller's prior destination.

The Runtime 2 ordinary inline-record profile publishes `result<T>` when
`T` is a producer-owned top-level data struct with nonempty readonly public
`int64` fields in declaration order. The record has no base, interfaces,
methods, defaults or managed fields. The `ordinary-inline-record-v1`
signature references a declaration in that same package. The package
publishes its ordered fields and `inline-readonly-words-v1` storage
contract. A consumer resolves the source type and function result to the
same installed declaration. Lowering derives the record layout and uses
the existing destination-first tagged result convention. An unsuccessful
result preserves a live destination during checked extraction.

A separate `inline-readonly-managed-v1` descriptor admits readonly public
fields of `int64`, canonical `bool_t`, canonical `string` and canonical
`vector<string>` in the same producer-owned record shape. Its field list carries each name and
type in physical order. A vector field pins the exact collections
generation and resolves its element storage through that provider.
Imported managed declarations support field reads and copies of values
constructed by the producer. Lowering copies integer and Boolean words directly and uses
the existing ownership operations for strings and vectors. The tagged
result guard releases initialized fields in reverse order when delivery
fails and preserves a live caller destination until success.

The Runtime 2 opaque-record profile publishes a synchronous readonly
borrow of a producer-owned value with one private nullable shared owner.
It also delivers the owned value directly or in `result_or_false<T>`. A direct
return uses the `opaque<T>` result identity and the ordinary checked record
return into caller-provided storage. The `ordinary-opaque-record-v1`
signature references the package's `nullable-shared-owner-v3` declaration. The consumer may copy, move and
release the handle through the qualified shared owner operations, with
final release performed by the provider's control descriptor. The
private payload, field and provider methods remain outside the consumer
interface. The installed declaration provides no default constructor.
The existing tagged carrier distinguishes ordinary false from a successful
empty handle.

Runtime 2 archives whose echo operations use `archive-stdout-v1` call the
final executable's stdout byte and word entry points. The executable
selects the installed standard stream policy or the Core descriptor policy
for all participating archives. The call returns zero on success or the
existing tagged diagnostic state, so archive cleanup and caller unwinding
both run before the entry reports a failure. No runtime stdout policy is
embedded in the archive.

Verify the canonical string ABI and, for collection signatures, the exact pinned standard collections generation. Resolve each collection role against the consumer's validated declaration. A matching name, user-defined list or native checkout vector cannot substitute for that provider. An incompatible or missing provider must fail before use. For example, PHP flavor admits `export function pick(const vector<string> &$values, int $index): string { return $values[$index]; }` with the qualified standard vector.

Generate a versioned public declaration interface from prepared declarations. Bind it to the target, physical call convention, module-qualified symbols, link requirements and matching archive. On the initial LP64 target each published word is a signed 64-bit integer with the platform C calling convention. This is a compiler-owned ABI. Keep implementation bodies out of the public declaration interface. Private helpers remain private even when distributed as specialization inputs. Never transfer native privileges. Internal symbol identities must not collide across providers. Resolve private native bindings only in their authorized SDK units under the [native contract](native_abi.md).

Publish complete generations. Reject missing, stale or incompatible artifacts before use. Preserve the last successful publication after a failed build. Semantic changes invalidate affected uses, physical changes invalidate callers, and artifact changes require relinking even when the public interface is unchanged.

Each installed package identifies its complete static dependency closure. A final link must select one generation per module, including private dependencies. Reject conflicting selections before linking. Consumers may distribute the selected generation without provider work directories. Integrity checks assume a trusted native package producer.

## Runtime implementation and authority

Simple C++ is the primary implementation language of its own runtime. Native code provides physical primitives, platform integration and external ABI interoperability. Additional native implementations require demonstrated necessity. Record the missing guarantee, external requirement or reproducible measurement, the narrow operation needed and how to verify it. Existing native services remain available until their replacements qualify.

**Authored source is authoritative for authored functionality. Metadata is authoritative for externally supplied functionality and intrinsic contracts.**

An SDK role association selects an explicitly exported ordinary function for each supported supplied arity. Only trusted, authorized associations may replace a language binding. Match canonical inputs, modes, result, synchronous call effects and package dependencies before use. Reject missing required mappings, duplicate or conflicting providers and incompatible exports. A matching signature alone grants no role. A profile that predates a migration retains its declared providers.

An overloaded role identifies the selected source variant and supplied arity independently of its native symbol. Allow different variants to select different providers. Disallow competing providers for the same variant and reject stale, missing or incompatible required associations. Withdrawn variants must not obtain a sibling's implementation. Preserve the source contract before substituting the provider, including operand order, temporary lifetime, aliasing and snapshots across later mutations. Include the resolved mappings in incremental identity.

The authored text provider may consume the existing typed PHP implode and http_build_query applications through ordinary readonly traversal. Preserve insertion order, separator-first evaluation for implode and the [query rules](boxed_slice.md). Preserve the distinction between absent and empty separators and between integer and string keys. Retain native numeric conversion where precise output and diagnostic equivalence require it. This grants no additional builtin overloads.

A trusted module binding may compose a synchronous ordinary export with an existing native sink. Validate the projected input modes, intermediate result and sink against the selected providers. Preserve the original module gate. Capture earlier operands before later argument effects, evaluate each expression once and release the intermediate on both normal and exceptional exit. Only the application calls both providers. This grants no additional ordinary export modes or reverse native dependency.

Bind labels, argument order, conversions, checked access and diagnostics against the original language declaration. Direct calls to the export use its own declaration. Project collection storage only for signatures that use it. Deliver managed results into fresh storage through the ordinary library call contract. The provider must not implement an alias by calling its own language binding through a bootstrap fallback.

- Compile the runtime through ordinary preparation and lowering. Derive installed metadata from explicit exports, their resolved types, capabilities, effects and validated physical bindings. Generate only facts required by the supported interface. Keep helpers private. Do not maintain a second handwritten declaration for an authored export.
- External metadata owns native signatures, projections, lifetime and failure rules. Intrinsic metadata specifies physical operations and their guarantees. The compiler checks the implementation against those requirements. A language role or flavor alias may select a compatible export without redeclaring its signature. Reject conflicts before publication. An authored provider cannot grant itself an intrinsic, native privilege or canonical language role.
- Derive required foreign declarations and emitter bindings from the same validated interface. Keep private storage details inside their owner unless a physical boundary requires them. Use existing package integrity, dependency and invalidation rules. Publication must not introduce application C++ compilation into supported installed LLVM builds.

The compiler owns physical storage, lifetime enforcement and capability selection. The library owns algorithms and policy, including text, builders, JSON, CSV, vector growth, hash probing and insertion order. Use checked dense buffer operations for initialized prefixes. Sparse storage requires independent slot liveness with the same element construction, transfer, rollback and final release guarantees. Neither storage model determines hash policy. This separation grants no new source operations or export profiles.

Build the [independent native core](native_abi.md#native-core-dependency-direction) first. Validate trusted ABI metadata, compile the authored runtime and publish its derived interface with matching artifacts. Applications consume the installed interface. Keep allocation and matching release, platform calls and external bindings behind the trusted boundary. Boot failures must be reportable without constructing the failed higher-level service.

Simple C++ is the primary standard library language and owns collection and text policy. A small private physical primitives library may implement ownership transitions, weak locking and final release in C++ compiled during SDK production. The [primitive publication contract](native_abi.md#physical-primitive-publication) governs these services. Keep physical allocation, atomic operations, memory ordering and descriptor invocation available independently of that policy. Native unwinding and scheduling may remain where required. The compiler determines ownership effects and places lifetime operations according to the [ownership contract](ownership_slice.md#ownership-policy-and-optimization).

## Bootstrap publication during runtime migration

An independently published minimal SDK may provide a strict subset of the standard services. Build it from source without an installed SDK, legacy runtime objects or optional provider headers. Use the ordinary library and application pipeline, pinned interfaces and matched target facts. The selection identifies the available services. Diagnose unavailable operations before linking. Never supply an absent service from an ambient SDK. A minimal publication cannot qualify as a complete release.

Require checked process exit, scalar arithmetic with checked failures, integer output and a callable authored export. Preserve the same evaluation and failure semantics for admitted operations on both backends. The compiler schedules ownership effects and selects qualified primitives. Application-specific destruction remains in the compiled application. During migration, enumerate temporary native entry, diagnostics and physical support with their callers and removal criteria. Keep bootstrap failures independent of managed text and optional providers. The LLVM application build consumes prebuilt support without compiling C++.

### Physical service requirements

Source permissions, physical representation and installed services are independent decisions. A verified SDK supplies qualified bindings with their ABI and artifact dependencies. A package label, symbol spelling or optimization body alone cannot grant a capability. The isolated scalar core supports checked unsigned byte conversion independently of string publication. Preserve the integer range failure and source module boundaries.

Record requirements when selecting physical layouts and external bindings, including implicit construction, rollback, cleanup, address-only references and entry support. Direct instructions require no service unless they use an external dependency such as a failure edge. Both backends implement the same published source contract and may select different resources. Never derive support requirements by searching rendered source or IR.

Keep requirements per emitted source unit and combine them with those of retained units and imported libraries before publication or linking. Replacement and retirement remove obsolete uses. Preserve the last successful generation on failure. Compiled libraries carry the requirements of their implementation, including private operations, across consumer backends. Reject an incompatible migration package lacking this evidence and require republication. Keep existing standard package compatibility outside the isolated profile. Missing services must fail before linking, with the requesting origin and missing dependency. Unknown or unqualified features remain unavailable.

### Isolated storage and lifetime services

A minimal SDK can publish compact buffer storage independently of collection algorithms. Pin that convention with the service publication. Check each reachable operation against the supplied physical services, including implicit field construction, transfer, partial rollback, destruction and calls from authored destructors. Follow inline subobjects recursively and handle indirect references through their ownership contract. A requirement to release a field alone imposes no requirement to copy it.

Construct nontrivial values in final storage through qualified initialization. Preserve the active member set on failure and the reverse release order in [destruction](destructors_v0_2.md). Relocation transfers exactly one lifetime obligation. Unpublished internal copies suppress authored inline destruction while retaining genuine ownership releases. Terminate on an exception escaping a destructor. Keep boot diagnostics independent of managed strings through unwinding and at entry.

## Compiler knowledge and type descriptions

Resolve a type's identity separately from the operations and representation its
description supplies. Preserve nominal identity for binding, visibility, exact
matches and diagnostics. Choose ordinary library behavior from declared
contracts. A name, matching layout or familiar method spelling alone grants
no capability. The categories below describe responsibilities. They do not
reserve new source names, publish types or extend the set of supported exports.

| Responsibility | What the compiler may rely on |
|---|---|
| Language roles | Resolve the canonical boolean, integer and floating families and string roles for literals, conditions, calculations and text contexts. Keep the distinct semantics of `null`, `void` and `never`. A role identifies the expected contract without selecting its implementation. |
| Semantic protocols | Apply the [carrier rules](type_use_modifiers.md#carrier-capability-responsibilities) for shared, unique, weak, value, nullable and result families. Delegate payload operations where permitted. Binding, borrowing, active alternatives, runtime kinds, suspension and unwinding retain their own language rules. |
| Capabilities | Use declared or derived requirements for storage, lifetime, conversions, operations and calls. Respect the [generic implications](metaprogramming_contract.md) of Element, Integer and HashKey. Treat Collection, HashCollection, Iterable and Stringable as descriptions of behavior. Check the specific operation, access mode and effects needed at the use site. Traversal alone grants neither indexing nor insertion. |
| Physical intrinsics | The compiler may directly implement [buffer storage](buffer_storage.md), fixed layouts, references, calls and descriptor operations. It may use proven physical facts to optimize them while preserving evaluation, aliasing, failure and lifetime rules. |

Source and installed declarations enter the same binding, preparation and
lowering contracts. Preparation selects an operation and verifies its
requirements. Lowering consumes that selection and its physical evidence.
An installed shared body supplies a link target. Callers need no knowledge
of its algorithm. For example, an append requires the destination's append
contract, the prepared element transfer and the selected implementation.
No specific collection name implies that append is legal.

Library implementations own text algorithms, collection growth policy,
key lookup strategy and insertion order. A new library type expressible with
existing contracts must be consumable through its description without a
compiler branch for that type. Keep privileged bindings confined to their
authorized owners. A library declaration cannot grant itself intrinsic status.

## Canonical library interface

The machine-readable interface is the declaration header for Simple C++. Generate it from prepared declarations and their validated physical bindings. An installed consumer must be able to resolve, prepare, lower and link a supported use using only the verified package and its declared dependencies. Ordinary and shared exports require no implementation source. A source-based export includes its required specialization inputs in the package. Source and installed imports must give the same admission decisions and observable behavior.

Use one interface model for ordinary libraries and the SDK, including canonical type providers. SDK-private operations remain visible only to authorized consumers. The model separates the following information. A profile supplies the facts its supported declarations require, directly or through versioned references.

| Contract | Required information |
|---|---|
| Identity and compatibility | Module and package identity, interface format and ABI versions, target, required services, dependencies, provider fingerprints and matching artifact identities. |
| Source API | Visible names, signatures, parameter names and modes, type identities, generic binders and constraints, capability and trait requirements, result and observable effects. Include member contracts where the profile admits members. |
| Physical ABI | Qualified symbol, calling convention, ordered physical arguments and result, mapping from logical operands to physical projections, required descriptors, caller-provided storage and failure convention. |
| Representation and lifetime | Size and alignment where consumers provide storage, exposed layout where required, construction, copy, move, relocation, replacement, drop, borrowing and consumption rules. Identify trivial operations, required bindings, which operations may throw, when results become live and who cleans up each exit. Opaque handles need no published private layout. |

Preparation uses the source API. Lowering consumes the selected physical mapping. Both emitters must agree on symbol, argument order, ownership, failure and result activation. Generate internal C declarations and the C++ runtime facade from this same mapping. LLVM may call the physical entry directly. A C++ wrapper may provide typed conveniences and automatic lifetime management. Neither emitter may independently infer the ABI from a source type name. See [runtime bindings](runtime_public_headers.md#generated-runtime-bindings).

Check interface readability, source compatibility, target ABI compatibility and archive identity separately. Equal object dimensions alone do not prove compatibility. A change to a required operation, calling convention or lifetime rule must invalidate affected bindings even if the spelling and size are unchanged. Rebuild consumers of changed inline definitions. Relink callers when only the linked implementation changes.

## Export boundaries and v0.2 scope

An individual `export` publishes a Simple C++ declaration. The compiler-owned ABI uses the target C calling convention for the supported profiles. A symbol with C linkage alone grants no public foreign API. In particular, a shared generic entry can require compiler-supplied descriptors, result storage and cleanup knowledge.

An API intended for independent C callers requires a separate explicit foreign export decision and a generated C header. Publish only supported mappings, with documented ownership, release and [error conventions](native_abi.md#failure-boundaries). Never expose private SDK imports or infer foreign exports from ordinary visibility. A public C++ binding may wrap that interface.

The v0.2 target is a versioned machine-readable interface with a matching static archive, internal C declarations and generated C++ runtime bindings. The ordinary and descriptor-based profiles in this contract define the admitted source surface. These requirements do not introduce new export syntax or expand those profiles. Public foreign export syntax, general third-party C++ SDK generation, dynamic library distribution and a binary metadata encoding are deferred.

An optional optimization artifact such as LLVM bitcode may later accompany a package. Its absence or incompatibility must leave the declared implementation strategy usable with identical semantics. Validate it against the target, toolchain and matching implementation before use. Invalidate consumers that incorporated changed bodies. No supported use may depend on optional optimization bodies or inlining.

## Generic publication strategies

Choose one implementation strategy per generic declaration. A package may mix ordinary compiled exports and both generic strategies. Keep constraints, visibility, overload resolution, value semantics and observable behavior independent of this choice. A publisher may change strategy without a source change by the caller. Revalidate affected imports and rebuild affected calls when the physical binding changes.

- **Shared.** Prefer this strategy whenever the full declared domain can execute through a shared definition. Publish the compiled symbol and its descriptor requirements. A consumer supplies the required projections. No source body or specialization is required for correctness.
- **Source-based monomorphization.** Publish a reference to packaged Simple C++ source, its language flavor and the complete dependency closure needed to instantiate it. Include required private declarations under their original module identities and visibility. Parse, prepare, substitute and lower requested instances through the [ordinary generic pipeline](metaprogramming_contract.md#common-compilation-of-generic-declarations). No serialized compiler IR is required. Reject incomplete or unsupported packages before using them.

A local `#[Specialize]` marker requests physical instantiation in its source
module. It cannot change a shared export or replace a missing imported
descriptor. Carry ordered binder projections and Integer range obligations
through forwarding. A changed range can require revalidation even when the
machine signature and link symbol are unchanged.

Cache concrete instances by declaration, concrete arguments, relevant source and dependency identities, target and compiler configuration. Rebuild affected instances on body changes. A shared implementation-only change requires relinking and invalidation of any consumers that incorporated its body. A consumer must never silently fall back from a shared promise to a source requirement.

These are publication requirements. A reader that supports only the initial compiled profiles must reject an unsupported strategy. A generic declaration in the original descriptor profile retains its shared meaning.

## Package integrity and dependency pins

A versioned package manifest binds each distributed payload by relative identity and SHA-256 digest. Cover the interface, archives, required generic sources, generated headers and any supplied optimization artifacts. A release manifest also covers distributed executables. Compute the generation digest over the exact manifest bytes and keep the expected digest outside those bytes. An interface serving as the manifest is covered by this outer digest. Exclude circular self-references.

Pin the resolved package generations, including transitive dependencies, in the consuming project's dependency lockfile. Verify the manifest against the trusted pin and verify payloads before use, including before compiling packaged source. Reject missing required files, conflicting generations, unlisted implementation inputs and digest mismatches. A normal locked build cannot advance its own pins. Dependency resolution or an explicit update records new pins. Local source development retains ordinary incremental source tracking.

The package digest identifies a complete generation. Keep semantic, physical and implementation dependencies distinct for incremental invalidation. A digest match establishes integrity relative to a trusted pin. Authenticating the publisher requires a separate trust mechanism. Reserve detached publisher signatures over the manifest for a future profile. v0.2 does not require signatures.

## Descriptor-based free functions

An individual shared generic export publishes one independently callable shared definition, even without a local use. Its generated interface is the declaration header. Include the ordered type parameters and their effective constraints, value or borrow modes, type references, result and versioned physical demands needed by the consumer. Derive these from prepared declarations and transitive calls. Keep implementation bodies and private native privileges out of the interface. An imported declaration is a terminal participant in the same generic preparation and lowering graph as an authored declaration.

The first profile targets synchronous free functions over Element and Integer with required positional operands. Apply the [shared generic rules](metaprogramming_contract.md#shared-generic-implementations). The consumer owns concrete descriptors and result storage. Pass only needed projections in declaration order, followed by operand addresses and the destination. A descriptor slot is identified by its binder and projection, even when two slots have the same physical pointer type. Preserve checked conversion, evaluation order, independent value semantics, nonescaping borrows, result activation and cleanup on failure. No descriptor escapes the call in this profile.

A published Element promise covers every semantically eligible Element, including types unknown when the provider was built. Physical limitations cannot silently narrow that promise. Reject an unsupported algorithm at publication. Never require consumer specialization, provider source, a sample instantiation or optional inlining. Qualify generic symbols by owning module, including private shared helpers. Revalidate dependent calls and forwarders when requirements change. Generic records, exported methods and escaping callbacks remain separate work.

## Canonical type providers

The SDK selects one physical provider per canonical type for the complete target
and link closure. Namespace declarations, source aliases and application manifests
cannot replace it. A provider supplies representation and operations. Source
identity, conversions, capability admission and evaluation order remain common
to all consumers. Bind statically and preserve ordinary descriptor passing when
an algorithm requires it. Do not retain provider selection on a mutable type
singleton or store a provider pointer in each object.

The first binding is the native [string ABI](runtime_public_headers.md#string-storage-abi).
Validate the provider, public type binding, physical layout and lifetime contract
before publication. Consumers must reject incompatible provider contracts before
linking. Include the physical contract in incremental compatibility checks.
A change confined to implementation bytes with the same contract needs relinking,
without a new source identity. The current binding grants no public record exports
or additional native privileges.

## Isolated SDK string provider qualification

An SDK may qualify a private implementation of canonical string in an isolated
link closure. Its record and operation entries are internal to that SDK. They
grant no user export, new source type or access to native memory. Bind each
role to a prepared declaration with an exact signature. Callers must agree on
the target, storage, operation contract and required native support. Never link
incompatible implementations under the same canonical identity.

The bootstrap closure for byte storage must link without the canonical string
implementation. It may use native allocation, unwinding and static diagnostics
with bounded source information. An allocation failure unwinds without trying
to create a language string. Keep recoverable errors distinct from allocation
failure. Translate at a language boundary only when safe, without recursive
translation. Ordinary application exception behavior is unchanged.

## String services in a reduced SDK

The trusted publisher may extend the isolated physical services with the canonical string independently of collection and carrier publication. The selected generation binds exactly one verified string implementation and its compiler-facing ABI. A scalar-only generation remains valid and must diagnose missing text operations before linking. Select string availability, physical services and build identities from the same verified interface. Do not infer the string ABI from the presence of collection modules.

Prepare the private storage provider without depending on its own string service. Both provider backends must supply the same ten authored roles and ten physical bridges. Both application backends consume the selected prebuilt implementation without needing its source or legacy runtime. Keep application-specific C++ out of LLVM builds. Preserve bounded diagnostics during bootstrap, embedded zeros, byte ordering and bounds, expression ordering, independent copies, transfer and cleanup on failure. Public permissions and production selection stay unchanged.

## Installed canonical string qualification

A trusted SDK build may publish a private canonical provider without public exports. Only the SDK build owner can select this profile. An application manifest cannot grant this authority or import its private declarations. The ordinary library publisher prepares the provider against declarations and target facts before native implementation linkage. A provider cannot depend on the implementation it supplies. Bootstrap must work without the production runtime archive.

For isolated string qualification the provider owns a single terminated `buffer<byte,23,64>` at offset zero. The owner occupies the complete 24-byte consumer reservation at alignment 8 on qualified little-endian LP64 targets. The inline count includes any live terminator. The versioned storage profile and policy are part of the interface. Reject earlier heap-only generations even when their consumer reservation matches. Bind prepared read and mutation roles, native lifetime and literal bridges, internal C declarations, C++ facade and LLVM calls to the same checked physical contract. Record argument modes, failure, storage and activation duties. Private bootstrap failures use bounded static diagnostics and compatible native unwinding. One program selects exactly one definition for every required operation, including failure and cleanup support.

Install an immutable generation with its interface, headers, native support and archive. Verify the selected generation against a SHA-256 pin supplied separately by the trusted build configuration. Verify every consumed artifact before reuse. Reject missing or conflicting dependencies, incompatible target, storage, operation or failure conventions and stale generations. A changed implementation with the same interface requires relinking. Changes to declarations, layout or inline code invalidate affected consumers. A relocated consumer requires no provider source. Qualification remains isolated from production selection for testing. Production binds the same authored record through the generated
native API, with one definition per operation and one failure convention per
link closure. Changes to the provider implementation rebuild its library.
Changes to representation invalidate native dependents. Provider preparation
requires declarations and target facts only. Neither provider emission nor
bootstrap diagnostics may depend on the completed runtime archive.

Existing shared descriptor-based generic exports remain supported. Generic exports requiring monomorphization and other currently unsupported generic forms may remain at the design and experiment stage throughout v0.2. Preserve the two generic publication strategies above for broader support.

## Installed LLVM application and library builds

The v0.2 IR-only qualification target consumes a prebuilt SDK and declared
native artifacts. Application and Simple C++ library builds, including cold
qualification and incremental recovery, must not preprocess or compile C++
sources, generate C++ adapter units or depend on the full C++ application
emitter. Clang may compile LLVM IR and drive the native linker. The SDK
publisher owns native compilation, layout probes and C++ evaluation-order
qualification. A consumer validates target, ABI, artifact identities and
link inputs before reuse. An unsupported binding must be reported without
selecting another provider or backend.

Use prepared encoding and decoding decisions independently. Keep record
layout, field paths and construction policy with the defining program.
An opaque native cursor or encoder borrowed for a synchronous visit must
not escape. Preserve ordered effects, validation before root publication,
rollback of unpublished storage and final owner release. The qualification
target does not change ordinary backend selection or source permissions.

The independent consumer must also work without native implementation
sources in the compiler distribution. Published layout and operation facts
remain authoritative. Header staging and the C++ argument-order probe belong
to builds that actually compile C++. Validate LLVM driver and target facts
under a separate qualification identity. Apply the same restrictions to
source dependencies, archive creation, retained partitions and reused
objects. A cached C++ application object is not a qualified IR input.

An application-specific operation must be expressed by prepared program
data or LLVM instructions. A fixed service may instead use a verified
precompiled entry in its owning module. Preserve argument modes, fresh
versus live destinations, exceptional edges and selected providers. A
source location may carry program-relative data and a relocation base.
It must continue to resolve relative to the published executable.
Qualification failures must not silently reuse a different executable.

An installed service identifies a semantic operation and variant separately
from its ordered physical signature. Include receiver, argument and capture
transports, result delivery and failure convention where applicable. A change
to implementation spelling alone preserves that identity. The SDK pin still
covers implementation bytes. Reject incompatible or ambiguous entries.
The experimental SDK may require republication.

Installed IR builds may explicitly select a qualified threaded executor
with matching target and LLVM installation. Keep ordinary Clang as default.
Executor changes invalidate affected objects. Validate the selected jobs,
tools, dependencies and retained artifacts even on reuse. An unsupported
executor or module combination fails explicitly. Raw native source compilation
and native model exports remain outside this build mode.

Structural output consumes the selected provider's element representation
and traversal facts. Input additionally requires proven fresh construction,
transfer and rollback. Preserve existing source permissions independently
of which physical provider is selected.

## Shared collection record profile

An individual exported generic data struct may publish synchronous public
instance methods. The owner exports its public methods together. Private
storage participates in layout and cleanup without granting field access.
The initial profile covers fixed-layout value owners with zero-inline buffer
fields. A package supplies ordered constraints, member signatures, receiver
and operand modes, results, shared symbols and the physical projections needed
at each call. Include fixed int, bool and void results as well as binder
results. Validate every public operation without a sample consumer. Unsupported
shared implementations fail publication. Never reconstruct a provider body
or instantiate a concrete algorithm in a client.

Derive the owner's Element evidence from its children, including independent
copy, replacement, relocation, exceptional rollback and destruction. A nested
owner may outlive its creating call. No borrowed descriptor pointer escapes.
Source dependencies and installed packages must resolve the same declarations
and one compatible runtime closure. No dependency receives private SDK access.

### Static collection contracts

Explicit adoption with `implements` on a data struct binds trusted capability
descriptions to compatible public instance methods. Check visibility, argument
and result types, modes and receiver permissions before use. This is static
conformance. It introduces no interface object, implicit boxing or virtual
dispatch. Ordinary class interfaces retain their existing rules.

- `Collection<V>` combines counting and value traversal.
- `List<V>` adds integer positional reads and indexed traversal.
- `Map<V,K>` adds keyed reads, key presence, lookup and keyed traversal.
  The implementation chooses key requirements and traversal order. A hash
  implementation may require HashKey. Key equivalence is independent of
  ordinary equality.
- Append, replacement of an existing entry and insertion or replacement
  are independent promises. A writable receiver remains necessary for each
  mutation. No promise of writable iteration follows from readable traversal.

List and Map imply Collection and keyed iteration. Collection implies
counting and value iteration. Keyed iteration implies value iteration.
These facts can be queried from the same semantic mask as Element. A
collection role retains its parameter bindings and validated methods.
The mask alone cannot authorize a write or publish an unavailable method.

Select operations during ordinary preparation. Evaluate receiver, key and
value once in source order. Secure aliased inputs before mutation. Preserve
checked bounds, missing-key semantics, independent copies, traversal lifetime
and rollback of incomplete insertion. A failed operation cannot expose a
partially initialized entry. Public syntax invokes the same implementation
as the corresponding explicit call. An implementation name alone grants no
syntax. These rules extend the initial free-function publication profile.

#### Initial method bindings

The first PHS profile uses the following fixed member names. Parameter type
letters refer to the arguments of the adopted capability, in written order.
A key type parameter used for hashing must declare the HashKey constraint.
Declarations use the existing placement of `where` before `implements`.

| Adoption | Required member signatures | Source operations |
|---|---|---|
| `Collection<V>` | `size():int`, `value_at(int):V` | `count`, `empty`, value traversal |
| `List<V>` | `size():int`, `at(int):V` | Collection observations, positional reads and traversal with an optional integer index |
| `Map<V,K>` | `size():int`, `at(K):V`, `has(K):bool`, `key_at(int):K`, `value_at(int):V` | Collection observations, checked keyed reads, `isset` and traversal with an optional key |
| `Appendable<V>` | `append(V):void` | `$items[] = $value` |
| `IndexReplaceable<V,K>` | `replace(K,V):void` | Checked replacement of an existing slot |
| `IndexInsertable<V,K>` | `put(K,V):void` | Insert or replace through keyed assignment |

If a provider offers both write modes, ordinary indexed assignment selects
insert or replace. A checked replacement remains separately callable.
The observational methods of an exported collection cannot require a
writable receiver. Propagate that requirement through sibling calls. A
presence test uses the key policy without constructing a missing value.
The internal intrinsic `__scpp_key_equal` requires two operands of the same
HashKey binder. It does not grant ordinary equality to the binder.

The first traversal profile requires a named local or parameter in a
synchronous PHS body and a fresh value binding. Capture the initial count
and check live size before each visit. Growth cannot extend this traversal.
A copied key and value stay live through the iteration body and unwind
through ordinary cleanup.

The initial exported storage profile uses compact zero-inline buffers with
32-bit counters, one 16-byte header per field on the qualified LP64 target.
An incompatible storage convention must fail before calling the provider.

### Physical range callback agreement

Providers and consumers use the same [range callback contract](buffer_storage.md#composed-range-lifetime).
The context-first convention replaces the former convention directly. Rebuild
affected archives, generated bindings, native support and cached objects
together. Equal header sizes do not establish callback compatibility. There
is no compatibility mode for previous development builds. A shared client
may supply composed immutable layout data without specializing provider code.

### Client-defined record elements

An installed collection method receives the same descriptor projections for
a [composed record element](buffer_storage.md#composed-record-elements) as a
source call. The consumer owns the physical field descriptions. These may
include fields with wide counters or inline storage even when the provider
itself stores elements in a compact buffer. Keep the provider independent of
the names, number and organization of consumer record types.

### Authored collections trial

The explicitly imported collections library publishes two ordinary generic
records. It uses the existing PHS bindings above. Standard vector and hash
names, loading and interoperability remain unchanged. The compact field
description records either a declared element binder or the closed canonical
int element. A closed field requires no caller-supplied type argument.
Reject invalid field kinds, binder references and inconsistent projections
before use. Keep the same field order and lifetime evidence across providers
and clients.

- `RuntimeVector<T>` adopts List, Appendable and IndexReplaceable. It adds
  `capacity():int`, `has(int):bool`, `reserve(int):void`, `clear():void`,
  `resize(int,T):void` and `remove(int):bool`. Clear and ordered removal
  retain capacity. Invalid positions yield false for has and remove. Failed
  resize destroys any newly acquired suffix and restores the former size.
  Fill is explicit. Apply the [vector bounds rules](vector_slice.md).
- `RuntimeHash<V,K>` adopts Map and IndexInsertable with K constrained by
  HashKey. It adds `reserve(int):void`, `remove(K):bool` and `clear():void`.
  Preserve [hash reserve limits](hash_slice.md), key identity and insertion
  order. Missing reads fail, missing removal returns false and presence
  tests include stored nulls. Replacement retains position. This trial uses
  dense traversal positions. Erase releases the entry immediately, shifts
  survivors in order and repairs or rebuilds the private index without fallible acquisition.
  Reinsertion goes last. Clear releases the storage. The existing native
  hash retains its separate physical hole contract.

The standard SDK may scan 32 packed control bytes at once. Only a trusted
provider may request the checked group read. The entire group must lie in
the initialized prefix. Fingerprints filter candidates and never establish
key identity. Internal position encoding stays private to one SDK generation.

The compiler's internal `__scpp_key_hash` projects a nonnegative integer
from the same HashKey policy as key equivalence. Equivalent keys must hash
alike. A matching hash still requires equivalence. Neither operation exposes
a public stable hash value. No entry becomes visible before all acquisitions
succeed. Reserve may increase physical capacity on failure without changing
membership or traversal order.

### Standard collection binding in a collections SDK

An SDK can supply the canonical vector and hash families through one pinned
collections package. The SDK names the provider declarations and selects
compact32 buffer storage. Select this convention before cache lookup for
the whole build. Applications require no provider imports or environment
switches. SDK construction starts with the independent boot and string
closure, then builds the ordinary collections provider without self-import.
Existing SDKs without these bindings retain their current profile.

### Standard runtime selection for the v0.2 preview

The standard application and library build uses one authored string and
collections generation selected by trusted build configuration. The SDK
producer publishes the generation before application compilation. The host
supplies its pin independently of the consumer and of the publisher's mutable
inspection pointer. No source import, environment switch or user-supplied
pin is necessary. A missing, incomplete or incompatible standard generation
is a build error. Never retry with native collections or another emitter.

The SDK producer uses an explicit bootstrap configuration. Checkout-native
reference builds, the translated native frontend and implementation-specific
proofs are development configurations. They cannot change selection for
ordinary consumers. Ordinary application and library
builds select independent LLVM when the emitter is omitted. Preserve explicit
C++ reference selection. Resolve the backend once for all participants in a
build, including retained sessions. Keep backend outputs distinct and reject
stale selections before publishing an executable. A failed build never
changes the selected backend.

Independent LLVM builds may consume precompiled native runtime support.
They must require no application C++ translation units, headers or C++
compiler probes, even on a cold build. Lower application data, including
constant tables and argument packs, through the ordinary physical contracts.
Preserve checked indexing, evaluation order and lifetime. Synchronous packs
may use call-local storage. Retained bindings must refer to the original live
slots for their full permitted lifetime. Diagnose unavailable operations
without retrying through another emitter or generating native adapters.

Resolve the same provider before analysis, cache lookup and lowering for a
project, its retained session and its source library dependencies. Verify
installed dependencies against that selection. Preserve explicit module
grants. A provider change invalidates incompatible retained state and
artifacts. An implementation-only change requires relinking at minimum.
Rollback selects a complete previously qualified configuration explicitly.
Never reuse incompatible outputs after rollback or failed validation.

### Collection package validation

Validate the package, its target, required value ABI, ordered binders,
collection roles, physical fields, operations and archives before use.
The standard declarations are available to dependent library and application
compilations. Reuse an identical explicit dependency. Reject competing
providers, missing evidence and incompatible storage. A private implementation
name is visible only through its ordinary explicit import. It then denotes
the same applied type as the standard spelling. Never infer standard identity
from implementing a role. Keep selection local to the compilation and track
semantic and physical changes in incremental reuse.

Resolve explicit and qualified types, nested arguments and generic substitution
through ordinary declaration binding. Preserve Element and HashKey checks,
empty initialization, independent copies, owned delivery, checked reads,
append and ordinary stores. No missing operation or unsupported physical
argument may silently select a concrete native collection. The initial SDK
qualifies this subset before the distribution switch. The remaining standard
surface stays governed by the vector, hash and traversal contracts.

Native functions keep their existing source names, visibility and operand
order. Collection results activate caller storage only on success. A synchronous
borrow cannot retain storage. Use explicit boundary bindings for CLI argument
delivery and string joining. Never reinterpret native containers as applied
records. Test both producer and consumer backends without provider sources.

### Standard collection operations

A standard binding preserves the published source operations of its family and
flavor. A provider export alone grants no extra source method on the standard
spelling. Explicitly imported record names retain their declared interface.
Compiler-selected role calls can use internal methods. Preserve the visibility
of free functions and use the selected declaration for inferred results too.

A compact indexed provider may publish `fresh_append` on its validated values
projection. With spare capacity it promises that constructing the next value
and then advancing the live count has exactly the effects of ordinary append.
This permission is optional. It grants no source access to inactive storage.
Only a fresh, disjoint owned result with stable inputs may use that destination.
A failed producer leaves the live prefix unchanged. A full owner or missing
proof takes ordinary append, including its argument evaluation before growth.

Construct populated literals in a fresh guarded destination. Apply contextual
element and key conversions, preserving source evaluation order, duplicate key
semantics and rollback. Infer vector_filled from the fill value and evaluate it
once even for a zero count. Both vector compact forms use the storage floor
contract in [buffer storage](buffer_storage.md).

A standard Map distinguishes key existence from PHP value presence. Inspect a
key once per observation. Retain the selected owner, never carry an interior
position across user mutation, and copy a value only for owned delivery.
A stored null is a key hit but fails isset and selects a lazy coalescing
fallback. Preserve present zero, false and empty strings. A copy failure
propagates. It cannot become a miss. Preserve published optional and shared
lookup result types. Integer-key append on hash with canonical int keys
evaluates the value once then uses the [live maximum rule](hash_slice.md#append-and-ordering).
No other Map inherits append. Preserve standard failure categories and
canonical source diagnostics across both backends.

### Scoped collection storage

An installed provider may grant internal ElementAccess by publishing a
validated projection to initialized value storage. The projection identifies
the private buffer field, its element binder and the checked position rule.
List uses a checked integer index. Map resolves a saved key through the
provider's position operation and checks for a miss before projecting.
Validate the field, binder, role and method contracts at publication and load.
No source access to private fields or general element references follows.

IndexReplaceable guarantees checked existing-slot replacement. IndexInsertable
permits insertion or replacement. The standard Map supplies both. A compound
write must never insert. Use the evaluation and failure rules of
[array semantics](array_semantics.md#indexed-compound-updates), including
reselecting by the saved key after RHS effects. A nested destination saves
the root and evaluated selectors, never an address across invalidating effects.
Preserve existing conditional-store permissions and lazy fallback evaluation.

ElementAccess and WritableIteration are independent of replacement. The
standard List and Map providers opt into both. Preserve the existing
[traversal rules](collection_traversal.md), including source flavor,
destination, alias and suspension restrictions. The initial named traversal
profile above remains the default for other authored collections. Neither
internal observation is a new public generic constraint.

## Optional optimizer visibility

The library publisher may select small implementation bodies explicitly in
provider metadata. Publish information derived from the actual implementation
and its dependencies, including private constants and failure edges. Both native
and authored implementations use the same physical contract. The callable ABI
entry remains available even if no body participates. The optimizer decides
whether to inline. No source keyword, whole-program optimization or particular
execution worker is required.

Bind optional artifacts to the target, compatible toolchain, storage profile
and package generation. Check artifact integrity before consumption. Missing
optional information uses the ordinary linked entry. Reject corrupt pinned
publications. Expose only selected direct dependencies of a compilation unit.
Track the bodies and dependencies actually supplied to optimization when
reusing emitted code and objects. Relink archive changes even if the body
selection is unchanged. An implementation body grants no source visibility,
privileges or stronger assumptions about effects.

### String collection producers

An installed collections SDK may supply split and CSV through its pinned
operation bindings. Preserve the original language signatures, defaults,
flavor-specific limits, written evaluation order and failure categories.
Pass normalized arguments only after evaluation. Construct the standard
collection in fresh caller storage and publish ownership only on success.
Neither byte views nor native container representations cross the source
boundary. The production runtime remains independently selectable during
qualification.

### Boxed Element arguments

Shared Element and Copyable bodies receive the existing physical descriptor
for each [published boxed family](boxed_slice.md#managed-element-composition).
Qualify each operation from the target layout and provider lifetime evidence.
Keep descriptors external to values. Argument forwarding preserves the
association with each binder through reordering and record projection.
A provider-specific storage operation does not require a separate algorithm
body. Preserve the declared constraint when it replaces implicit Element.

## Fixed runtime operations in installed builds

Runtime publication owns application-independent operations selected by the
installed provider profile. The implementation may use Simple C++ or native
code. Qualify the target signature, storage and alignment, input borrowing,
fresh construction versus live replacement, cleanup and failure behavior
before substituting a published operation. Bind each operation or descriptor
to its providing archive through the existing pinned interface. Reject a
missing or incompatible promised operation. Do not repair it by compiling a
private copy in the application.

A descriptor for an application record can refer to published child operations.
Its offsets, active alternatives, live guards, rollback and authored behavior
remain the responsibility of ordinary preparation and lowering. A published
physical operation grants no new source permission. Preserve private native
import restrictions and ordinary library export restrictions. A separately
compiled library must carry its required link dependencies for either consumer
backend, including when it exports only scalar signatures.


### Trusted text failure and write-back boundary

A trusted SDK unit may supply a computed diagnostic through a private, synchronous failure operation. Preserve byte length, native exception identity and cleanup. Ordinary source cannot authorize this operation. Preserve existing repeat limits, failure categories and validation order across direct output and value contexts. Replacement functions publish an optional writable count only after successful result construction, including zero for an empty search. Failure before completion preserves the previous count. Source spellings sharing a role and policy may share the same validated export mapping. Conflicting mappings are invalid.

## Numeric formatting inputs

Ordinary exports may accept float64 by value through the established
binary64 word transport, preserving all bits. This adds no reference or
result mode. Select each numeric formatting provider by its original
overload and supplied arity. Preserve boxed selection, checked carrier
extraction, evaluation order, diagnostics and older profiles. Trusted
authored formatting may use [native byte projections](native_abi.md#synchronous-byte-projections).

## Authored builder storage and calls

The SDK binds the two [builder identities](string_slice.md#text-builders)
to private authored record layouts. Text owns a heap-only byte buffer with
64-bit counters. Parts owns a heap-only string buffer with 64-bit counters
followed by a signed 64-bit cached byte length. On the 64-bit target the
records occupy 24 and 32 bytes respectively with alignment eight. Rebuild
the SDK and dependent objects for this change from one-word handles.
Validate the physical contract before binding. Reject incompatible packages.

Use ordinary composed lifetime operations and the same descriptor for
fields, generic storage and calls. Creation delivers fresh storage. Queries
borrow synchronously and mutation requires an exact writable slot. The
private fields grant no source access. Retain the published free functions,
Stringable snapshots and existing source restrictions. Publish the cached
length only after a successful part insertion. Failed snapshot construction
leaves the builder intact, including on take. Shared scalar formatting
determines the bytes appended by both builders.

## Runtime 2 independent LLVM target

The experimental runtime_2 target compiles ordinary source modules and scalar
libraries with the same preparation, lowering and lifetime planning as other
targets. Select one renderer before emission. Unsupported instructions,
services or signatures must fail explicitly. Never fall back to a reference
renderer or generate C++ adapters. The production SDK selection is unchanged.

Compiler-owned fundamental type and operation metadata and target facts must
suffice without an installed runtime. Neither legacy runtime tree nor its
archives, headers or prebuilt SDK publications are required. Derive library
exports from authored declarations and validate provider identities on reuse.
Keep renderer, target, external contracts and inputs in incremental identities.
Reject incompatible artifacts before linking. No C++ runtime implementation,
including generated code and imported C++ helper bodies, is approved for this target.

A synchronous Runtime 2 ordinary export may return `result<string>` using
the [tagged result transport](native_abi.md#runtime-2-synchronous-returns-r2-2).
The row records the canonical result as `result<string>` with
`ordinary-v2` inside the verified Runtime 2 package. Ordinary input modes
and whole-result restrictions still apply. The readonly text input borrows
the canonical string for the call. The producer and consumer use the same
fresh text output and tag, including the owned exact-root failure. Verify
the target, canonical value ABI and service requirements before importing
the signature.

A synchronous Runtime 2 ordinary export may return `result<int>` through
the [tagged result transport](native_abi.md#runtime-2-synchronous-returns-r2-2).
Its verified package row records `result<int64>` and `ordinary-v2`.
The producer and the importer use the same direct result pair and distinguish
an ordinary failed result from propagation before delivery. Whole-result
input modes remain unavailable.

A synchronous Runtime 2 ordinary export may return the compiler-installed
`vector<string>` or borrow it as a readonly parameter. Preserve its compact
16-byte owner and deliver a return into fresh caller storage through the tagged
return convention. The archive uses the ordinary collection rows and records
the trusted source-provider generation in `requires.collections`. The
generation binds the installed vector and hash sources, the canonical collection
binding profile and the target ABI. A caller verifies this exact generation
before preparation and resolves the row against its authorized collection
application. Collection-free public rows do not require a collection generation.

The initial scope is synchronous scalar code on Linux x86-64. Preserve the
ordinary signed word and floating bit transports, checked conversions,
evaluation order and control flow. A computed process exit must fit signed
32-bit int. The bootstrap may report a static diagnostic and terminate with
status 1 only for unhandled failures with no outstanding cleanup. Reject
handlers and managed lifetimes until a failure transport is qualified.

### Runtime 2 architecture checklist

These requirements govern `runtime_2` and `emit_llvm_2`. They take precedence for this target over earlier migration permissions for native providers. They describe the architecture as coverage expands. They grant no new source permissions and make no claim of current feature parity.

1. **C++ independence.** Require no C++ frontend, generated C++ units, C++ standard library, C++ exception machinery or C++-derived helper bodies. Require explicit agreement on each exception, its origin and scope. None is approved. [System C ABI services](native_abi.md#runtime-2-physical-services) remain available.
2. **LLVM first.** Qualify the LLVM target directly for applications and libraries. Source flavor does not select a backend.
3. **One compiler pipeline.** Use ordinary preparation, common lowering and lifetime planning for applications, libraries, runtime code and generic bodies. Trusted runtime permissions change which operations are available.
4. **Compiler-owned types.** The compiler owns fundamental types and the semantics of `shared<T>`, `unique<T>`, `weak<T>`, `value<T>`, `nullable<T>` and the `result*` family. Generic syntax for these constructors does not require authored generic instantiation. Preserve the [carrier rules](type_use_modifiers.md#carrier-capability-responsibilities).
5. **Composable layouts.** Derive size, alignment, state, payload placement and required lifetime operations recursively through one physical layout service. Keep concrete type identity, physical layout and executable implementation distinct.
6. **Capability-driven operations.** Use prepared permissions and effects. Derive initialization, copy, move, relocation, replacement, reset, destruction, rollback and ownership transfer where supported. Delegate payload operations only after satisfying the enclosing contract.
7. **No handwritten combinations.** Adding an eligible composition must not require a new type-pair dispatch case or an implementation named for that nesting. Concrete structural layouts and ABI declarations are allowed.
8. **Authored algorithms.** Implement runtime algorithms in Simple C++. This includes canonical string behavior, builders, vector growth, hash probing and traversal policy.
9. **Safe physical storage.** Keep `buffer<T>` and `sparse_buffer<T>` as checked intrinsics. Preserve bounds, initialized ranges or slot liveness, alias safety, publication order and rollback.
10. **External ABI.** Trusted metadata describes external operations, target facts, signatures, permissions, lifetimes and error conventions. Do not expose private symbols to user code.
11. **Derived interfaces.** Authored source owns authored functionality. Generate installed interfaces from prepared explicit exports and their validated physical contracts. Do not duplicate authored declarations by hand.
12. **Shared generics.** Share eligible generic implementations using descriptors for runtime physical information. Keep descriptors outside individual values where the call or enclosing context supplies them. A known layout alone does not require specialization.
13. **Failure and cleanup.** Preserve ordered effects, reverse cleanup of live values, partial construction rollback, transfer exclusions and nonthrowing destructor boundaries. Propagate recoverable failures to the responsible boundary. Preserve the distinction between runtime failures, thrown language exceptions and ordinary result values.
14. **Independent bootstrap.** Start from compiler-owned fundamentals and qualified target facts without either legacy runtime, an installed SDK or copied generated catalogs.
15. **Separate and incremental builds.** Validate physical ABI, services and artifact identity across compilation units and packages. Invalidate affected consumers, retain unaffected work and preserve the last successful publication on failure.
16. **Optimization freedom.** Permit proven local representation changes, inlining and later specialization while preserving semantic identity, observable behavior and every published ABI. Correctness must hold without optimization.
17. **Explicit unsupported cases.** Diagnose the missing operation or capability with source context before linking. Never retry through a legacy renderer, implicit SDK or placeholder implementation.
18. **Reference preservation.** Keep previous runtimes and emitters available for behavioral comparison during development. Their presence must have no effect on a Runtime 2 build.

### Representation and ownership operations

Metadata defines physical policies, target facts and primitive contracts. Canonical types retain semantic identity. Preparation selects permissions, conversions, evaluation order and ownership effects. Common lowering queries the shared layout service before planning storage, projections, transfers and cleanup. Emission materializes that plan. It must not infer ownership semantics from a concrete LLVM type or independently recalculate offsets.

For example, lowering requests a retain, release, weak observation, lock or disposal at the required point. A validated implementation can emit instructions inline, call a shared LLVM routine or call authored Simple C++ support. The choice must preserve aliasing, final release, reentrancy, confinement, failure behavior and publication order. The compiler owns the obligation independently of which implementation performs it. Apply the same separation to other physical services. No particular control block, weak pool, inline threshold or runtime descriptor per value is mandated.

### Runtime 2 canonical string qualification

The trusted publisher compiles a private authored provider against dense byte storage without importing canonical text. Validate one offset-zero wide buffer of 23 inline unsigned bytes, 24 bytes total and alignment eight. Derive role signatures from prepared declarations and bind only validated roles. A project cannot publish or override these compiler-private roles. Keep scalar-only compilation independent. Reject missing text services and incompatible packages before linking. Record the text contract in consuming interfaces and track implementation dependencies separately for relinking.

The public type remains string. Empty storage has zero live slots. Nonempty storage has one live trailing zero outside the logical byte range. Preserve embedded zeros and unsigned byte ordering. The authored provider controls logical bounds, growth, comparison and mutation. Use ordinary cleanup, transfer and return planning. Give snapshots independent contents and keep borrowed storage stable through the call. Construct fresh indirect results before publication and never release uninitialized storage. Check source and destination aliases before invalidation.

The provider may signal catalogued built-in failures without constructing text. Only trusted provider bindings may invoke this operation. Immutable literal ranges carry a proven address and byte length for synchronous consumption. They grant no writable address, ownership or general pointer access. Output respects explicit lengths and handles partial writes. These permissions do not authorize general exception construction or new user intrinsics.
