# Authored libraries

Doc Status: normative

An authored module declares `"kind":"library"` in module.json. It owns sources and explicit dependencies, has no application entry and performs no top-level execution or global initialization. A dependency can supply source or a matched installed interface and static archive. Resolve the same public declarations for both. Existing applications retain their entry, runtime and within-module lookup.

A top-level declaration belongs to its module. Only an individual declaration prefixed by `export` is published to direct dependents. For example, PHP flavor admits `export function plusone(int $x): int { return helper($x); }`. A helper without the modifier remains accessible across files of its module. A namespace, import, alias or dependency edge cannot re-export declarations. Reject ambiguous identities, exports of internal signature types, export blocks and namespace exports. Public members require a visible owner and retain their own visibility. Keep exports even without a local caller. The manifest contains no export list.

The initial binary profile publishes ordinary synchronous free functions with fixed required by-value int parameters and int result. Preserve parameter names and order. Unsupported exports must be diagnosed. Types, generics, defaults, references, asynchronous operations, callbacks, public managed layouts and a general cross-provider exception protocol are deferred. Keep the existing target's checked failures and unwind behavior. Code relying on a different target or exception ABI is unsupported.

Generate a versioned public declaration interface from prepared declarations. Bind it to the target, physical call convention, module-qualified symbols, link requirements and matching archive. On the initial LP64 target each published word is a signed 64-bit integer with the platform C calling convention. This is a compiler-owned ABI. Do not expose implementation source, internal callables or native privileges. Internal symbol identities must not collide across providers. Resolve private native bindings only in their authorized SDK units under the [native contract](native_abi.md).

Publish complete generations. Reject missing, stale or incompatible artifacts before use. Preserve the last successful publication after a failed build. Semantic changes invalidate affected uses, physical changes invalidate callers, and artifact changes require relinking even when the public interface is unchanged.

Each installed package identifies its complete static dependency closure. A final link must select one generation per module, including private dependencies. Reject conflicting selections before linking. Consumers may distribute the selected generation without provider work directories. Integrity checks assume a trusted native package producer.
