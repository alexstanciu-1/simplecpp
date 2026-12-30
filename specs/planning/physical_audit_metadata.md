# Physical operations audit of metadata and publication

Doc Status: planning

Part of [P10](physical_operations.md). The following entries cover the complete files and their functions. The [frontend](physical_audit_frontend.md), [lowering](physical_audit_lowering.md), [types and LLVM 2](physical_audit_types_llvm.md), [generator](physical_audit_generator.md) and [provider](physical_audit_providers.md) reviews cover the other groups.

## Input and target boundaries

| File under compiler/ | Decision |
| --- | --- |
| 01_prepare_inputs/changes.php | Generic policy normalizes visibility, buffer convention and sparse qualification. Snapshot capture, scan, digest confirmation, validation, marking and removal retain source identities. Include sdk_roles.json in the compiler input set since edits can change grants. |
| host/sdk.php | Resolve and verify pins, artifact groups, bootstrap modules, text operations, optional optimization bodies, fields, installed records, aliases and headers before binding. The installed v1 profile fixes the binding order and compact map and sequence representations. Read role constraints and replacement signature from generated metadata. Keep validation of slot order, receiver mutation and provider projections at the ABI boundary. |
| metadata/embedded_target.php | Embedded selection and target bytes identify one qualified platform. Target sizes and calling conventions remain installation facts. |
| metadata/publish.php | Validate scalar, reserved nullable, owner, text and optional profile contracts. Preserve each result service during publication. Derive conditional services from their prerequisites once. Pin the roles and generated registry in the standalone publication stamp. |
| 05_backend/emit_llvm_2/target.php | Target selection, sealed text, service discovery, companion resolution, diagnostic namespaces and C signatures are ABI checks. This includes filesystem, clocks, streams, resource usage, worker, database and regex layouts. The target consumes published aggregate services. The compiler identity covers sorted relative lowering and emitter paths and contents, independently of the ABI digest. |
| 05_backend/native/carrier_recipes.php | The reference renderer owns native carrier spelling. Type admission has no dependency on C++ spelling. |

## Publication dependencies

Paths below are under tools/api_generator/php/.

| File | Decision |
| --- | --- |
| compiler_families.php | Validate role slots, actual providers, ordered projections and independent transport grants. Compute capability closure and Integer strategies from published operators and conversions. Compound permissions distinguish each operator and write-back direction. |
| scalars.php, checked_conversions.php | Validate the published scalar domain and exact conversion edges. Signedness, promotion, checked range and native ABI evidence have distinct uses. |
| publication.php, target.php | Keep generation input validation, publication selection and platform evidence outside semantic dispatch. |
| concrete_type.php, concrete.php | Resolve aliases, lifetime and key contracts and check native traits. Recipe-specific fragment and method names assemble concrete C++ providers. Removed the unused destination friend. The append optimization still requires its own permission. |
| render_compiler_vectors.php, render_compiler_hashes.php | Emit declared operations and provider traits. Removed obsolete expression-spelling paths for writable iteration and key traversal. Retain associated types, mutation and cursor evidence. |

## Verification boundaries

Independent v1 test data pins all six role signatures and both installed binding profiles. Reduced catalogs exercise independent Integer operations, transport withdrawal and publication recovery. The staged runner mutates role bytes, registry bytes, a sparse renderer and the resolver separately, restores each input and checks recovery. The installed target ABI remains independent of the compiler generation.
