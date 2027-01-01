# SG67–SG74 compositional value delivery

Doc Status: planning

Starting point cfd5e9d5d on codex/writable-projections. PHS with Runtime 2
and LLVM 2. Keep the existing AST, operation preparation, explicit
specialization and source-to-physical mapping. Follow the generic,
expression evaluation and intrinsic buffer contracts.

| Phase | Change and owner | Acceptance |
| --- | --- | --- |
| SG67 | Inventory the first divergent decision in preparation and lowering | Compare local, inline, typed call and whole Element routes on the staged baseline |
| SG68 | Publish owner acquisition through existing projected delivery | Preserve source evaluation, borrowing and descriptors |
| SG69 | Reuse acquisition in local, assignment, call and return paths | Verify field copies, selections, mutation isolation and cleanup |
| SG70 | Propagate contextual typing through alternative expressions | Compare ternary and match across destinations, invalid elements and lazy arms |
| SG71 | Bind complete record values and their members on demand | Compare identity and typed helpers, verify layout, member order and rollback |
| SG72 | Separate pending result protocol from independent owner lifetimes | Check return, throw, cancellation and nested cleanup |
| SG73 | Qualify buffer geometry and owner providers | Check wide and inline layouts, supported copy operations and limits |
| SG74 | Reconcile policy inventories and verify retained recovery | Focused local checks, supported SDK defaults and shared/storage matrices on dev002, publish and verify |

The baseline rejects a field copied into a local with element.owner_initializer
while direct argument delivery succeeds. Whole identity delivery of a Unit
with text and vector fields lacks a physical binding. An unrelated local in
a finalizer triggers element.protected_return even for return 2. Ordinary
typed locals lose literal context through ternary and match. Forwarded
buffer fields with inline capacity or wide counters fail element.owning_argument.

## SG67–SG69 ownership

The baseline accepted a selected pair of field reads but rejected a
direct field initializer. Assignment from a field, another named local
or a literal failed earlier at element.collection_assignment. The first
14 differential programs all passed in ordinary and specialized callers.
Only four shared controls passed on the baseline.

The source publishes value_delivery::copy for an existing storage path.
The preparation of a local, an independent argument, a replacement or a
return now uses acquire_owner for projected owners. Argument acquisition
still requires identity and a copy provider. An extracted carrier must
match the exact destination payload. A local may transfer its owner on
a terminal return. A field acquisition keeps the originating owner live.

Lowering replaces the complete projected local using replace_element.
The existing header addresses remain valid. The selected RHS is acquired
before commit and the old owner survives failed construction. The new
rollback control observes 3stop|8|A12. The attempted copy reached 3,
the old destination stayed at 8 and the caller kept its original record.
Independent borrowed parameter places do not establish an owned local.

## SG70 expected construction

The literal preparation and lazy arm preparation share literal_context.
An unambiguous collection or its nullable or checked payload can supply
construction context through nested ternary and match alternatives.
Ordinary type joining, element conversion, result observation and
selected storage rules still apply. The selected arm publishes the
physical owner before its outer declaration or call consumes it. The
condition and selected producer execute once. Bad elements, wrong keys,
result reassignment and unsupported checked parameters remain negative
controls. Ordinary keyed ternary and match probes both printed 1.

## SG71 whole products

A split data parameter now has a canonical whole-record binding as well
as its field paths. A locally constructed application can also become
a demanded temporary before the call edge fixes its mapping. The generic
binding substitutes the application, validates its product contract and
propagates the physical requirements through forwarding. Only demanded
providers enter the ABI. Existing checks still validate concrete offsets,
copy, retirement, member identity and frame capacity.

A record field and the result can have the same canonical type. The
result constructor is chosen by its destination role, even when a field
descriptor is found first. The field-return test checks that modifying
the returned collection preserves the caller's original field.

A whole argument can come from independent places, a typed split call,
another whole call or a lazy selection. construct_row directs the live
alternative into one guarded aggregate. Each completed member has cleanup
until the row takes ownership. The selected identity trace FCAFA22|A12
checks both choices and one invocation of the selected copy helper.

## SG72 pending completion

A local owner's presence no longer rejects a pending return. The
signature validates the actual saved result and the handler reserves
extra storage for an owned result. Local cleanups keep their own scopes.
Scalar returns, local creation in the finalizer, nested finalizers, a
throw in the callee and cancellation in the finalizer have separate
controls. Suspension and unsupported pending protocols remain guarded.

## SG73 buffer layout

Buffer fields with fixed headers use the physical owner width for their
counter policy. An inline field charges the concrete snapshot to the
shared frame. Its element range, copy capability and capacity must be
available. No change to the compact header definition or frame limits
was needed. Two identical inline fields require two snapshots. Capacity
127 for int64 fits the tested pair. Capacity 128 exceeds the budget and
retains plan.record_provider in shared mode. The other modes succeed.
The spill and managed text cases check heap growth and inline lifetimes.

## SG74 qualification and boundaries

The new value suite has 72 comparisons. The context suite has 78,
including 12 expected diagnostics. Seven additional buffer cases add
21 comparisons, including one expected shared layout rejection. In
total this pass adds 171 comparisons, 158 executable and 13 negative.
The executable cases verify LLVM and check outputs and definition
counts. The 60 physical signature controls matched byte for byte.

Seventeen focused shared cases passed Valgrind with definite and indirect
leaks treated as errors. They cover self-contained argument acquisition,
replacement rollback, identity delivery, selected and forwarded calls,
pending cleanup and buffer storage. An extra composition probe used a
managed filename and a vector in Unit with both int and string elements,
copied the field, appended privately and selected a record through
identity. It printed 221221 with one shared definition each of probe,
leaf and id, passed LLVM verification and Valgrind, and matched the
explicit control.

The permanent input-fields sequence changes member order and use with
an unchanged caller, fails and repairs the program, and verifies operand
origins. Eight edits matched fresh compilation across ten distinct LLVM
units. A separate local version passed the record through identity in
the unchanged caller with ten distinct verified units. Eight further
edits alternated ternary and match, introduced and removed pending
returns, failed and recovered, and moved a declaration into the
finalizer. These matched fresh builds across eight distinct LLVM units.

The supported dev002 qualification follows SG66. The default Clang
preset published the Runtime 2 SDK using PHP 8.5 and the host flag
override. At 24 jobs all 141 SDK defaults passed in 14.84 seconds.
All 15 supplemental checks passed after reconciling the policies and
inventories. Three checks in the initial run saw unfinished inventories.
The local and dev002 compiler, test and policy files matched by checksum.

All 47 on-demand shared and storage suites passed at 24 jobs in 166.96
seconds. All 17 slower defaults passed in isolation. The same seven
pre-existing suites as SG66 remained above three seconds. No tests
moved. Five dev002 preparation medians ranged from 0.618 to 0.641 ms
with a 21,327,656-byte peak.

Both local strict scans checked 467 units with zero migration sites or
errors. Style passed on 723 PHP files. The inventories cover 232 static
decisions, 174 generic route reasons, 1,678 live and 375 retired sites
with zero location drift. The preparation sample measured 1.052 ms on
the baseline and 1.043 ms after, with process peaks of 21,035,728 and
21,048,544 bytes. These are frontend samples only.

### Scope

The supported owner acquisition paths reuse the existing descriptors.
This does not grant source-level borrowing of a detached value, implicit
checked argument extraction, copying without the required capability,
or new pending result protocols. Selection context is for unambiguous
collection construction. A typed local remains useful when there is
no unique destination. Checked result assignment and invalid element
conversions retain source diagnostics. Returning from a finally block
itself remains a source error.

A helper declared to return vector<U> with only throwing paths originally
reached element.record_signature. The declared result now supplies its
constructor at signature finalization even when no successful return
publishes it. Both the conditional and always-throwing rollback fixtures
preserve the old destination. The latter prints 9stop8 in all modes.
The current frame budget remains binding for inline products. No new
heap fallback or specialization is implicit.

### Compiler excerpts

The call boundary uses the same acquisition proof as other consumers.

```php
return $this->acquire_owner($arg, $type, argument: true);
```

A selected whole record is built only along the live arm.

```php
$this->write_conditional($argument, fn(ast_expression $arm) => $this->construct_row($row, $arm));
```
