# Stage 3 · Compiler responsibility migration

Doc Status: planning

Start from `2dc092627` on `codex/compiler-stage-skeleton`. Follow the
[Stage 2 map](v02_compiler_stage_skeleton.md) across all three directories.
Use Runtime 2 and LLVM 2 only. Library restructuring and the native port
remain separate.

## Procedure

Three workers own semantic preparation, physical implementation and LLVM
encoding. Integrate their changes in subject order. Trace each decision from
its source occurrence to its last consumer. Verify the existing implementation
after mechanical movement, then move the decision to its intended owner,
remove the duplicate and verify the integrated increment before committing.
Retain existing entry points when they are already the right boundary.

A prepared body publishes one generation of occurrence facts. Lowering uses
these facts for concrete and shared calls, binding missing physical information
through descriptors. Preserve explicit specialization, source evaluation
order, aliasing and cleanup. Avoid extra body traversal and generation-global
mutable caches. The renderer encodes the supplied plan and verifies consistency.

| Step | Decision boundary | Additional evidence |
|---|---|---|
| M01 | Body readiness, plan publication, service validation | Failed generation and recovery |
| M02 | Semantic types and physical layout | Fixed and symbolic payloads |
| M03 | Operation capabilities, descriptors and providers | Conversion and provider guards |
| M04 | Binding demands and implementation conventions | Multiple binders and explicit controls |
| M05 | Function declarations, signature mapping and ABI | Reordering and omitted places |
| M06 | Selected expressions, conversion and arithmetic | Widening and short circuit |
| M07 | Writable destinations, selection and replacement | Single evaluation and invalidation |
| M08 | Ownership, resource planning and cleanup | Overlap, widths, rollback and frame limit |
| M09 | Calls, argument delivery and results | By-value isolation and forwarding |
| M10 | Control regions and branches | Inactive arms and loop edges |
| M11 | Returns, failure, throw and cancellation | Pending result cleanup |
| M12 | Collection access and iteration | Keys, presence and mutation |
| M13 | Closures and environments | Capture and callable delivery |
| M14 | Task, generator and worker contracts | Suspension and frame ownership |
| M15 | Consolidation and qualification | Inventories, SDK defaults, shared and storage suites |

## Verification

Through M14 use local focused probes. The starting baseline passes 60
signature observations and the ordinary, shared and explicitly specialized
Unit program with matching LLVM module hashes. Nine frame edits matched fresh
builds. Preserve these controls, verify new targeted cases and rerun style,
stage wiring and strict dependency checks. Record any intentional IR changes
separately. Reserve long matrices and sustained measurements for dev002 at
M15. Do not claim a migrated subject from a label alone.

### M01 Validate prepared bodies and physical plans before publication

Preparation settles shared requirements before acknowledging completion. A checked accessor returns the same occurrence after readiness and target checks. Lowering validates signatures and descriptors, publishes private readers with their bodies and collects child services once. LLVM uses a private module manifest. Publication rejection, target recovery, all-flavor incremental preparation, mixed providers and nine retained edits passed, alongside the baseline. Use check_stages.py --progress for verified actions. Pending owner metadata remains visible until its whole scope has been reviewed.

### M02 Share physical geometry and defer enum storage selection

Validated extrema and explicit width constraints stay with the enum. Physical_Storage resolves compact tags. Carrier descriptors reuse selected storage, and frame, union and copy layouts use common geometry. LLVM spells narrow and fixed slots from that contract. Signed, unsigned, text and implicit width probes, retained member edits and baseline checks passed.

### M03 Bind comparison and lifetime providers before LLVM translation

Preparation records an exact comparison domain. Lowering binds hash and equality widths, native lifetime fallibility and per-unit element providers with local destructor overrides. The renderer consumes those bindings. The physical ABI and resolver, mixed providers, eight retained cast publications and baseline passed. The private worker environment reported a boxed provider mismatch, so the complete resolver test was rerun successfully in the integrated checkout.

### M04 Bind shared descriptor order once on the physical signature

Removed the prepared physical input cache and replaced slot-bearing copy providers with copy obligations. Lowering owns argument staging and descriptor order. Consumers use bound projections and a common link identity. Shared summary eligibility still participates in preparation. Sixteen input edits matched fresh builds, twelve modules verified and all baseline checks passed.

### M05 Publish source mappings and result transport on bound signatures

Lowering maps ordinary inputs and hidden operands, projected places and justified omissions. Output descriptors bind at signature construction. LLVM uses the bound address and result modes. The vector-first unused input case emitted only p0 and printed 2|1 with verified LLVM. Seven delivery edits matched fresh compilation across ten modules. Baselines passed.

### M06 Resolve string delivery and integer width in lowering

Prepared expressions publish byte operations, direct local reads and static bytes. Lowering selects joins and snapshots, applies shared and fixed widths and publishes extension facts. Verified effect edits, prepared access, all baseline hashes and replacement output 11111|new!newold.

### M07 Stage complete rows once before replacement and argument delivery

A common rollback scope acquires split fields. Lowering establishes deferred locals from declaration state and publishes store width and owner extent. Eight field edits matched fresh compilation with ten verified LLVM units. The renderer still encodes the builder layout key.

### M08 Plan scratch backing and joint descriptor charges before LLVM encoding

The cleanup walk maintains a lexical live prefix. Scratch_Planning computes widths, reservation groups and the 2048-byte check. LLVM verifies identities and the bound. Final local identity and transfer are queried on prepared occurrences. Sibling and overlapping guards passed. Seven width edits matched fresh builds with ten verified LLVM units.

### M09 Settle ordered input staging and inline requests before emission

A single read-borrow query maps stable operand positions to const inputs. Both record call paths stage the same way. Hidden control comes from the signature. The consuming unit publishes inline requests. Seven delivery edits matched fresh builds and ten LLVM units verified.

### M10 Publish match selection and construct loop edges in lowering

Match dispatch follows the prepared fallback occurrence, with a stale-arm guard. Structured loops carry their own header and latch. Flat and structured short circuit share successors. Verified effect edits and default-first condition ordering 124|4. Inline hints are bound on unit collection.

### M11 Bind cleanup edges to protection entries and settle cursor transfers

The finalizer records jump reasons and saved return transitions. Cleanup edges retain protection identity through failure. The renderer no longer rebuilds a handler table. Eight pending publications matched fresh compilation. Original move and match occurrences survived reset and repair. Cursor relay printed 8.

### M12 Bind append layouts and share checked collection offsets

Preparation proves producer independence and lowering selects spare storage, map offsets and transfer resets. Dense-list non-probes retain checked access. Collection edits and fresh.phs passed. A synthetic opaque then complete inline owner revealed stale leaf bindings. Rebinding preserves the qualified leaf when subsequent bodies lack its layout.

### M13 Publish closure input origins and invocation-specific descriptors

Preparation records lexical invocation. Lowering maps environment and reference operands separately and publishes captured callback targets. LLVM deduplicates entries. Seventeen callable edits matched fresh compilation and twelve LLVM units verified. Captured-reference and inferred reader probe printed 8.

### M14 Publish worker batches and suspension storage while lowering

Task frame construction defers references without rescanning the entire instruction list. Lowering registers batches and uses settled segment and unique transfer facts. Two nested batches preserved order. Timer and child guards, inline worker and unique generator probes passed, each executable printing 8. Capture edits and all signature controls passed.

### M15 Consolidation and action review

Lowering constructs startup bodies for selected text globals, records the
helper identity used by both units, and orders non-entry retirement. LLVM
checks the target extent and renders that sequence. Group-mask stride is
derived at physical use. Reused scratch members retain their descriptor
identity so final validation rejects stale staging or forwarding.

The publication fixture covers hidden controls, invocation-local reference
descriptors, nested scratch guards, task cancellation guards, the exact
inline text threshold and reverse retirement. Seven frame-scale edits matched
fresh builds across ten verified modules. Two-unit tests included embedded
NUL, nullable strings and owners printing `okD2D1`. All four normal and
exceptional Valgrind runs passed. Visible and shared calls printed `7ok` in
both ownership orders. Only the visible compilation requested inlining.

#### Reading the inventory

Run `python3 -B compiler/tools/check_stages.py --progress` for the slices or
`--actions` for methods, contracts and current source locations. A verified
action has a reviewed responsibility and evidence for the transferred or
retained decision. This label applies only to the named action. Container
defaults still identify the migration subject for unmarked helpers. A free
function now carries a single status, just like a method. Contradictory status
attributes fail validation.

| Stage | Verified | Pending | Total |
|---|---:|---:|---:|
| Preparation | 59 | 24 | 83 |
| Lowering | 54 | 3 | 57 |
| LLVM 2 | 22 | 5 | 27 |
| Total | 135 | 32 | 167 |

The following decisions still cross boundaries or need stronger evidence.
These are action-level follow-ups. A pending action can include correct
semantic restrictions and a working physical implementation.

| Stage | Actions | Remaining decision |
|---|---|---|
| Preparation | bind_requirements, count_statement, generic_demand, input_requirements, publish_input, record_requirements, signature_requirements | Separate shared eligibility, cost and physical positions from operation demands. Preserve provider diagnostics and explicit specialization. |
| Preparation | function_signature, prepare_body | Distinguish installed JSON availability and shared convention choice from source signature checks and readiness. |
| Preparation | expression_value, destination_writes | Keep control-group validity and alias checks. Resolve stride-dependent eligibility and direct append suppression at the physical boundary. |
| Preparation | reserve_scratch, storage_write, branch, statement_sequence | Lexical observations still count slots and track peak demand. Lowering already owns final backing. Preserve early diagnostics and every cleanup edge before moving those estimates. |
| Preparation | bind_arguments, call, call_requirements | Adapter availability, ordinary storage, relay slots and physical snapshots still influence admission. |
| Preparation | borrow_element, collection_access, collection_operations | Separate fixed-slot geometry, direct coalescing lookup and installed ABI normalization from borrowing and presence. |
| Preparation | closure, worker_safety, runtime_call | Entry providers, shared worker transport and compact rewrite ABI still influence these checks. |
| Lowering | expression_value, exact_ownership, record_decoder | Trace nested presence fallbacks. Prove eligibility before enabling the exact-owner optimization in shared or async bodies. Publish decoded field defaults before lowering evaluates them. |
| LLVM 2 | physical_descriptor, instruction | Child descriptors, sparse equality, rollback and some projected owner choices still consult the implementation family. |
| LLVM 2 | call, replace, return_value | Settle indirect target form, move versus commit strategy and remaining result categories upstream. Keep primitive encoding and final validation here. |

#### Example handoffs

The original match occurrence owns its fallback. Lowering rejects a stale
arm before choosing a destination.

```php
$fallback = $e->fallback ?? throw new \LogicException('Unprepared match dispatch');
```

Unit publication runs the physical checks before collecting imports. The
cleanup planner has already recorded the live intervals by this point.

```php
$this->validate_plan($body);
$body->plan_frame();
```

The renderer consumes the planned backing. It still checks member identity
and the qualified bound.

```php
$frame = $fn->scratch_frame;
if ($frame !== null) $text .= $this->reusable_scratch($fn, $frame);
```

#### Qualification

The local and dev002 staging manifests matched for 4,865 files before
documentation updates. The Runtime 2 SDK build and LLVM 2 checks ran with
24 jobs. All 150 defaults using that SDK passed in 15.65 seconds. All 16
supplementary inventory, policy and compiler checks passed in 1.57 seconds.
All 51 on-demand shared and storage tests passed in 174.48 seconds.
This selection excludes unrelated repository targets and retired backends.

Locally, all 60 physical signature observations matched the baseline.
The inferred Unit case retained the 12 LLVM module hashes across ordinary,
shared and explicitly specialized compilation. Eight edits changing a
nullable global across the inline boundary matched fresh compilation,
including unchanged caller identity, no-op rebuilds and verified modules.
The integrated checkout passed prepared access, physical ABI and physical
resolver checks. Both dependency scans were clean across 514 PHP units and
templates. The action inventory covered 3,468 declarations and methods.

All 15 default tests rerun individually passed. The same seven as S13
still exceeded three seconds in isolation, generic policy and projection
effects, methods, ensure, generics, loop and roots. Their times ranged from
3.59 to 6.49 seconds. No suites moved and no thresholds changed.
Five preparation probes reported medians of 0.631–0.645 ms and a process
peak of 21,663,680 bytes. These measurements cover fresh preparation only.

#### Change counts from 2dc092627

Paired old and new lines within each zero-context hunk count as changed.
Planning inventories include refreshed locations.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and tooling | 2,213 | 423 | 938 |
| Tests and registration | 208 | 7 | 0 |
| Documentation and inventories | 304 | 929 | 0 |
