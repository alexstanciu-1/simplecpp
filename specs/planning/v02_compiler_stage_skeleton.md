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
