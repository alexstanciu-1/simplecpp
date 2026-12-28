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

Runtime 2 uses the existing 24-byte, eight-byte aligned canonical text
storage directly. The target catalog supplies a reserved null tag of
`0xFF` at discriminator offset 23. Inline text tags occupy `0x80..0x97`
and a valid heap capacity leaves the high bit of the final byte clear.
The standalone publisher validates the tag and its geometry before
making `nullable<string>` available. A present payload retains the
canonical text ABI. The legacy SDK keeps its own layout.

The first experiment used an optional record containing canonical text.
That shape would keep a 32-byte slot with a separate presence word.
Using reserved space in the existing payload preserves instance-field
size and avoids a second storage mechanism. The common rule requires
proof of an exact reserved state in the target payload. See the approved
[owned nullable storage contract](../../native_abi.md#runtime-2-owned-nullable-storage).

The [optional value contract](../../type_use_modifiers.md#optional-values)
allows inert backing for an absent payload. Zero presence owns no text.
A present empty string still has nonzero presence. A copy acquires before
retiring the destination, whether it is empty, live, or aliases the source.
A consuming transfer clears source ownership. Readonly observation and the
absence branch perform no payload copy. Checked extraction raises the
ordinary carrier failure and otherwise copies the selected value.

## Implementation boundaries

The compiler-owned target metadata describes the reserved-slot contract.
The generated standalone catalog publishes the standard managed nullable
specialization and the validated physical record. Shared lowering uses the
normal carrier conversion, ownership, comparison, branch and cleanup paths.
LLVM 2 validates the installed text geometry and operates on the discriminator
before any normal text operation. Copy into a scratch payload completes
before the old destination is retired. Consuming transfer resets the source
to the exact null tag. Return delivery writes once into a fresh caller slot.
The caller commits a replacement only after the tagged call status succeeds.

Managed globals require separate startup and finalization support. The
current target qualifies only statically initialized words as globals.
A future nullable vector or hash payload needs its own qualified reserved
state or a separate discriminator layout. Collection elements containing
nullable text also need presence-aware copy/retire descriptors. These are
independent follow-ups to the initial text-slot qualification.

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
