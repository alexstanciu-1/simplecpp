# C03 Expression values and instruction selection

Doc Status: planning

Baseline eafdf1dfe on codex/compiler-stage-skeleton. PHS, Runtime 2 and
LLVM 2. Preserve ordinary, shared and explicit compilation, C01 settlement,
C02 physical input maps, evaluation order, failure and ownership. No second
body traversal. Keep the existing AST, live guards and lightweight words.

## Ownership and sequence

P denotes compiler/04_analyze/prepare, L compiler/05_backend/lowering and
E compiler/05_backend/emit_llvm_2. The semantic, physical and LLVM agents
own those areas respectively. Integration owns tests, wiring, policy audits,
cross-stage review and one verified commit per increment. Move existing
logic first, then settle the responsibility within the same increment.

| Step | Files and decisions | Commit gate |
|---|---|---|
| C03.1 | Freeze the three inventories and register tests/generic_operations/shared_expression_resolution.py in CMakeLists.txt. | Three modes, definition counts, output, failure and verified IR. |
| C03.2 | P/expressions.php, operators.php, conversions.php, storage_effects.php and existing expression_use in 03_parse/structures/abstract.php. Map each occurrence and its destination to read, borrow, select, construct or discard. | Context, void, reference and destination diagnostics, effect order and retained facts. |
| C03.3 | L/physical_value.php, expressions.php, elements.php, carriers.php and cleanup.php. Keep scalar words compact, refer to existing ownership evidence for richer storage. | Scalar and projected reads, snapshots, managed and borrowed delivery. |
| C03.4 | L/physical_binding.php, physical_resolver.php, numeric.php and selection.php. Select by operation and actual execution guarantees. | Narrow and mixed arithmetic, shifts, comparisons, updates, predicates, faults and binder order. |
| C03.5 | P/conversions.php and L/conversions.php, numeric.php, carriers.php. Share execution for equivalent explicit and implicit conversions. | Nested casts, checked ranges, effects, failure and retained edits. |
| C03.6 | L/instructions.php, scalar_ir.php and E/instructions.php, numeric.php, descriptors.php, generators.php. Bind checks and overflow before target encoding. | Inspect lowered instructions, flags, guards, descriptor calls and verified LLVM. |
| C03.7 | L/selection.php, expressions.php, calls.php, elements.php, carriers.php and cleanup.php. Compose delivery through existing regions and guards. | Lazy arms, named and inline values, rollback, finalizers, destructor traces, Valgrind and retained recovery. |
| C03.8 | Stage guides, inventories, dependency policies and test registration. Review three remaining M06 actions and outstanding exceptions. | Default suite at 24 jobs, shared and storage matrices, policy scans and measurements on dev002. |

Use focused local checks through C03.7. Preserve the 60 signature controls
and review any changes to the Unit IR baseline. C04 owns general destination
and lifetime consolidation. Keep Runtime 2 library work separate.

## Decision inventories

* [Semantic producers](v02_expression_semantics.md)
* [Physical resolution](v02_expression_physical.md)
* [LLVM encoding](v02_expression_encoding.md)

## Evidence

### C03.1 Baseline

All 15 focused comparisons passed with verified LLVM and expected definitions.
The inactive arm produced no mark. Ordered operands printed M2M35 and a
fixed int32 compound alongside T printed M39. Discard retained M22. The
int8 sum printed 14 and out-of-range conversion failed in each mode with
integer_cast_out_of_range. The staged SDK needs the numeric module for narrow
bindings. Stage publication, retained graph edits, both strict scans, the
60 signature observations and 12 Unit module hashes matched C02.8.

### C03.2 Prepared requests

The consumer selects a transient request. Initialization, by-value parameters
and returns request construction. Destructuring retains its original read.
Selection joins and mutation snapshots share the use queries. No demand field
is stored on a producer. Lowering continues to read the settled permissions.
The strict dependency check identified a repeated destructuring classification,
now computed once. The mixed reference and destination probe printed M2M249
in all three modes. Reset, reprepare, composed selection edits, both strict
scans, visit counts, signature and Unit IR baselines passed. M06 has two
pending actions.

### C03.3 Compact physical reads

Lowered_Physical_Value captures immediates, existing words, places, fixed
fields and descriptor projections. A carrier comparison now passes its
captured operand directly to conversion and reuses the preflight layout.
It no longer installs a temporary source-to-slot map. One physical ABI
allowance moved with its read and one repeated carrier check was retired.
Six row comparisons passed, including a second-binder byte next to a fixed
word and managed text. Snapshot output ended in 255|0|new and passed Valgrind.
The horizontal peers fixture printed Rok in both visibility modes, including
an RHS mutating an optional left operand. All eight modules verified. Both
strict scans, retained graph edits, signatures and Unit hashes passed.

### C03.4 Select arithmetic by execution domain

A fixed sum of two marked words used plain add only in the enclosing shared
function. The new IR assertion failed on that baseline. The resolver now
uses the execution domain for binary, unary and update primitives and keeps
each operation's own capability. Fixed signed words retain the native
overflow contract. Projected arithmetic uses plain arithmetic before width
restoration. Integer comparisons follow the prepared numeric predicate.
The 12 Unit modules were compared to C02.8. The only instruction differences
were add and mul nsw flags, including removal of nsw for a projected update.
This is the reviewed baseline for subsequent steps. No signature changed.
All 27 value, integer and operation comparisons passed, including shifts,
out-of-range faults and inactive effects. Signed and unsigned predicates,
Equatable, comparison chains, mixed narrowing, both strict scans, retained
graph edits and resolver checks passed. The function-wide arithmetic
decision was retired from the inventory.

### C03.5 Conversion delivery

Lowered_Conversions consumes the prepared conversion after one capture.
Boolean normalization and checked integer delivery now have one execution
path each. Authored result and split payload conversion share formatting
and numeric delivery while preserving the distinct error and presence tests.
The two dependency allowances followed word_operand. All nine comparisons
passed, including the 255/256 boundary, ordered effects and lazy truth.
Ten cast edits matched fresh builds. Default and shared carrier probes
printed A7|B8|1|1.5|42 or E followed by carrier_no_value on failure, with
16 verified modules. Both strict scans and the C03.4 IR baseline passed.

### C03.6 Typed instruction selection

Widths are fixed or parameter-backed and carried separately from evaluated
operands. Construction rejects missing widths, unexpected widths, projected
casts and wrong arity. The structured optimizer consumes the same contract.
Boxed tag alternatives now bind comparison predicates, quotient choices,
shifts and floating operations in lowering. A shared predicate-by-kind
helper avoids a new concrete type query. LLVM encodes runtime width loads,
checks before shifts and conversion, ordered floating comparisons, and
common generator and ordinary arithmetic. No scalar IR is synthesized
inside LLVM emission.

Stage publication, both strict scans, Unit hashes, signatures and the seven
focused shared operation and conversion probes passed. M06 has 12 verified
actions and none pending. With the opt-in boxed
profile (private-boxed-packed-history-proof-v1), four
arithmetic and three ordering traces matched with nine unchanged verified
modules. Generator arithmetic printed 7|4|15|3 and division by negative
zero still failed with division_by_zero.

### C03.7 Composition and rollback

scoped_word captures the scalar while its original receiver and arguments
remain live. Discarded mutations require no result slot. Match and ternary
arms use write_conditional, with separate Elvis and selected-reference
handling. Two syntax dependency allowances were reduced. Fifteen branch and
lifetime comparisons passed. Four shared traces passed Valgrind, including
M4XD4stop6 for a later argument failure and M4FD4cancel for a cancelled
pending return. All 16 cast edits matched fresh compilation with 14 distinct
verified modules. The fixture checks that the operator edit changes emitted
code and repair restores the original product. C02 written order, strict
inventories, signatures and the reviewed C03.4 Unit IR baseline passed.
