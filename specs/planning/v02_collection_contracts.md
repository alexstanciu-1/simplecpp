# C05 Collection operations and providers

Doc Status: planning

Baseline 48e0c5ceb on codex/compiler-stage-skeleton. PHS with Runtime 2 and
LLVM 2. Preserve C01 settlement, C02 calls, C03 values and C04 destinations.
Use existing adoption syntax and runtime contracts. A method returning a
value grants no reference. A role alone confers no private storage access.

## Increments

A owns compiler/04_analyze/prepare, B owns compiler/05_backend/lowering
and C owns compiler/05_backend/emit_llvm_2. Integration owns shared wiring,
generation, differential tests, inventories and one commit per verified step.
Introduce each contract alongside the existing path, migrate consumers and
remove duplicated decisions within the same increment where possible.

| Step | A | B | C | Integration and verification |
|---|---|---|---|---|
| C05.1 | Inventory collection_roles.php, collections.php, collection_io.php, element_provider.php | Inventory collections.php, element_collections.php, hashes.php, weak_hashes.php, collection_algorithms.php | Trace buffers.php, mutation.php, descriptors.php, sparse_provider.php | Register shared_collection_contracts.py, freeze effects, diagnostics, definition counts and IR |
| C05.2 | collection_contract.php and collection_roles.php publish typed operations | collection_binding.php and physical_resolver.php bind providers | Check physical inputs in buffers.php and verification.php | Wire boot.php and type access where needed, preserve signatures and existing resolution |
| C05.3 | Reconcile authored_roles.php, collection_roles.php and collection_io.php | Separate transport in collection_binding.php and providers.php | Verify ABI inputs and conflicts | Check types/availability.php, host/sdk.php and generated role registry against authored and hybrid contracts |
| C05.4 | Separate element_provider.php and generics.php borrow and copy demands | Resolve providers in physical_binding.php, operation_requirements.php and physical_resolver.php | Check descriptor storage and lifetime evidence | Verify physical descriptions, large borrows, narrower encodings, nullable, negative and symbolic controls |
| C05.5 | Resolve collections.php reads and C04 storage dependencies | Reuse physical_selection.php, collections.php and hashes.php | Preserve checked addressing, bounds and presence | Check probe, null, absence, structural mutation, aliases and retained edit recovery |
| C05.6 | Compose semantic_destination.php, assignments.php and iteration contracts | Use C02 calls or C04 physical_destination.php for the selected operation | Encode supplied routes | Compare authored pages, vector and hash, single evaluation and invalid reference controls |
| C05.7 | Verify transfer, ownership and construction requirements | Select transfer, reset and cleanup with descriptor and storage requirements | Translate settled replacement in buffers.php, mutation.php and ownership.php | Verify re-entry, rollback, self-assignment, scratch and Valgrind |
| C05.8 | Retire obsolete admission rules | Reconcile remaining transport decisions | Verify encoding boundaries | Update guides, strict inventories and C01–04 controls. Run supported SDK defaults at 24 jobs, shared, storage and collection matrices and cost probes on dev002 |

Keep local checks focused through C05.7. An implementation must preserve
the meaning of absence, publication order, alias observations and ownership.
Unsupported transport stays explicit. No implicit specialization, second
body traversal, new language syntax or runtime changes.

## C05.1 decision inventory and controls

Collection_Roles binds role signatures and argument names. collections.php
selects at, has or map lookup using syntax, role and availability. Keep null
payload distinct from an absent key. Collection_IO validates published
arity and native compatibility. Element_Provider mixes lifetime, physical
size and borrow checks. Keep provider grants separate from role membership.

Lowering collections.php and collection_algorithms.php independently recover
values fields. Encapsulated iteration uses prepared calls. element_collections.php
distinguishes stride from standalone descriptors. hashes.php and weak_hashes.php
preserve hit, payload presence, lock and observer policy. No cursor implies
permission to expose an address.

LLVM buffers.php still selects sparse transfer, dense layout, tail reset and
commit-before-retirement. mutation.php encodes compaction and rollback.
Descriptor rendering retains separate M03 work. Sparse receipt validation
belongs at package ingress, outside the per-operation resolver.

The two-cell authored fixture, vector and hash emitted KR45 in all three modes.
A missing authored entry skipped the RHS and emitted F2. A symbolic vector
update emitted K3|43. Fifteen executions verified IR and definition counts.
Three reference attempts were rejected before emission. Two independent
dense transfer probes emitted 22|7|8 with matching hashes for three modules.
The signature, visit, stage, dependency, incremental graph and Unit gates passed.

## C05.2 Bind associated collection types and distinguish authored calls from physical slots

Indexed preparation binds element and key by adoption name. Public operations
exclude private grants and weak caches. Iteration and scans share a typed
field or prepared call binding. LLVM checks range policies and rejects
mismatched value, buffer and transfer descriptors. The new LLVM-only test
avoids an older mixed-backend fixture whose C++ portion produced warnings.

Reordered map adoption and independent list roles passed. Six page and
symbolic executions, shared keyed traversal, four malformed IR inputs,
stage, dependency, inventory, visit, signature, graph edit and IR hash
controls passed. The local harness now finishes SDK synchronization before
launching parallel probes to avoid an input-change retry.

## C05.3 Reconcile role signatures before publishing collection providers

Both installed and source availability check supplemental methods against
the generated adoption slots before granting storage. Invalid method kinds
cannot satisfy authored roles. Collection_IO owns overload and arity publication.
Native signature and output consistency moved to types/collection_abi.php
because SDK ingress must run independently of lowering. The existing generator
already supplies the slot map and the host checks private projection grants.
Neither requires a new schema.

Checkout metadata verified native publication, conflicts, exact overloads,
a fixture export and alias withdrawal. The staged SDK publishes an argument
factory instead and correctly rejects its use as a native function. Source
grants, failed publication recovery, method signatures, provider tests,
keyed execution, missing entries, IR, signatures and strict gates passed.

## C05.4 Separate live element borrows from fixed snapshots

Element_Provider tests the Element promise and addressable representation
independently of fixed copy eligibility. Scalar and handle evidence is shared.
Both generic requirements and concrete traversal consume the same prepared
snapshot read. Staging and replacement retain their own limits.

A 32-byte record was borrowed and separately copied through an indirect
result. A fixed projected read rejected it. One-byte and 24-byte reads
retained distinct physical descriptors. Checkout qualification covered all
three origins and withheld grants. Staged LLVM checks, three symbolic
comparisons, collection edits, IR, signatures and strict gates passed.

## C05.5 Share indexed intent, checked map probes and payload presence

Native storage and adopted methods publish associated types through the
same contract. Intrinsics keep their key conversion and result checks.
Coalescing a value is distinct from selecting a writable slot. Map lookup,
discarded coalescing, payload presence and weak lookup now share checked
probe or hit handling. C04 remains responsible for storage conflicts.

Fifteen comparisons covered nullable hit, absent key, zero, strict bounds,
removal through an alias and a symbolic vector. The displaced neighbor stayed
unchanged. Six retained edits changed an authored method, removed the
required method or role and repaired both failures. The unchanged caller
kept its AST. Diagnostics and output matched fresh builds, distinct LLVM
modules verified, and idle runs did no work. All three publication origins,
first conflicts, effect inventory, signature, visit, IR and strict gates passed.

## C05.6 Compose provider updates and independent traversal grants

Prepared operations distinguish a positional getter and replacement from a live alias. Named eager updates can use the authored pair. Conditional and interior writes require separate evidence. Keyed updates retain presence checks. Hybrid publication tests toggle element access and writable traversal independently.

A shared body with a fixed vector or hash previously requested an unbound int64 layout during writable traversal. Lowering now honors supplied layouts, uses ordinary fixed storage for closed elements and still requires a binding for symbolic ones. Focused ordinary, shared and explicit probes passed for local, parameter and projected traversal, computed updates, authored rejection, visit order and removed keys. Retained role edits, policy checks, 60 signature controls and the dense transfer LLVM comparison passed.

## C05.7 Bind owner transfers and preserve ordinary local storage

Preparation shares reset owner evidence and publishes the named operand of a checked ordinary move. Lowering supplies transfer layout, relocation extent, reset and commit order. LLVM encodes target keys, self-transfer guards, copy status and publication. A closed dense owner with private transfer now uses ordinary storage even inside a shared implementation. The former unconditional projected branch skipped ordinary initialization. Symbolic owners still require their layout.

The spilled inline byte buffer printed 22|7|8 and the managed vector and hash copy printed source|source|changed|1 in all three modes. Six copy and move layout pairs, 60 prior signatures, strict inventories and seven focused Valgrind traces passed. Replacement, re-entry and failure traces passed. The dense transfer IR matched all three baseline modules. Explicit move of an empty string_parts_builder still fails with an unsupported lowered_runtime_call in both SDKs. This is separate from the supported implicit builder return transfer.

## C05.8 Qualify collection contracts and document stage boundaries

The phase audit reports 11 verified collection actions, zero pending for M12
and 161 of 168 verified overall. M03, M10 (two), M11, M13, M14 and M15
remain outside this pass. The three stage guides identify the new owners.

The decisive checks are independent. In collection_contract.php, writable
iteration tests the provider grant directly.

```php
return ($this->grants & Generic_Capabilities::WRITABLE_ITERATION) !== 0;
```

In element_collections.php, a supplied projection wins. A symbolic element
without that evidence cannot fall through to a fixed layout.

```php
if ($layout !== null) return $layout;
if (Generic_Capabilities::symbolic($element)) throw new \LogicException("Unbound buffer layout $element->name");
```

The owner family and publication order are lowered facts. Target-specific
text keys complete the transfer plan when encoding, including for synthetic
owners. A method-only keyed provider still needs evidence for scoped
updates. This pass introduces no inferred live references, new source
syntax, automatic specialization or Runtime 2 implementation changes.
Retained tests exercise authored List edits. Grant combinations are checked
independently, without hot-swapping the installed SDK.

The first supplementary run found an archive fixture reading an obsolete
runtime_next catalog. The corrected test exports the Runtime 2 declaration
for its synthetic archive and exercises both matching and unrelated owners.
The staged candidate matched all 4,905 input files after fixture updates.

All 66 collection comparisons passed across ordinary, shared and explicit
implementations. 51 produced normal results, nine preserved the expected
runtime faults and six were rejected before emission. The 60 executions
checked LLVM and actual definitions. Both mixed-width probes returned
22|7|8|41, including the case where the concrete and symbolic element
were both int. Thirteen focused Valgrind checks passed across storage and
collection scenarios.

On dev002 with PHP 8.5.12 and 24 jobs, all 158 supported Runtime 2 SDK
defaults and 56 on-demand shared and storage matrices passed. The corrected
supplementary selection passed 30 of 30. The expanded comparison fixture
and its fast default were rerun separately. All 17 isolated reruns passed.
Generic policy and the projection effects, methods, ensure, generics, loop
and roots controls still took 3.61 to 6.69 seconds in isolation. They are
the same seven slow cases as C04. No test moved to on-demand in this pass.
Five fresh preparation medians were 0.639 to 0.651 ms with a process peak
of 21,951,280 bytes. This measures frontend preparation only.

Changes since 48e0c5ceb pair old and new lines within each zero-context
hunk. Tests include CMake registration and documentation includes inventories.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and policies | 1022 | 136 | 358 |
| Tests | 522 | 11 | 0 |
| Documentation | 231 | 407 | 0 |
