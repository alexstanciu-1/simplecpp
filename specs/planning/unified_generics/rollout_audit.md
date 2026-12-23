# One compiler and shared lowering by default

Doc Status: planning

Baseline `2effc14dc`. The findings below describe the pre-migration compiler. Goal 6 changed the [contract](../../metaprogramming_contract.md#shared-generic-implementations) and the default. Review [the resulting coverage](coverage.md#goal-6-observations) and [measurements](measurements.md#goal-6-results) before further expansion.

## What must become exclusive

One ordinary preparation and lowering path should own source operations for every body. A generic binder supplies abstract capabilities. Binding supplies physical operations and layout. The same lowering can use constants, a descriptor or a native adapter. A specialized executable can still be produced by that compiler. Track the number of such executables separately from whether a second body compiler exists.

The proposed default is one shared body per eligible declaration with budgeted caller visibility. Keep an explicit specialized reference during qualification. Do not silently reject a working application, use forced inlining globally or equate optimizer copies with specializations. Concrete record layouts, provider operations and native ABI bridges can remain concrete.

## Where the routes diverge

1. [Generic_Policy](../../../compiler/01_prepare_inputs/changes.php) maps unset and unknown routes to specialization, 1 to legacy sharing and unified to the new route. Sharing defaults to opaque. Both [body preparation](../../../compiler/04_analyze/prepare/prepare.php) and [binding](../../../compiler/04_analyze/prepare/generics.php) independently read the environment. Changing only the policy default leaves both checks wrong for an unset variable. The session, workers and caches need the same normalized choice.
2. Preparation observes statements through [Element_Contract](../../../compiler/04_analyze/prepare/element_contract.php). An absent or declined summary can still enter [Shared_Generics::select](../../../compiler/04_analyze/prepare/shared_generics.php). [Publication](../../../compiler/05_backend/lowering/publication.php) lowers ordinary plans through Scalar_Function_Lowering and can still lower a separate vector operation stream. Both emitters retain separate plan rendering. Migrate the executable ordering into ordinary lowering while keeping reusable physical copy, drop and transfer primitives.
3. Generic binding can decline before graph demand. Examples include reference returns, async, variadic, defaults, unsupported mode or representation. Graph closure can decline for incompatible projections, recursion or frame limits. Generic_Functions::resolve_calls then needs concrete bodies for unresolved demand. Record methods have their own materialization and retirement. Count each reason on the actual decision edge. Some shapes may already be forbidden by the language. Check the specialized control before classifying a gap.
4. [Incremental_Project::run](../../../compiler/compiler/incremental_project.php) remembers a boolean for sharing. Project input identity carries the full policy. Visibility already tracks edited owners. Separate frontend route invalidation from caller visibility changes.

## Measured baseline

On dev002 each row used the checked-in main program without additional includes, a fresh PHP process, Program_Frontend::prepare and entry target 31. Compare route 0 with unified and visible. Count generic_implementations per template, each demanded shared_plan by ordinary flag and generic_methods per file. The authored lowered IR fixtures use the same scratch entry manifest as authored_generics.py. These are preparation counts across independent programs. They do not measure unique machine code or every supported program.

| Fixture | Reference free instances | Ordinary shared | Other shared | Residual free instances | Method instances, either route |
|---|---:|---:|---:|---:|---:|
| authored_generic_records | 18 | 1 | 0 | 16 | 9 |
| authored_generics | 8 | 2 | 0 | 3 | 0 |
| shared_generics | 28 | 5 | 3 | 0 | 0 |
| unified_generics | 50 | 16 | 0 | 0 | 1 |
| composed_generics | 24 | 3 | 6 | 2 | 0 |
| shared_vectors | 23 | 6 | 1 | 0 | 0 |
| generic_collections | 20 | 11 | 1 | 0 | 1 |
| unified_collections | 76 | 28 | 3 | 0 | 0 |
| Total | 247 | 72 | 14 | 21 | 11 |

The 14 other plans include forwarding and ignored inputs, vector append, whole-container delivery and staged copies. The 21 instances consist of three find_index bindings (Equatable, loop and nullable return), two nested calls forwarding a whole nested vector to ignore, and sixteen record-fixture instances across eleven declarations. Those exercise applied record construction and field access, swapped types, equality, callback invocation and method forwarding. These are example features to isolate before assigning causes. The [Goal 5 matrices](coverage.md#goal-5-observations) measure different domains. Unpublished types are outside the switch.

**Two incremental findings**

- Local, both emitters. Reuse the split workload and Incremental_Project from [edits.php](../../../compiler/tests/compiler_capabilities/unified_collections/edits.php) with no text edits. Switch 1/shared to unified/shared. Neither unit re-emits and both main and ops differ from fresh output. Starting fresh in unified and cycling shared → visible → inline → shared matched fresh output throughout. Switching via specialization also matched. Add permanent same-session tests with unchanged files, body edits, failed preparation and recovery.
- dev002, CTest preset default filtered by `generic|collection|vector|hash|incremental` with unified and visible, 165/173 passed. Seven failures also occur in the Goal 5 baseline. The additional failure was [authored_generics.py line 87](../../../compiler/tests/authored_generics.py#L87). Fresh and resident contents agreed. Editing last_element rebuilt generic.phs, main.phs and nodes.phs. Opaque passed in isolation. An in-memory test replay expecting exactly those three visible units passed the full sequence. Keep exact sets for both policies and verify that unrelated units remain unchanged. No test was edited. This filtered run does not establish full default equivalence, and some fixtures explicitly set their own policy.

## Proposed Goal 6

| Stage | Work and exit evidence |
|---|---|
| 1. Establish one policy and a migration baseline | Record the agreed default and compatibility rules in the contracts first. Normalize policy once per invocation, repair resident invalidation, verify compiler drivers and worker propagation, and make the census and fallback reasons reproducible. Keep the existing default during migration. |
| 2. Retire alternate body compilation | Move the 14 other shared plans through ordinary calls, locals, returns, collection operations and cleanup. Prove matching order, aliasing, throwing acquisition and destruction. Remove superseded selectors, streams and emitter interpreters only after checking their other users. Keep leaf providers. Require zero alternate executable plans and no transfer to specialization to meet this count. |
| 3. Close free-function composition | Start with nested forwarding and ignored arguments, then equality and nullable delivery, multiple independent binders, record projections and callbacks. Validate against ordinary prepared decisions. Require one shared body per qualifying declaration and zero unexplained concrete instances. |
| 4. Cover receivers and concrete boundaries | Reuse ordinary receiver binding and lifetime checks. Share executable method bodies where the receiver layout and method arguments can be supplied independently. Count concrete layout identities separately. Review each unavoidable executable fallback with a source example and reason before accepting it. |
| 5. Qualify and switch | Run both emitters with the environment unset, explicit reference, opaque and visible modes on dev002. Include fresh and incremental diagnostics, worker runs, the four matrices, sanitizer suites, full default CTest, support archive linkage and the nine timing workloads. Compare build, peak memory, execution, IR, binary size and hot calls with Goal 5. Switch only after no new unexplained failures, no loss of working programs and performance review. Repeat with unset environment and test cache reuse across upgrade. |

Use the [Goal 5 evidence](measurements.md#goal-5-results) to prefer budgeted visible bodies. The split workload retains ten hot generic calls when opaque and zero when visible. Preserve a safe opaque callable for unseen callers. Review whether to require zero concrete generic executables before rollout or allow an explicit, measured exception list. A strict no-specialization test mode can identify missing providers without changing language admission.
