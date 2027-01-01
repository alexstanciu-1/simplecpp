# SG43–SG50 shared transport and contextual construction

Doc Status: planning

Start from codex/writable-projections at 22bf684ea. Keep PHS, Runtime 2
and LLVM 2. Preserve [SG35–42](v02_shared_operation_selection.md),
the [generic contract](../metaprogramming_contract.md) and
[carrier rules](../carrier_slice.md). Leave the native port on hold.

## Gates

Paths are relative to compiler/. P means 04_analyze/prepare, L means
05_backend/lowering, and Q means tests/generic_operations.

| Gate | Decision owners and scope | Required evidence |
| --- | --- | --- |
| SG43 | Q/shared_callable_inputs.py and existing comparison helpers | Freeze ordinary, shared and explicit signatures, diagnostics and observable results for callable positions, invocation and unrelated binders. |
| SG44 | P/signature_requirements.php, operation_requirements.php, record_projection.php and call_requirements.php | Trace first divergence, ownership and the point where a physical plan commits. Separate stored, lexical and callback transports. |
| SG45 | P input, call and signature requirements, L/calls.php and field_places.php | Let closed inputs keep ordinary transport with independent symbolic providers. Preserve valid compact plans, copy restrictions and explicit specialization. |
| SG46 | Q callable and retained edit fixtures, L binding consumers | Check ordering, ownership, forwarding, collection and method combinations, prior signatures, failure and restoration. |
| SG47 | Existing expression nodes, P/record_projection.php and L field, local and result delivery | Inventory repeated representation decisions. Publish physical facts in preparation and reset them on retained edits. |
| SG48 | Q/shared_row_delivery.py and related fixtures | Compare equivalent expressions across destinations, lazy arms, replacement, cleanup and discard, preserving genuine borrow distinctions. |
| SG49 | P/prepare.php, ordinary carrier conversion, Q contextual construction tests | Resolve a unique literal payload before conversion. Verify fixed and symbolic contexts, invalid elements and checked observation. |
| SG50 | CMakeLists.txt, compiler/tools policies and planning inventories | Verify strict scans and source counts, LLVM, definitions and runtime observations. Run supported default and long suites on dev002 at 24 jobs. |

Use focused local checks before qualification. Avoid a second body pass,
implicit specialization, universal boxing or broader carrier inference.

## SG43 and SG44 evidence at 22bf684ea

A fixed function<int(int)> parameter is stored callable storage. A lexical
lambda and a compact callback parameter have different representations.
With C constrained to Equatable the unused parameter failed with
element.record_signature even for return true. A consumed invocation
failed with element.callback_shape. Discarding it failed earlier with
element.unbound_operation. Fixed callable inputs before and after the
binder failed while the ordinary and explicit controls executed.

has_callback sees the compact callback interface. The supplied owned
type instead passed local_storage but failed ordinary_parameter and had
no Element slot. Finalizing projected places then failed require_type.
Independently, settle_callable_call recognized ordinary locals alone.
This sent an ordinary parameter through compact callback admission or
the discarded-call restriction. The decision must precede operation
publication. finish commits the ordered physical places and providers.
Both direct and forwarded callers use ordinary_input_place for a fixed
place. The caller guards the retained snapshot. The callee borrows this
address, then invoke_owned protects the selected target across operands.

## SG45 and SG46 evidence

Closed callable parameters now use ordinary storage in the source map.
Owned values carry guarded handles. Fixed function pointers carry the
published target. A unary symbolic callback may need a width adapter
and a descriptor. A compact signature is retained when it covers all
obligations. Projected calls and forwarding otherwise place the adapter
at the mapped input. The binder's equality requirement remains independent
of these transports and grants no copy operation. Invocation and discard
use the same call lowering. Lexical closure capture remains separate.

The new cases include a callback before and after the equality operands,
an omitted vector place, a forwarded adapter, an independently fixed
callable and a throwing call with cleanup. Byte arguments exposed a
word load from byte storage. Named and adapter delivery now use the
published byte representation. The 39 adapter comparisons passed and
six shared adapter runs passed Valgrind. All 60 prior physical signatures
matched. Ten retained callable edits matched fresh builds with ten distinct
verified modules. The existing seven delivery edits also passed.

## SG47 and SG48 evidence

The expression owns its prepared projected delivery until reset.
Preparation distinguishes an acquired descriptor row from separately
delivered fields and a transferable local owner from a constructed
owner. Lowering still evaluates selectors, calls and local addresses.
It no longer asks record_projection to classify these producers again.
An indexed value can supply a whole snapshot without turning that snapshot
into a writable borrow. Field extraction still requires actual field offsets.

Discarded projected data results previously fell through the statement
gate for scalar or void calls. They now use the same scratch and provider
requirements as named acquisition. Whole rows use one acquisition and
split results install guards per field. No field offsets are requested
just to drop a whole result. All five focused discard programs passed
LLVM verification and Valgrind, including a lazy argument with an effectful
index and a managed string sibling.

One additional comparison exposed a separate ordinary caller defect.
After catching a failed shared call, discarding the next successful
split result crashed during field retirement. direct_delivery now gives
the split commits an initialized managed record through record_source.
The new discard_split_throw case runs one shared helper from all three
caller modes. LLVM verification and Valgrind passed with the expected
`CstopC7|managed sibling beyond inline string storage` trace.

## SG49 evidence and boundaries

Preparation resolves a literal against the collection payload of a
known nullable or checked destination. Indexed and keyed initialization
contracts and the existing applied runtime family retain responsibility
for element and key validation. The enclosing conversion publishes the
success case. No conversion was added to lowering. The original direct
literal and selected literal examples passed in all three modes.
Q/shared_contextual_literals.py covers 31 cases in three modes, including
an ordinary caller local, absence, empty success, managed text, take,
error observation and invalid elements. Five focused shared cases passed
Valgrind. Result reassignment remains illegal, a checked value still
requires observation and an empty collection cannot initialize a checked
scalar. Untyped lists are outside this rule. The minimal local SDK has no
PHS list default. The dev002 SDK publishes mixed, which works in ordinary
code and still fails with element.local_type inside a shared body. The
portable negative control uses an explicit result<int> destination.

The following boundaries are separate from choosing a literal context.

- A checked local in a projected body can still fail during preparation
  with element.local_type even using a named payload. For example,
  `$v vector<T>=[$z]; $r result<vector<T>>=$v;` inside an Integer
  generic fails before extraction. A fixed nullable vector local can
  encounter the same restriction. Return the payload in its declared
  carrier and observe it at the ordinary caller for now.
- Checked input parameters remain subject to signature availability.
  The tests preserve the unavailable specialization and unsupported
  result parameter diagnostics. Use an extracted payload as the input.
- The projected callback adapter requires one supported symbolic input
  and a signed word result. Reference transport and exact forwarding
  still require compatible addresses and signatures. Arbitrary arities
  and new ownership conventions were outside this pass.
- Direct row acquisition still requires an available provider. The
  compiler does not synthesize copies for missing capabilities or
  recover an invalidated borrow by looking up a replacement.

## SG50 verification

Both strict dependency scans covered 467 units with zero errors and
zero migration sites. Style covered 723 PHP files. Inventories account
for 208 static decisions, 175 route reasons and 1,622 live and 365
retired sites, including 21 projected delivery entries.

The first default run found a byte result regression in the pre-existing
generic callback forwarding test. Input transport reads the actual
byte. Output transport keeps the normalized word for byte returns and
uses the flag slot for Boolean returns. The focused callback program
then passed under Valgrind with the final values `259:243`. The 60
prior physical signatures still matched byte for byte.

Final dev002 qualification used the default Clang preset, PHP 8.5,
the SG34 host flag override and a freshly published Runtime 2 SDK.
All 132 default tests using the supported SDK passed at 24 jobs in
12.91 seconds. All 15 additional generic, inventory and dependency
checks passed. All 41 on-demand shared and storage suites passed at
24 jobs in 150.69 seconds. These include the 123 callable-input,
117 row-delivery and 93 contextual-literal comparisons. The scope
excludes historical emitters and the independent standalone runner.

The local preparation_cost.php sample measured a median of 1.007 ms
at 22bf684ea and 1.024 ms after the changes. Process peaks were
20,967,408 and 21,015,632 bytes. This measures preparation only.
Five dev002 preparation medians ranged from 0.635 to 0.646 ms with a
21,229,208-byte process peak. All 16 default tests above three seconds
under load passed again in isolation. Seven existing checks remained
above three seconds, including generic policy and the projection effects,
methods, ensure, generics, loop and roots tests. No test was moved.
