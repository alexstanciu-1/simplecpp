# OpenM3 data models

Doc Status: planning

Unscheduled. These topics came from [item 7 of the PHS application
review](v03_application_language_review.md#7-data-models--unscheduled).
None is a v0.3 requirement.

OpenM3 generates the model from its declarations. Start there for behavior,
storage layout and optimization. The generator can specialize code for a
particular model, selector or operation. Keep persistence policy in OpenM3.
Consider a general Simple C++ feature if a concrete example exposes a limit
in expressiveness, safety or measured performance.

## 7.1. Supplied properties

For an existing invoice, assuming the save selector includes TaxRate,
preserve three distinct requests.

| Generated model operation | Intended update |
|---|---|
| Omit TaxRate | Leave the stored value untouched |
| `$invoice->set_TaxRate(null)` | Store SQL NULL |
| `$invoice->set_TaxRate(0.0)` | Store zero |

The invoice sample already generates setters and a supplied-field bitmask.
In a reduced Debug test, `$invoice->TaxRate = 0.0` changed the value but
left `orm_has("TaxRate")` false on a fresh object. Both setter calls marked
the field supplied. Decide whether to restrict direct writes or offer an
assignment hook if ordinary property syntax becomes important.

## 7.2. Change tracking and previous values

Start with a stored name of Alex. Set it to John, then back to Alex.
The field was supplied and changed during editing. Its final value equals
the original. Decide which fact drives an update, validation or audit entry.
Generate separate supplied and changed flags where useful. Capture the old
value on the first edit only for fields that need history. Test failed saves,
retry and when a successful commit establishes a new baseline.

## 7.3. Partial loading

After selecting `Customer.{Id, Name}`, what should reading Email do?
Distinguish unloaded, loaded null, loaded empty string and a populated
address. An explicit clear is a write and can occur even before a read.
Keep loaded and supplied state independent. Compare generated checks,
explicit load-state queries, default reads and lazy fetching. Check whether
reading an unloaded field can accidentally cause a later write or hidden I/O.

## 7.4. Collection mutations and relationships

| Example | Decision for the generated writer |
|---|---|
| `$invoice->Items[] = $item` | Insert a new item or associate an existing one |
| `unset($invoice->Items[2])` | Remove locally, unlink or delete |
| `$invoice->Items[0]->Quantity++` | Track a child edit independently of membership |
| `$invoice->Items = []` | Distinguish empty input from explicit replacement |

These are application intentions to test. A property setter alone cannot
observe every edit through a collection or child alias. Compare generated
add, unlink and delete methods, specialized collections, mutation hooks and
membership snapshots. Load a filtered subset, append one item and save by
merge. All unseen siblings must survive. Test explicit replacement separately.

## 7.5. Construction, hydration and serialization

| Input or output | Behavior to check |
|---|---|
| Application construction | Apply defaults, record supplied inputs and validate |
| Database hydration | Establish loaded values without recording user edits |
| JSON patch with only `{"Email": null}` | Clear Email and preserve omitted Name |
| Serialization | Choose declared, loaded, supplied, changed or selected fields |

Generate distinct entry points where these policies differ. Test the same
record through each path, including a failed conversion. See the language
rules for [typed data initialization](../data_initialization.md).

## 7.6. Computed and virtual properties

Compare a generated `$invoice->calculateTotal()` with the desired read
`$invoice->Total`. Define behavior when only some items are loaded.
If caching is useful, test invalidation after quantity changes, membership
changes and edits through another reference. Consider property hooks for
syntax only if generated methods leave a concrete usability problem.

## 7.7. Validation and invariants

A negative price can be checked in one generated setter. An invoice date
range may require both dates to be assigned before validation. Decide which
checks run on assignment, after hydration and before saving. Test a valid
two-field edit with an invalid intermediate state and return errors with
the affected model paths.

## 7.8. Dynamic access and reflection

A form receives a field name such as `"Email"` at runtime. A prepared
selector already knows its fields. Compare a generated name lookup and
typed setter dispatch for the form with direct generated access for the
selector. Reject unknown or unwritable fields and preserve conversion and
tracking rules. Measure generated code size, build time and runtime cost
before adding broader reflection support.

## 7.9. Object identity and equivalence

Load customer 123 twice. Check shared object identity, equality of selected
values and persistent record identity separately. Define the scope of any
identity map. Test two paths in one read, separate reads with different
projections, two unsaved customers with no ID and merging a fresh read into
an edited object. Preserve pending edits and avoid treating missing IDs as
evidence of shared identity.
