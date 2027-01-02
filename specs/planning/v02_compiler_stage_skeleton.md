# Stage 2 · Compiler skeleton

Doc Status: planning

Branch `codex/compiler-stage-skeleton` starts at `a4cba0c0b` on
`codex/writable-projections`. Keep Runtime 2 and LLVM 2 as the executable
baseline. Runtime reorganization and the native port remain separate.

## Working increments

Three parallel workers own preparation, lowering and LLVM 2 respectively.
Integrate each row across those directories in order. Preserve existing
entry points, pending work on failure, occurrence identity and observable
evaluation and cleanup. Prefer moving an unchanged implementation to a
live trait. Keep metadata out of the compiler's execution path.

| Step | Preparation | Lowering | LLVM 2 | Additional check |
|---|---|---|---|---|
| S01 | Inventory 41 files | Inventory 64 files | Inventory 53 files | Freeze behavior and signatures |
| S02 | Body, reset and context | Private worker and plan view | Unit state and verification | Boot and load order |
| S03 | Declarations | Function signatures | ABI encoding | Parameter order |
| S04 | Operations and capability facts | Providers and descriptors | Descriptor encoding | Provider dependencies |
| S05 | Expressions and conversions | Numeric implementation | Instruction encoding | Widening chain |
| S06 | Writable selection | Addresses and stores | Storage instructions | Replacement chain |
| S07 | Ownership and borrow obligations | Cleanup and scratch | Guard translation | Frame reuse |
| S08 | Calls and closures | Argument delivery | Callable ABI | Call chain |
| S09 | Control and returns | Regions and exits | Branches and returns | Return chain |
| S10 | Collections and iteration | Access and updates | Provider calls | Access chain |
| S11 | Shared requirements | Implementation selection | Shared definitions | No hidden specialization |
| S12 | Execution and library subjects | Task frames and services | Target primitives | Full declaration coverage |
| S13 | Reconcile | Compare retained and fresh | Verify generated modules | Qualify supported SDK on dev002 |

For each row, check syntax, inventory and affected policies, compare the
60 physical signatures and compile the inferred Unit program in ordinary,
shared and explicitly specialized modes. Require output `A21|32|A21`,
the expected definitions, verified IR and unchanged module hashes. Use
focused local checks through S12. Keep long matrices on dev002.

## Migration contract

Stage 2 labels a destination responsibility. Existing code may still perform
work assigned to another stage. MigrationPending identifies the Stage 3
slice. For each slice first make the mechanical move and verify parity,
then transfer the decision, delete duplicate paths and reverify. Never
use a label as evidence that a responsibility has already moved.

M01 infrastructure, M02 types, M03 operations, M04 generics, M05 functions,
M06 expressions and conversions, M07 assignments and destinations, M08
storage and ownership, M09 calls, M10 control, M11 returns and exceptions,
M12 collections, M13 closures, M14 execution and M15 final consolidation.

Use the same prepared occurrence for concrete and symbolic operations.
Semantic_Requirements should reference resolved facts on existing nodes.
Lowering settles Physical_Plan from those facts and the current binding,
including descriptors, source-to-physical mappings and live intervals.
Expose existing data by reference where possible. Avoid a second body walk.
LLVM 2 consumes structured_unit and validates physical consistency. Publish
only successful generations and revalidate dependencies after edits.

## Stage 2 inventory and review

The three directory guides cover [preparation](../../compiler/04_analyze/prepare/README.md),
[lowering](../../compiler/05_backend/lowering/README.md) and
[LLVM 2](../../compiler/05_backend/emit_llvm_2/README.md). Generate the current
file and method map from the working tree. No cached copy participates in a build.

```sh
python3 -B compiler/tools/check_stages.py --inventory
python3 -B compiler/tools/check_stages.py --actions
python3 -B compiler/tools/check_stages.py --sdk build/clang/runtime2-sdk/current
```

The lexer records the declaration that owns each helper, including trait
methods and free functions. Action attributes declare input and output.
An explicit method migration slice overrides the declaration default.
The checker rejects unknown vocabulary, missing owner metadata, partial
actions, duplicate action names within a stage and incompatible stage
contracts. The SDK check loads the published compiler without attribute
discovery, then instantiates the attributes in a test process and follows
trait composition from classes. Neither check can prove semantic equivalence.

| Stage | PHP files | Types and traits | Named functions and methods | Actions |
|---|---:|---:|---:|---:|
| Preparation | 64 | 105 | 808 | 83 |
| Lowering | 76 | 292 | 1,583 | 55 |
| LLVM 2 | 63 | 65 | 566 | 28 |

These are five linked migration examples. Each row identifies real decision
sites. A label does not imply that every producer executes that exact method.

| Action | Preparation | Lowering | LLVM 2 |
|---|---|---|---|
| integer_widen | Preparation_Conversions::conversion | Lowered_Numeric::convert_word | Llvm2_Instructions::integer_widen |
| replace | Preparation_Assignments::write | Lowering_Assignments::replace_fields | Llvm2_Buffers::transfer |
| call | Preparation_Calls::call | Scalar_Calls::call | Llvm2_Calls::emit_call |
| return_value | Preparation::return_conversion | Lowered_Returns::return_value | Llvm2_Control::leave |
| collection_access | Preparation_Collections::prepare_index_read | Lowered_Collections::provider_slot | Llvm2_Buffers::leaf |

### Source excerpts

The current occurrence reaches the existing optional shared collector
through [Semantic_Requirements](../../compiler/04_analyze/prepare/semantic_requirements.php).
M04 still has to separate physical selection from this publication.

```php
#[Action('publish_input')]
#[Consumes(Contract::SEMANTIC_FACTS)]
#[Produces(Contract::SEMANTIC_OPERATION)]
private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
```

[Physical_Plan](../../compiler/05_backend/lowering/lowering.php) is a
get-only interface implemented by scalar_function. The signature below
borrows the current object. It does not freeze the referenced data.

```php
public scalar_signature $signature
{
    get;
}
```

The [LLVM call encoder](../../compiler/05_backend/emit_llvm_2/calls.php)
still has implementation details that M09 should transfer to lowering.

```php
#[Action('call')]
#[Consumes(Contract::PHYSICAL_CALL)]
#[Produces(Contract::LLVM_IR)]
private function emit_call(scalar_instruction $step, string $id): string
```

### Verification evidence

S01 froze the inferred Unit program. S02–S13 reproduced the same LLVM
module hashes and 60 signature observations at each increment. A separate
token comparison accounted for all 2,954 original named implementations,
ignoring comments, attributes and owner placement and expanding the three
extracted renderer helpers. This is a migration check against the starting
revision. The ongoing gates are the inventory, wiring and behavior tests.

The policy ledgers follow the relocated methods. Their 256 static decisions,
174 route reasons, 1,748 live entries and 377 retired entries remain accounted
for. Both strict dependency checks passed. Nine retained frame edits matched
fresh compilation with nine distinct LLVM units verified.

### S13 qualification

On dev002 with PHP 8.5 and 24 jobs, the Runtime 2 SDK default selection
passed 149/149, including the new wiring check. Supplemental inventories,
policies and preparation checks passed 16/16. The on-demand shared and
storage LLVM 2 selection passed 51/51 before the final test-only wiring
addition. The compiler source was unchanged for the subsequent default
rerun. The retired backends and runtimes were excluded.

Sixteen slower default tests were rerun individually across the two runs.
Seven existing tests still exceeded three seconds in isolation, the generic
policy case and six projection cases (effects, methods, ensure, generics,
loop and roots). No suites were moved or timeouts changed in this pass.
Five preparation probes reported medians between 0.634 and 0.642 ms and
a process peak of 21,660,872 bytes. These are preparation-only observations.

S13 leaves all 15 migration slices pending. The first transfer should trace
one occurrence through the three real consumers and remove the old decision
only when the new owner has evidence for the same behavior and invalidation.
