# SG28–SG34 shared input conventions and operation composition

Doc Status: planning

Branch `codex/writable-projections`, baseline `542096bb6`. See the
[previous delivery review](v02_shared_delivery.md), [decision inventory](v02_shared_delivery_inventory.md)
and [generic contracts](../metaprogramming_contract.md). Runtime 2 and LLVM 2
only. Keep the native compiler port on hold. Each phase gates the next.
Reserve full qualification and sustained measurements for dev002.

## Design

Prepare the operation once. A source input can contribute zero, one or
several physical places. Keep source evaluation, conversion, ownership and
cleanup obligations even when no storage crosses the call. Identify each
projected place by source position and field path, retaining its binder,
mode, width and address policy. Hidden results, services, descriptors and
writable overrides are separate. A real method receiver is explicit.
Collect demand before finalizing a convention. Reuse record_projection and
shared_generic_plan through signature generation, argument staging, body
binding, forwarding, cleanup and incremental publication. Verify agreement
before LLVM emission. No silent specialization, padding or second AST walk.

Reordering declarations and corresponding arguments, inserting an unrelated
parameter or deleting an unrelated read must preserve validity and observable
behavior, subject to written evaluation order. Compare ordinary, default
shared and explicit control bodies. Verify outputs, stored and untouched
values, diagnostics, opt verification and actual definition counts. Check
retained changes, failure, deletion, repair and fresh equivalence.

## Phases and verification

Paths below start in compiler/. P denotes 04_analyze/prepare, L denotes
05_backend/lowering, E denotes 05_backend/emit_llvm_2, Q denotes
tests/generic_operations.

| Phase | File owners and work | Gate |
| --- | --- | --- |
| SG28 P0 | L/function.php, elements.php and field_places.php. Use projected binding once and check consistency. Q/shared_input_mapping.py and shared_delivery_edits.php, root CMakeLists.txt. Resolve layout units from the manifest entry. | Separate commit. Original and reversed orders, used and unused inputs, fixed vector, hash, float, nullable, struct and word results. No notices or invalid stores. Check both manifest layouts. |
| SG29 | P/signature_requirements.php, record_projection.php and shared_generics.php. L/scalar_ir.php, scalars.php, calls.php and field_places.php. Distinguish genuine receivers from positional shortcuts and consolidate the physical mapping. | Reorder mixed inputs and binders, insert unrelated leading parameters, compare methods and free functions, exercise nested forwarding. |
| SG30 | P/call_requirements.php and storage_requirements.php, L/function.php, calls.php, elements.php and cleanup.php. Separate evaluation from incoming storage and private copies. | Neither, either and both used, gaps, split inputs, aliases, named and omitted arguments, throwing conversions, destructor order and use-only edits. |
| SG31 | P/input_requirements.php and storage_requirements.php, L/collections.php, field_places.php and expressions.php. Pair prepared read and write with a retained typed key. | Prefix, postfix, compounds, single evaluation, misses, explicit insertion, aliases, narrow widths and failure before commit. Preserve live-borrow and invalidation rules. |
| SG32 | types/resolution.php and carrier.php, P/element_provider.php, record_projection.php, L/returns.php and E/nullable.php. Resolve active payload layout and lifetime recursively. | Fixed and symbolic nullable and checked vectors, presence, errors, forwarding, copy, move, cancellation and exactly-once retirement. |
| SG33 | A. P/input_requirements.php, call_requirements.php, prepare.php, L/callables.php and calls.php. Separate entry defaults from captures. B. P/generics.php, record_projection.php, shared_generics.php and L/field_places.php. Bind nested temporary owners independently of result and origin. | Supplied and omitted defaults, mixed signatures, split row parameters and captures, local vector literals and append, outer body and lexical worker, managed siblings and escape negatives. |
| SG34 | Q comparison and edit fixtures, compiler/dependencies.php, tools policies, inventories and CMakeLists.txt. | Recheck nested calls, input demand and return edits, provider removal and repair, IR and behavior, strict checks and preparation cost. Full dev002 qualification at 24 jobs. |

## Baseline and confirmed boundaries

The caller placed the scalar 2 in a slot and passed its address as p0.
The callee bound source 1 to p0, then tried to initialize it from nonexistent
p1. The ordinary result route exposed this second initialization. Clang and
opt-18 rejected the vector examples and fixed hash, float, nullable integer
and struct variants. Reversing the parameters or reading both inputs passed.

Other reproduced boundaries include shared keyed increment, decrement and
compound update, open nullable and checked vector signatures in both generic
modes, defaulted symbolic closure entries and a mixed defaulted entry also
failing ordinary compilation. Forming a vector of rows from a row parameter
failed inside and outside a closure. Empty construction plus append reached
element.local_owner, while a vector of the captured field reached
plan.temporary_binding. Keep these stages distinct. Other observations in
the previous inventory remain candidates until independently reproduced.

## SG28 evidence

Projected bodies now bind physical places once. The second ordinary scalar
initialization loop no longer writes through the incoming address. Both
ordinary and descriptor results use the projected input count. Binding
checks the count, input mode and source identity before body emission.

All 37 input comparisons passed without stderr, including the default SDK
smoke. The six previously invalid shared bodies verified with opt-18 and
no longer read p1 or store through p0. The vector remained 1 in every
comparison. Delivery, callable and result publication checks matched fresh
builds across 15, 15 and 10 edits. Shared layouts verified. Manifest lookup
uses the published entry and same-module sibling. A prefixed replay with a
decoy module passed. Removing either source or the entry failed the check.
Both strict dependency scans, route and retirement inventories and style
passed. Full qualification remains the SG34 gate.

## SG29 mapping and receiver review

The projection now publishes the ordered places and the source-to-place
lookup together. Installed contracts rebuild the lookup from the same
ordered data. A whole reference can be absent while the source still has
projected members. Ordinary and descriptor results consume the same
physical view list. The IR builder rejects a projected address used as a
plain incoming value, including a declared address that happens to have
the wrong source ordinal. The layout fixture checks both invalid stores,
installed round trips, gaps and split inputs.

The original buffer-first convention failed for an independent value
binder and for its local copy. Moving the buffer last compiled both.
The first buffer could also suppress the provider for a binder used only
by a result cast. A single-provider convention must establish that it can
supply the operation before using the positional shortcut. An authored
method receiver retains its own identity.

SG29 passed 42 executions across ordinary, shared and explicit modes,
including the result-only binder. The 60 prior descriptor signatures
matched. The mapping, installed layout, retained delivery and member
checks, strict dependency scans, both inventories and style passed.

## SG30 argument and parameter lifetimes

A fixed by-value record with an authored destructor and plain fields
originally retired in both caller and callee. Removing the callee drop
alone delayed destruction past the enclosing echo and still destroyed
a parameter when a later argument threw before entry. The caller now
initializes independent plain storage and the callee arms destruction
on entry through the mapped whole input. Managed snapshots retain their
existing guards. Borrowed and split inputs gain no parameter drop.

The retained fixture changes a pair from unused to left, right and both.
The middle transition keeps arity unchanged and must change the caller's
field address. Thirteen retained/fresh transitions and ten distinct LLVM
units passed, including bad field, deletion, repair and demand removal.

Named arguments bind against the declaration, including inference from
the first declared input. Evaluate written operands in source order and
supply omitted closed defaults in parameter order, also when forwarding.
Defaults that depend on the binder still need a construction contract.
All 84 focused comparisons passed across the staged revisions. These
include two runtime failures with exact diagnostics, producer effects
for omitted split inputs and aliasing. Four representative lifetime runs
passed Valgrind. The 20 shared parameter and 18 argument place controls
passed. Adding omitted-default edits brought retained checks to 16
transitions and 12 distinct verified units. Strict scans, style and both
inventories passed. A shared fixed nullable input with or without a
default still rejects at element.record_signature. Track this under SG32.

## SG31 keyed updates

A prepared read and matching write establish the operation for either
kind of index. Selected arms consume their own prepared write. Lowering
snapshots the key once in the declared input representation, checks
presence before evaluating the RHS and commits through the owner. A
removed key fails replacement. Only an inserting operation can create
an entry. The conditional form uses the saved key for its position
probe and its continuation. The common storage root check admits a
writable parameter and retains readonly and iteration checks.

The original example prints 33. Fixed narrow keys needed a child path
for their actual stride. A discarded grouped byte counter on a miss also
exposed a concrete-only restriction. All 102 comparisons passed across
the focused runs, including byte wraparound, negative int16 keys,
borrowed key changes, alias removal, throws, misses and skipped fallback.
Nine representative programs passed Valgrind. Collection controls,
60 existing signatures, inventories, strict scans and style passed.

## SG32 carrier composition

Keep the ordinary indirect result. Derive a result_payload path for the
compact owner inside a nullable or checked result. At substitution,
recheck the concrete carrier's lifetime and transport permissions. Only
a present payload reaches its descriptor. An absent nullable reserves
the published header sentinel. A checked failure owns its error. Saved
and pending carriers use this same layout, including nested finalizers.
Copies acquire independent storage and moves clear the consumed header.

The 39 cases across three modes passed over focused runs. Rechecked
11 symbolic and four relay cases, 22 composed results, nine pending
controls, 16 input edits and the 60 signature comparisons. Valgrind
covered saved relays, explicit moves, normal delivery, cancellation
and managed payloads. Invalid borrow moves and post-move reads still
fail. Closed nullable word and qualified compact nullable parameters
now use their ordinary storage. A checked vector parameter remains
outside the source result sites in all modes. Extract a successful
vector before passing it. Whole checked results still require their
normal take or observation protocol.

## SG33 callable entries and temporary owners

Lexical entries preserve the prepared slot order, omitted defaults and
conversion checks independently of capture storage. Symbolic Integer
defaults are checked for the actual binding even when overridden.
Erasing defaults through an owned callable remains invalid. Supply a
non-defaulted wrapper if an escaping caller needs a fixed signature.

Applied locals publish their own owner and child bindings. A lexical
worker receives the required descriptors and split member addresses.
A nested relay uses the fixed provider for a string sibling. Increment
and decrement reuse the width-normalized member value, avoiding a second
24-byte temporary in the two-binder row case. The frame limit stays at
2,048 bytes. Compound assignment still checks the destination range.

All 57 default and 51 temporary-owner comparisons passed, including
managed siblings, direct and lexical construction, saved copies, the
nested relay, narrow wraparound and unchanged source state. Valgrind
passed for the relay and two-binder cases. Rechecked the 60 signature
baselines, both strict scans, inventories and style.

## SG34 qualification

On dev002 the default preset registered 124 tests that invoke the
Runtime 2 SDK. All passed at 24 jobs. Enabling on-demand registration
added 31 shared matrices, the general comparison matrix and three
storage-effect suites. All 35 passed at 24 jobs. The seven new groups
cover 490 comparisons including the visibility replay. The remaining
default registrations include retired targets. Do not interpret these
results as a run of all 1,242 registrations. The host has Clang 18
and no libc++ installation. Configure with the default preset and
override CMAKE_CXX_FLAGS to omit -stdlib=libc++ for CMake's host probe.
Build only scpp_runtime2_sdk. Use PHP 8.5 for the SDK and its subprocesses.

The two strict scans and the other 13 applicable generic, inventory and
scanner checks passed on that SDK. The boxed and cooperative catalog
registers 11 additional reviewed type references. Keep the metadata-only
vector test on the checkout catalog, where it passed. A standalone
catalog supplies its vector through source and cannot run that first
metadata-only case. All 60 existing signatures matched the baseline
byte for byte. Input, callable, delivery, result and owner fixtures
matched fresh builds through 63 edits. Seven expected failures preserved
the prior publication. Input, callable and delivery verified 12, 12
and 16 distinct modules respectively.

In a focused local comparison of preparation_cost.php, median preparation
was 0.980 ms at 542096bb6 and 1.005 ms here. Peak memory rose by 37,184
bytes. Five dev002 runs of the current compiler had medians between
0.626 and 0.647 ms. These are preparation samples only.

Reconciled three stale controls. The baseline already stored 4 for
twice(2) through an indexed field and printed N14O for a lexical closure
with a captured scalar and an owner input. Check these observations
directly. The trailing-binder fixture needs two concrete definitions
for same and one shared pick. Request specialization explicitly on
same. Unannotated same<A,B,C> with only C constrained to Equatable
still declines in signature preparation with element.no_element.

The three retained edit tests that exceeded three seconds under load
ran in 1.81–1.99 seconds each in isolation. On dev002 23 representative
shared programs also passed opt-18 verification and a second execution
with AddressSanitizer instrumentation and leak detection. They cover
all seven groups, including the P0, throws, pending owner delivery,
narrow updates and by-value row capture.

### Separate limits confirmed at both revisions

A large inline hash value can exceed the existing provider budget.
The following example reaches plan.record_provider in RuntimeHash::put
before any user merge helper runs.

```php
struct Large {
    public buffer<string,85> $left;
    public string $tail;
    public buffer<string,85> $right;
}
$v Large;
$dst hash<Large,int> = [];
$dst[1] = $v;
```

The two-slot variant works. Explicitly specializing the outer merge
cannot supply the missing inner provider. Keep the 4,120-byte control
and the 136-byte shared rollback checks in runtime_2/hash_checks.py.
Any support for larger rows needs a separate staging and cleanup proof.

## Supplemental standalone qualification

The standalone sanitizer run is separate from the green SG34 matrices.
It reached 389 instrumented executables before a missing host dependency
prevented the nullable catalog fixture from invoking its publisher.
After staging compiler/host with the copied metadata, all three catalog
tests passed locally and on dev002. The nullable text group passed 19
ordinary and four transformed sanitizer executions. The resumed run
reached shared_root_throw. Its injected allocation failure must cover
both the defining module and the caller's available_externally copy.
With both copies covered, the ordinary and injected sanitizer checks
passed and preserved the old value.

The next standalone group, collection_names, stopped at the following
pre-existing name collision in shared method preparation. Reproduced
on 542096bb6 and 39513cd7d in a two-source app with general_api enabled.

```php
// helper.phs
data struct RuntimeVector<T> {
    public T $item;
    public function size():int {return 77;}
}
// main.phs
$p RuntimeVector<int>;
$v vector<int> = [31];
echo $p->size(), "|", $v[0];
```

The expected output is 77|31. Generic_Record_Methods::share reports
method.summary for size. Changing the application type to Counter or
the method to probe, or explicitly specializing the method, gives
77|31. Preserve the original test. Investigate method identity and
summary publication with compatibility names separately. The rest of
the standalone suite has no green result from this run.
