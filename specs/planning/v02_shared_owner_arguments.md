# SG59–SG66 owning arguments across shared calls

Doc Status: planning

Baseline 70951f631 on codex/writable-projections. Follow the
[generic calling contract](../metaprogramming_contract.md) and
[evaluation contract](../expression_evaluation.md). PHS, Runtime 2
and LLVM 2 only. The native port stays on hold.

| Gate | Decision owner | Verification |
| --- | --- | --- |
| SG59 | Staged SDK and independent caller fixtures | Compare ordinary, shared and explicit callers with one shared callee |
| SG60 | Call_Requirements, record_projection and Lowered_Field_Places | Trace whole values, fields, ownership, guards, provider forwarding and last use |
| SG61 | Prepared delivery, caller argument acquisition and physical place mapping | Named, literal, checked extraction, fixed, unused, mutated and borrowed inputs |
| SG62 | Record and member provider paths | Managed siblings, combined owners, layout and borrow boundaries |
| SG63 | Prepared argument evaluation and selected delivery | Relays, reordered calls, multiple inputs, lazy choice and returned owners |
| SG64 | Existing guarded construction and call scopes | Verify LLVM, managed lifetime, throws, later argument failure and cancellation |
| SG65 | Generic comparisons and retained input edits | Verify definitions, mapping changes, recovery, previous signature controls |
| SG66 | CMake, strict inventories and dev002 qualification | Supported default and shared/storage suites at 24 jobs, commit, push and verify |

## SG59–SG60 baseline

The first divergence is in projected_call after call binding and before
lowering. Named, extracted and literal vector inputs fail at
element.owning_argument. The equivalent reference controls pass.
A checked argument without extraction is a source diagnostic across
all modes. Forwarding a CompilationUnit with a text and a vector field
also reached the same guard. Reading the unit directly worked.

The scalar field path copies each field with a leaf descriptor. A
collection header needs the enclosing owner's descriptor and lifetime.
A split product can expose nested paths while a contiguous value can
also supply an owner address. The caller must acquire the entire value
before the next source argument, even when the callee omits a physical
place. The callee borrows addresses into that private snapshot. The
caller's cleanup scope releases successful acquisitions on every exit.

## SG61–SG63 delivery decisions

Call preparation now requests a private owner for a by-value compact
collection. A closed value uses the ordinary snapshot. A symbolic owner
uses its bound descriptor, with direct guarded construction for a
literal. A compact scalar-result route can request projection when an
argument needs it. Earlier binder and call demands survive that change.
A closed word can supply its own buffer layout and stride. Explicit
specialization remains a separate caller control.

An input record exposes the complete address of each supported compact
collection field. The callee derives the header addresses from the
published offsets. Input and field ordinals identify the descriptor
even when two fields have the same type. This prevents a discarded call
from depending on a transient local descriptor. A compact buffer needs
a copyable header and a supported range for its actual element. Other
layouts must still prove an owner recipe before passing by value.

The previous per-call rejection loop is gone. Local acquisition,
replacement and argument preparation share reserve_fields. Each split
field has its own guard and descriptor. A borrowed input retains its
original address. Lowering maps the requested physical places into the
prepared value. It preserves argument order even for named arguments
and omitted physical inputs. The callee can mutate the snapshot without
changing the caller's value. There is no copy-back.

## SG64–SG65 evidence

The named, extracted and literal forms of first now print 2. Passing
the checked value directly still requires explicit extraction. The
by-value update prints 3|2 and the mutable reference prints 3|3.
Passing the same vector twice prints 32|2. Named and inline normalize
both print 8|2. Moving a generic visit across a managed literal call
changes the trace from V1BD71 to 1BVD71 as expected. The later-argument
throw prints XD7stop. A throw in the callee prints 0BD7stop.

The two new matrices contain 84 vector and 57 record comparisons across
ordinary, shared and explicit callers. Three checked-argument cases
require source diagnostics. Executable cases check the output, LLVM
verification and definition counts. Records cover empty and populated
owners, an additional relay, strings, repeated vectors, a hash, a buffer,
mixed buffer and vector fields, selected and named inputs, direct
construction, discard, throw and a pending return through a finalizer.

Twelve focused shared programs on the final SDK passed Valgrind checks
for invalid accesses and definite or indirect leaks. They include
later-argument failure, throwing after record growth, two snapshots of
one vector, nested normalization, pending and discarded calls, a mixed
buffer record and managed text. These checks do not inject allocation
failure at every field boundary.

The input-owner fixture compares retained and fresh builds across 12
edits and 15 distinct verified LLVM units. It checks the original and
snapshot addresses, missing physical inputs, normal and failure cleanup,
readonly rejection and repair. A separate local eight-edit run changed
the order and use of filename and nodes, introduced an unknown variable
and repaired it with an unchanged caller. Retained output matched fresh
output, including ten distinct verified modules. All 60 physical
signature controls matched the baseline byte for byte.

## Remaining boundaries

- A checked argument such as `first<T>($r)` needs extraction. The tested
  form is `$a vector<T> = $r; return first<T>($a);`. Readonly mutation
  and a binder lacking the required Integer guarantee remain errors.
- A split record with an owned vector can cross a typed
  `copy<U>(Unit<U> $a): Unit<U>` boundary. Substituting
  `leaf<T>(id<Unit<T>>($a))` where `id<X>(X $x): X` requires Element
  still gives element.unbound_operation during return preparation.
  The whole generic slot needs a separate materialization proof.
- For a scalar-returning helper that mutates its by-value vector,
  `try { return change<T>([$z]); } finally { echo "F"; }` still hits
  element.protected_return in handler preparation. The private temporary
  owner and pending result lack a supported combined plan. A plain return
  with the finalizer around the outer call works when that outer lifetime
  is appropriate. Saving the scalar inside the same function did not help.
- A bare literal in each arm of a conditional may still require typed
  local initializers. Selecting between typed vectors works. No new
  carrier conversions, borrow escapes or inline or wide buffer layouts
  are granted by this change.

## SG66 qualification

The supported scope follows SG58. The Clang default preset on dev002
used the host compiler flag override and PHP 8.5 to publish the Runtime 2
SDK. The final compiler, fixture, policy and ledger files matched local
checksums. At 24 jobs all 138 SDK defaults passed in 13.03 seconds.
All 15 supplemental tests passed after publishing the reconciled
inventories. The initial supplemental run used stale inventories and
failed four checks. This is the supported SDK selection, excluding
historical emitters and runtimes.

All 45 on-demand shared and storage suites passed in 163.77 seconds
with 24 jobs, including the 141 new comparisons and SG43–58 controls.
All 14 defaults exceeding three seconds in either loaded run passed
in isolation. The new input-owner edit case took 1.61 seconds alone.
Seven existing suites remained above three seconds as in SG58. No
existing test moved. Five dev002 preparation medians ranged from 0.622
to 0.650 ms with a 21,249,304-byte process peak.

The strict expression and type scans each checked 467 units with zero
errors or migration sites. Style passed on 723 PHP files. Inventories
cover 223 static decisions, 175 route reasons, 1,661 live sites and
366 retired sites. Both location checks had zero drift.

The focused preparation samples measured 1.044 ms on the baseline and
1.058 ms after, with process peaks of 21,025,136 and 21,035,728 bytes.
These are frontend observations only.

### Compiler excerpts

Call preparation records a symbolic argument acquisition after proving
the owner descriptor.

```php
if (!$this->record->owner($type, $this->binders)) return false;
$arg->publish_projection(projected_delivery::owner_argument);
```

The same acquired value supplies both views of the physical input.

```php
$owners[$slot] = $copy;
$ordered[$slot] = $this->owner_fields($input, $copy);
```
