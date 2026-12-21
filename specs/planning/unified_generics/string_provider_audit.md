# Canonical string and its library implementation

Doc Status: planning

Baseline `ced489978`. Follow-up to the [separate library audit](string_library_audit.md) and [bootstrap investigation](goal_c_audit.md). This is an audit and a proposed decision. It changes no source permissions, ABI, production build or default.

## Findings from local probes

Disposable PHP-flavor probes used the ordinary compiler, compact buffers, Clang and libc++. The test implementation used one private buffer<byte> field.

| Input | Observation |
|---|---|
| struct string in the root or scpp namespace | Reserved type name at parse time in both cases. The [record parser](../../../compiler/03_parse/structs.php#L65) checks the short name. |
| export struct string | The [parser](../../../compiler/03_parse/parser.php#L267) requires an individual function export. This check occurs first. |
| A literal assigned to StringStorage, or strlen receiving StringStorage | Rejected as distinct types. No implicit conversion or name alias is appropriate. |
| Calling an ordinary length method through const StringStorage & | Rejected as a write through a read-only reference, even though its body only reads. |
| A free function reads the private buffer | Rejected by ordinary visibility. A public static method on the private record can read it through an explicit const reference. |
| Store 41 and a live zero, then add logical length to the first byte using two static observers | Returned 42 on C++ and manually linked LLVM. Both LLVM calls received the same slot address, with no buffer copy or assignment call. This verifies private code within a unit, not an installed provider ABI. |

The prior audit demonstrated private archive execution and the LLVM support dependency gap. Neither probe changes the canonical provider. No benchmark or dev002 qualification was run for this discussion.

## Ownership of facts

1. **Language.** Keep [type_string](../../../compiler/generated/types/string.php#L8) as the sole public identity in every flavor. [Resolution](../../../compiler/types/resolution.php#L266) already consults the registry before application records. Keep literal decoding, Stringable, byte indexing, comparison rules, evaluation order, assignment and HashKey semantics. The generated type also spells the native C++ type, include, literal constructor and output writer. Separate these physical bindings at their generator source.
2. **SDK selection.** The trusted SDK selects exactly one provider of canonical string for a complete link closure. [Runtime metadata](../../../runtime/metadata/runtime.json#L583) already describes multiple operations, policies and lifetime bindings. [Family publication](../../../tools/api_generator/php/families.php#L514) and [compiler planning](../../../tools/api_generator/php/compiler_plans.php#L163) currently demand the inline std::string implementation. Separate the semantic requirements from this physical assertion. Reuse trusted unit admission from [R1](../../../compiler/types/native_abi.php#L43). Its SDK directory convention currently expects a matching C ABI qualification file for sdk-* modules. A pure authored implementation should require no artificial C import or privilege.
3. **Library.** The selected library contains an ordinary private record such as StringStorage. Its name is local to the implementation. Propose a small SDK mapping from canonical identity to owner module, private representation declaration and non-derivable operation roles. Validate those references against prepared declarations. Generate construction, copy, move, replacement and drop from the existing record and buffer lifetime plans wherever valid. Bind authored operations by role once. Never infer roles from spelling alone. The producer emits a versioned public physical contract containing only target, layout, lifetime evidence, callable ABI and required dependencies. Keep field names, bodies and private privileges local. Do not duplicate computed sizes or symbol spellings in hand-authored metadata.
4. **Consumer.** Extend [package publication](../../../compiler/host/library.php#L76), interface validation and [session facts](../../../compiler/types/availability.php#L30). A canonical provider is a physical dependency even when no source import is present. Resolve the binding once per target and build, including transitive archives. Do not mutate the shared singleton. Reject missing roles, duplicate owners, wrong signatures, incompatible layouts, missing support and stale dependencies. Keep semantic, physical and object changes distinct. Invalidate embedding layouts and descriptors on physical changes. Relink only on compatible body changes.
5. **Lowering and emission.** Reuse [prepared text operations](../../../compiler/05_backend/lowering/strings.php#L272) and ordinary calls. Both emitters need the same validated plan. A native C++ facade can forward to authored implementations while native clients require its API. LLVM can issue direct address-based calls. Never treat a C++ object and a private authored record as interchangeable merely because their sizes match. Qualify construction, alignment, aliasing, exception safety and destruction. The [24-byte stride](../../../compiler/05_backend/lowering/structured.php#L9), [native checks](../../../compiler/05_backend/emit_llvm/native/cleanup.cpp#L61), generated C++ methods, globals, nullable storage, fields, generic descriptors, workers and suspended frames all need review when the ABI changes.

## Narrow first contract

| Role | Required evidence |
|---|---|
| Storage and lifetime | Caller-owned aligned storage, empty state, fresh versus live destination, independent copies, transfer, exactly-once destruction and rollback. Validate no-throw guarantees. |
| Input and output bytes | Construct from a bounded span and expose synchronous borrowed data with explicit length. Preserve embedded zeros and offer a stable zero for an empty C string. No public raw pointer. |
| Observation and mutation | Length, byte read, checked byte write, comparison and append. Validate receiver access, bounds, aliasing, failure and evaluation order. Reuse existing formatting and parsing above the byte interface. |

Use private static observers with explicit const references in the pilot. Ordinary static methods can remain private to the module and be called from thin functions. The current public archive ABI cannot express all these signatures. A compiler-generated internal entry point needs module-qualified identity and a verified calling convention. This does not require public method exports, general record imports, a language keyword, an extra public string or an operation table stored in each value.

## Proposed stages and gates

1. **Select and validate.** Describe the current native provider with the same requirements first. Exercise wrong-owner and mismatch diagnostics and incremental reuse. Preserve current artifacts and source behavior.
2. **Produce an authored provider.** Compile the ordinary private record and generate its physical contract and operation entries. Propagate native support requirements to both consumer backends. Verify one owner across the four archive pairs and two source builds. An isolated SDK fixture can validate this without enabling two canonical strings in one program.
3. **Break the bootstrap cycle.** The [current buffer failure path](../../../compiler/05_backend/native/sequence.hpp#L23) allocates a canonical string, as do the prototype's explicit exceptions. Keep low-level failure reporting independent of successful string construction, especially on allocation failure. Avoid recursive literal construction. Qualify a bounded byte bridge, callback invalidation and pinning. Distinguish borrowed bytes from a lifetime pin on the owner. Review any new intrinsic before implementation.
4. **Qualify a complete SDK before switching.** Compare behavior and costs, including short strings and cross-archive calls. Verify full native rebuilds, stale package rejection and clean/incremental equivalence. The [current ABI](../../runtime_public_headers.md#string-storage-abi) exposes 24 bytes and 22 inline bytes. The compact prototype has 16 bytes, no inline payload and a maximum logical length of UINT32_MAX minus one. Decide these changes explicitly before replacing the published ABI. Defer inline optimization as agreed. Keep the final migration coordinated.

For later vector and hash work, reuse provider selection and verification. Generic binding and escaping descriptor lifetimes need additional evidence. Do not generalize the first header speculatively.
