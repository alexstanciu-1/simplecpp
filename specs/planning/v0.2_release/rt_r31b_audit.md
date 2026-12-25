# RT-R3.1B — Runtime dependency consolidation

Doc Status: planning

Audit against `05c06ae5d`. Option C is the proposed bridge between [RT-R3.1](rt_r31_results.md) and [RT-R3.2](rt_r32_audit.md). No change to public permissions, runtime layouts, production defaults or trust. The [installed library contract](../../authored_libraries.md#isolated-storage-and-lifetime-services) requires diagnostics before linking, including requirements implied by storage and cleanup.

## Evidence

[Bootstrap_Sdk](../../../compiler/host/bootstrap_sdk.php) builds an exact file list and interface from one text flag. Its validation section contains 46 instanceof tests referencing 42 distinct classes or interfaces and 17 scalar opcode references. These counts include control-flow traversal and storage checks. They are a baseline for duplicated knowledge, not 63 independent services. The validator runs after lowering whenever the session has an ownership primitive index. The index is serving a second purpose as a profile selector.

Focused local observations used the staged RT-R3.1 scalar and C++ text packages, with the audited host and lowering files. Both client backends agreed.

| Input | Scalar | Text | Interpretation |
|---|---|---|---|
| Integer bitwise AND | Ran | Not rerun | The emitted AND itself needs no SDK role. Entry still does. |
| Checked int to byte, widened back to int | Rejected checked.integer | Ran | A text flag controls a numeric failure path. |
| Explicit int16 spelling | Not rerun | Requires runtime-numeric | Separate source publication restriction. Preserve it. |
| Local buffer of strings | Not rerun | Rejected storage | RT-R3.2 probe. Missing physical publication is real. |
| Byte buffer copy_from | Not rerun | Rejected lowered_buffer_range | RT-R3.2 probe. Both widths of native helper exist. Qualification is incomplete. |

Both staged independent archives define scpp_generic_integer_error. The C++ conversion declaration and implementation ship only in the text package. The packages expose the same three independent support entries. That small index is not a full inventory of the provider archive. An archive symbol alone proves neither compatible ABI nor permission to use a feature. The byte probes are focused observations, not the dev002 acceptance matrix.

## Reuse and gaps

| Owner | Reuse | Missing link |
|---|---|---|
| [Preparation](../../../compiler/types/availability.php) | Module, role, signature and type availability, interface digest, unit-scoped trust | Preserve source permissions. Header absence is an incomplete model for physical support. |
| [Element_Provider](../../../compiler/04_analyze/prepare/element_provider.php), [Physical_Storage](../../../compiler/types/physical_storage.php) | Logical eligibility, addressability, width and alignment | None alone proves that an external implementation is installed. |
| [Lowering](../../../compiler/05_backend/lowering/structured.php) | Per-unit descriptors intern children first. Ordinary compact owners also use compact_buffer::provider independently. | Share provider identity for both paths. Include unused signatures, fields, implicit operations, partial rollback and final release. |
| [SDK verification](../../../compiler/host/sdk.php) | Target, pin, artifact hashes, string roles, fixed operations and module dependency checks | Separate supplied services from profile labels, archive placement and optimization visibility. Validate published evidence before selection. |
| [LLVM ownership](../../../compiler/05_backend/emit_llvm/owners.php) | Registers uses at selection, tracks address-only dependencies and body needs | Extend the pattern to direct declarations, constants and exceptional edges. provider_calls tracks optimization and runtime_calls tracks unresolved adapters. Neither is complete. |
| [C++ emission](../../../compiler/05_backend/emit_cpp/unit.php) | Existing header selection, native models and helper calls | A header can declare an unavailable function. Collect selected bindings and implicit lifetime use, including generated headers and entry glue. |
| [Library publication](../../../compiler/host/library.php) | Canonical ABI, required library generations, hashed archives | Record external service requirements of compiled bodies including private calls. Replace the integer-error substring check. Consume incoming requirements even across backends. |
| [Incremental builds](../../../compiler/compiler/project.php) | Generation changes invalidate sessions, existing output objects reuse unchanged units | Retain per-unit requirements alongside output, include unchanged units, remove retired units and preserve last good state after failure. Keep generation-level invalidation initially. |

## Proposed mechanism

Resolve one verified inventory per selected SDK from its existing contracts. Use existing operation identities where possible. Group inseparable bindings at publication and qualify the complete group. Distinguish shared physical requirements, target bindings and optimizer-visible optional bodies. Keep descriptors outside individual values. Do not generate an opcode table or import a native symbol merely because it exists.

At selection, record a deduplicated requirement with the requesting unit and a diagnostic origin. Use the existing layout and signature construction sites for storage obligations. A type's capability to copy does not require the copy implementation for a drop-only use unless the emitted descriptor actually references that implementation. A direct compiler instruction contributes no external dependency. Include any failure edge actually emitted. Backend-specific registration belongs at the existing helper, header, descriptor address or call selection site. Resolve the union before publishing a usable bundle or library. Never infer requirements by parsing generated output in the production compiler.

Keep source authorization and unsupported feature limits explicit at their owning boundaries. Silence from an unconverted emitter must never mean success. During transition compare old and new decisions, preserve the old rejection for uncovered paths, and remove checks by category once negative tests prove coverage. Use independent symbol, header and link-map inspection in tests to catch unregistered dependencies. A package integrity failure, a missing service, an unsupported feature and a forbidden source operation warrant distinct diagnostics.

## Implementation proposal

1. **Inventory and fixtures.** Classify all old checks, count direct dependencies and preserve negative cases for both profiles. Include implicit cleanup, unused parameters, unknown services, untrusted calls and generic restrictions.
2. **Verified publication.** Normalize existing SDK facts. Resolve provider groups, ABI signatures, transitive needs and artifact ownership. Keep a single session selection independent of the ownership index. Checkpoint with old enforcement active.
3. **Storage and lowering.** Record layout, signature, element and lifetime needs in ordinary construction. Exercise scalar, canonical string, ownership, compact buffers and enclosing records. Require a precise missing element provider for buffer<string> until RT-R3.2.
4. **Backend and library consumers.** Register actual C++ and LLVM requirements including implicit entry support and helpers. Carry precompiled library dependencies across provider and consumer backends. Remove emitted-text detection. Checkpoint with differential diagnostics and missing-service injection.
5. **Retirement.** Remove covered secondary traversal and type and opcode allowlists. Retain explicit migration limits at their owners. No production fallback to an ambient installation. Report every remaining temporary restriction and owner.
6. **Integrated verification.** Run scalar and text matrices, relocated and cross-backend libraries, malformed and incomplete packages, clean versus incremental edits including removal of last use, no-op, recovery and selection changes. Run sanitizers, compare emitted dependencies and image sizes, measure build time and retained memory on dev002. Confirm no application C++ artifacts in LLVM builds.

## Decisions for review

Recommend publishing the already qualified checked byte conversion in the common scalar core for backend parity. This intentionally changes one reduced-SDK rejection. Keep the runtime-numeric module boundary. Keep byte ranges and the positive buffer<string> demonstration in RT-R3.2. Apply the common collection mechanism to ordinary library builds immediately, with exact enforcement for new reduced publications. Decide treatment of older library packages explicitly. Do not silently interpret absent dependency metadata as an empty set. Keep standard SDK defaults and run compatibility checks before extending strict enforcement to the full catalog.
