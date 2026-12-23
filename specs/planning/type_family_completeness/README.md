# Phase 4 — Type-family completeness and application-type knowledge

Doc Status: planning

See the [Goal T results](results.md) and [T-C1 and T-C2 consolidation measurements](consolidation_results.md) for the current evidence.

Original plan — run [Goal T](goal_t.md) after [K-C](../boxed_values/goal_kc.md) and review its results before [LLVM consumer independence](../v0.2_release/llvm_application_build.md). The principal gap is composing an enclosing value's physical operations from its children. The principal migration cost is repeated representation selection in shared lowering.

## Evidence and limits

The audit observed the working tree during K-A, between HEADs `0c822dcc9` and `9207ed983`, including uncommitted compiler and generated changes. The test commit alone cannot reproduce those changes. Refresh the baseline after K-C. These were local in-memory PHP 8.5 standalone preparation, lowering and LLVM text probes. No linking, execution, sanitizer, installed SDK or incremental qualification was performed here.

Keep three questions separate under the [Element contract](../../metaprogramming_contract.md#L152). Does the type meet the semantic requirements? Can the caller supply the physical operations required for this use? Does the selected provider publish the requested application? A missing specialization alone establishes no source prohibition.

## Value and range probes

With compact storage selected, prepare a function receiving each concrete type and returning `duplicate($arg)` through `function duplicate<T>(T $x): T { return $x; }`. Separately grow a local `buffer<T>` to one slot, call `construct_next($arg)` and return `read_initialized(0)`. Inspect the emitted helper signature and adapter requests. Repeat under the installed provider in T1.

| Types tested separately | Generic copy | Buffer operation |
|---|---|---|
| Plain struct, int/string struct, class, value class, shared and weak struct handles | Shared | Emitted |
| Nullable int, nullable string, nullable int/string struct, integer enum | Shared | Emitted |
| Struct with a public authored destructor and one integer field, buffer of int, float, bool | Shared | Emitted |
| Both text builders | Shared | Emitted with C++ adapters |
| Mixed and dynamic | Shared | Emitted in the K-A worktree |
| Scalar payload enum, struct holding a text builder, Exception and nullable Exception | Shared | Layout unavailable |
| Native vector of int and hash of int keyed by string | Shared | Standalone layout unavailable |
| Owned function returning int | Shared | Nested function type rejected during formation |
| Unique struct owner | Element denied | Correct denial |
| Nullable integer-backed enum | Element denied | Investigate missing evidence |

Of 26 cases, 24 emitted the shared descriptor signature `@scpp_g_dup(ptr %d0, ptr %p0, ptr %out)` in independent probes. Seventeen buffer probes emitted. This does not count implementations in a combined linked program. All 19 native storage entries in the active generated registry reported copy, Element, addressable value and range support. Optional profiles need separate sampling.

### Findings for Goal T

- [Record qualification](../../../compiler/04_analyze/prepare/element_provider.php#L87) excludes native fields categorically. A builder has a range provider while a struct holding it fails. Compose from qualified field operations and retain confinement, partial cleanup and final release.
- [Enum evidence](../../../compiler/types/enum.php#L71) and [optional storage](../../../compiler/types/carrier.php#L484) diverge. Preserve nominal identity for an optional enum. For payload enums operate on the active alternative only. The sample covered an empty case and a case with one integer.
- [Exception](../../../compiler/types/exception.php) has managed value transport. Verify derived identity, optional absence and safe range lifetime independently.
- [Owned callable](../../../compiler/types/callback.php#L183) passed the physical range query. The nested spelling `buffer<function<int()>>` failed with `Type does not accept arguments: function`. Trace resolution before extending storage. Keep borrowed environments scoped.
- Compare native collections with the installed authored SDK. The standalone rejection does not invalidate previous installed nesting results.

## Application-type knowledge

Apply the [compiler knowledge contract](../../authored_libraries.md#compiler-knowledge-and-type-descriptions). Preserve nominal identity, literal roles, visibility, diagnostic names and ABI bindings. A new provider with existing capabilities and physical strategies should need no new handwritten operational branch. Trace the decision from its authority to its consumers, including generated code. A helper hiding the same whitelist still owns that policy.

The survey counted PHP lines matching `\btype_\w+::instance\(` or `instanceof type_\w+` once per line. The subset uses the same patterns with `type_vector_` or `type_hash_` prefixes. Regenerate the same profile before comparing counts.

| Directory under compiler unless specified | Matching lines | Vector/hash subset |
|---|---:|---:|
| 01_prepare_inputs, 02_tokenize, compiler coordination | 0 | 0 |
| 03_parse including AST | 17 | 0 |
| types | 119 | 11 |
| 04_analyze | 183 | 4 |
| 05_backend/lowering | 561 | 100 |
| 05_backend/emit_cpp | 14 | 3 |
| 05_backend/emit_llvm | 0 | 0 |
| host | 5 | 1 |
| Handwritten subtotal | 899 | 119 |
| tools/api_generator/php at repository root | 21 | 1 |
| generated | 1,269 | 189 |

Counts include necessary lookups and omit direct name comparisons, family base classes and representation strings. LLVM still switches on storage labels. Classify each policy as necessary identity, physical fact, implementation binding, missing capability, repeated decision, combination list, obsolete route or unresolved. Count actual removed decisions separately.

| Stage | Follow-up |
|---|---|
| Parsing, symbols and resolution | Retain declaration identity and dependency watches. Review computed member recognition and [optional collection formation](../../../compiler/types/resolution.php#L328). |
| Definitions, metadata, operators and conversions | Reuse K-B and K-C findings. Trace [generic equality](../../../compiler/04_analyze/prepare/generics.php#L389) and table policy back to capabilities. Separate legitimate generated registrations from repeated operand-pair policy. |
| Storage, lifetime and generic forwarding | Complete child composition in T. Verify active state, managed records, descriptor order, field projection and delivery into inactive storage. |
| Calls and lowering | [Argument transport](../../../compiler/05_backend/lowering/calls.php#L99) and [return transport](../../../compiler/05_backend/lowering/scalar_ir.php#L555) rediscover physical representations. Review [hash layout lists](../../../compiler/05_backend/lowering/declarations.php#L87) against actual provider reachability before retirement. |
| Control flow, traversal and suspension | Include captures, abandonment, exceptions, worker joins and [generator construction](../../../compiler/05_backend/emit_llvm/generators.php#L402). Preserve borrowing and thread confinement. |
| LLVM, ABI and reference C++ | Separate precompiled provider operations from application-defined walks, callbacks and layouts. Keep explicit C++ comparison available. Check library publication independently. |
| Incremental compilation | Rebind changed provider facts, fields, defaults, signatures and layout dependencies. Compare recovery with fresh builds, including deleted declarations and stale SDK pins. |

Also track null, void and never in their own language roles, result consumption, fixed arrays and borrowed segments, unions and intersections, interfaces, constant tables, weak-key collections, position indexes, imported authored records, callback views, tasks and cursors. No general Element promise follows for these categories.

## LLVM migration baseline

Of 31 independent standalone PHP-flavor probes, 24 requested no LLVM adapter parts. Controls included integer arithmetic, byte conversion, append, nullable int, integer result, enums, fixed array, vector, hash, buffer, records, owners, interface dispatch, callable, exception, generator, async, segment and generic identity. The other seven requested the following parts, assembled independently.

| Operation | Symbols | C++ bytes |
|---|---:|---:|
| Float addition and output | 2 | 872 |
| String trim | 1 | 304 |
| String result construction and extraction | 1 | 283 |
| Structural record dump | 1 | 935 |
| Mixed arithmetic and output | 2 | 1,314 |
| Dynamic named write and read | 1 | 571 |
| Default construction of both builders | 2 | 2,226 |
| Sum across probes | 10 | 6,505 |

Zero adapter parts in a source unit does not establish a frontend-free cold build. Repeat inventory and enforcement after T. Trace [JSON decoding](../../../compiler/05_backend/emit_llvm/unit.php#L785), [dump](../../../compiler/05_backend/emit_llvm/result_dump.php#L30), [buffer owner spelling](../../../compiler/05_backend/emit_llvm/native_record_layout.php#L81) and [library restrictions and integer helper](../../../compiler/host/library.php#L109). Include callbacks, structural export, position indexes, optional modules, installed and retained builds. Keep this migration work in [phase 5](../v0.2_release/llvm_application_build.md).
