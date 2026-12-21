# Authored libraries

Doc Status: normative

An authored module declares `"kind":"library"` in module.json. It owns sources and explicit dependencies, has no application entry and performs no top-level execution or global initialization. A dependency can supply source or a matched installed interface and static archive. Resolve the same public declarations for both. Existing applications retain their entry, runtime and within-module lookup.

A top-level declaration belongs to its module. Only an individual declaration prefixed by `export` is published to direct dependents. For example, PHP flavor admits `export function plusone(int $x): int { return helper($x); }`. A helper without the modifier remains accessible across files of its module. A namespace, import, alias or dependency edge cannot re-export declarations. Reject ambiguous identities, exports of internal signature types, export blocks and namespace exports. Public members require a visible owner and retain their own visibility. Keep exports even without a local caller. The manifest contains no export list.

The initial binary profile publishes ordinary synchronous free functions with fixed required by-value int parameters and int result. Preserve parameter names and order. Unsupported exports must be diagnosed. Types, defaults, references, asynchronous operations, callbacks, public managed layouts and a general cross-provider exception protocol are deferred. Keep the existing target's checked failures and unwind behavior. Code relying on a different target or exception ABI is unsupported.

Generate a versioned public declaration interface from prepared declarations. Bind it to the target, physical call convention, module-qualified symbols, link requirements and matching archive. On the initial LP64 target each published word is a signed 64-bit integer with the platform C calling convention. This is a compiler-owned ABI. Do not expose implementation source, internal callables or native privileges. Internal symbol identities must not collide across providers. Resolve private native bindings only in their authorized SDK units under the [native contract](native_abi.md).

Publish complete generations. Reject missing, stale or incompatible artifacts before use. Preserve the last successful publication after a failed build. Semantic changes invalidate affected uses, physical changes invalidate callers, and artifact changes require relinking even when the public interface is unchanged.

Each installed package identifies its complete static dependency closure. A final link must select one generation per module, including private dependencies. Reject conflicting selections before linking. Consumers may distribute the selected generation without provider work directories. Integrity checks assume a trusted native package producer.

## Descriptor-based free functions

An individual generic export publishes one independently callable shared definition, even without a local use. Its generated interface is the declaration header. Include the ordered type parameters and their effective constraints, value or borrow modes, type references, result and versioned physical demands needed by the consumer. Derive these from prepared declarations and transitive calls. Keep implementation bodies and private native privileges out of the interface. An imported declaration is a terminal participant in the same generic preparation and lowering graph as an authored declaration.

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
