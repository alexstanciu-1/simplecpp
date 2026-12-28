# Runtime 2 managed nullable text

Doc Status: planning

## First failure

On checkpoint `6d6444f2c`, stage and publish a fresh Runtime 2 installation
using [the standalone procedure](../../../runtime_2/README.md). Compile this
PHS application with `runtime_provider=runtime_2` and `--ir-llvm`.

```php
$a ?string = null;
```

The build exited 1 with `Unavailable runtime specialization: nullable<string>`
at column 4 and produced no LLVM manifest. The ordinary nullable resolver
delegates to the published specialization and diagnoses a missing entry.
The standalone publisher enumerates nine nullable word payloads and validates
their membership in the split scalar representation. The same generator
produces the canonical text type, so the gap is the nullable specialization,
before shared lowering or LLVM 2. Publishing a text row through the
split-scalar path would claim the wrong physical contract.

This neighboring managed optional-record control passed in the same staged
installation with PHP 8.5.7 and Clang 18.1.3.

```php
struct Text {public string $value;}
class Holder {public ?Text $slot;}
$value Text;$value->value="012345678901234567890123456789012345";
$holder=new Holder();echo isset($holder->slot),"|";
$holder->slot=$value;echo isset($holder->slot),"|",$holder->slot->value,"|";
$holder->slot=null;echo isset($holder->slot);
```

It printed `false|true|012345678901234567890123456789012345|false` and linked
only libc. The application IR defined the text field as `[3 x i64]` and
the optional record as `{ i64, %r_Text }`, where `%r_Text` contains that
text field. This qualifies the neighboring recursive slot geometry and
instance-field cleanup. It does not publish `nullable<string>`.

## Representation decision

Recommend an inline presence word followed by the qualified canonical
text payload. On the existing x86-64 target that is 32 bytes, aligned to
eight bytes, with payload at offset 8. Use the existing optional record
presence convention and canonical text lifetime operations as proofs for
the constituent parts. Keep the existing source specialization identity
and describe the Runtime 2 slot through the shared physical layout layer.
Keep the legacy SDK slot and bridge contract separate.

An alternative is an indirect payload with null as the absent state. It
requires a new owned allocation and matching disposal protocol for a
present value, including ordinary short text. An in-band sentinel in the
text storage would instead need proof that it is excluded from canonical
text states and respected by every byte operation. Neither saves a required
implementation step for validation and failure rollback. Defer both.

The [optional value contract](../../type_use_modifiers.md#optional-values)
allows inert backing for an absent payload. Zero presence owns no text.
A present empty string still has nonzero presence. A copy acquires before
retiring the destination, whether it is empty, live, or aliases the source.
A consuming transfer clears source ownership. Readonly observation and the
absence branch perform no payload copy. Checked extraction raises the
ordinary carrier failure and otherwise copies the selected value.

## First implementation slice

1. Publish the managed nullable text specialization through the existing
   generator after the target validates its distinct storage contract.
   Preserve generator-owned source conversion/admission and the ordinary
   capability model. Apply the presence/payload contract in lowering rather
   than recategorizing it as a word payload.
2. Connect existing managed carrier operations to LLVM 2. The current
   `nullable_text` classification selects `nullable_string`, with
   initialization and cleanup registration, a lowered clear/wrap/assign,
   presence checks and payload projection. Audit the existing native recipe
   and scalar dispatch for condition, equality, lazy selection and checked
   extraction. Shared lowering should provide settled operations and
   ownership edges without a new legacy SDK dependency.
3. Qualify locals and instance fields, including physical field placement,
   initialization and final strong release. Route cleanup through the existing
   structured guards even on failure. Clear or stage presence as appropriate
   and use canonical text transfer, rollback and drop.
4. Qualify synchronous authored calls in both units from one agreed
   signature. Borrow readonly inputs by slot and give by-value inputs an
   independently owned snapshot. Return through caller-owned storage with
   the existing tagged status and publish the completed value only on
   success. Validate producer and consumer fingerprints. The legacy
   `scalar_signature::indirect()` recognizes the managed output, while
   `Llvm2_Return::layout()` has no corresponding nullable-text transport
   and `Llvm2_Renderer::leave()` has no matching non-buffer result path.

Managed globals require separate startup and finalization support. The
current target qualifies only statically initialized words as globals.
Collection elements also need presence-aware copy/retire descriptors.
The existing nested-optional descriptor admits scalar-only fields for
unconditional transfer. Leave both behind explicit physical capability
checks, along with installed or foreign nullable-text publication, until
their own witnesses succeed.

## Focused acceptance

- Distinguish null, a present empty string and present heap text. Exercise
  both `??` and `??=` laziness, presence without allocation and checked
  extraction on absence. Keep the right-hand side and selected slot
  single-evaluation rules.
- Copy heap text to two independent owners, self-assign, replace, clear
  twice and reassign. Cover local and field lifetime on normal exit and
  strong-owner final release.
- Inject failure on text acquisition while replacing an existing payload.
  Verify the old value is still observable in cleanup, the exact failure
  is reported and no block leaks. Cover an absent destination and failure
  before finalizing a caller-owned result.
- Use two source units with readonly and by-value parameters, present
  and absent returns and a user `finally` block. Check an incremental
  signature or dependency edit, failed edit and recovery against a clean
  build. Inspect emitted IR and dependencies for the agreed slot and
  indirect result, ASan/LSan coverage and libc-only native linkage.
- Keep targeted denial controls for managed globals, nullable text
  collection elements and unqualified package exports. Run the existing
  optional word and inline optional record witnesses as nearby controls.
