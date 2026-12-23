# Goal 5 — Scalar carrier writes

Doc Status: planning

2026-12-17 · Compared with `dc9d9364d` · [Goal 4 evidence](carrier_writes.md) · [Replay instructions](../../../compiler/tests/compiler_capabilities/scalar_writes/README.md#carrier-composition-and-runtime-states)

## 1. Checked byte operands

The seven failures all had a prepared `extract|identity` conversion. The
byte-only operand helper could not execute it. [Shared word conversion](../../../compiler/05_backend/lowering/numeric.php)
already checks the source before applying the underlying conversion.
Fields, byte-backed union stores, payload enums, fixed arrays and string
byte writes now use that entry with the destination type. The store still
owns the physical byte representation. The byte helper, field wrapper and
separate payload enum operand case are gone.

## 2. Field permissions

[Field preparation](../../../compiler/04_analyze/prepare/prepare.php) identifies
a direct field independently of the payload operator. That gives the RHS
the same read permissions as a direct local. The ordinary payload contract
then diagnoses invalid operators. Receiver selection and retention still
depend on the applicable write strategy. Keyed paths keep their own rules.

## 3. Existing table before publication

On dev002 all 121,536 existing write decisions matched, including the 5,280
diagnostics previously advising extraction on unsupported boolean compounds.
The seven affected byte writes passed separately on C++ and LLVM. The original
72 formation cases and 1,012 restricted destination cases also matched.
The expanded replay below includes the old write domain.

## 4. Publication

The [optional integer contract](../../compiler_scalars_v0_2.md) covers
`?int8` and `?int16`. Two [publication entries](../../../runtime/metadata/publication.json)
enable existing nullable capabilities, including instance fields. Each width
also composes with the three authored result protocols. The numeric module
is still required. Four boolean sentinel overlaps remain forbidden.

## 5. Capability and representation checks

[Optional integer tests](../../../compiler/tests/optional_integers.php)
check all five optional widths for canonical payload identity, instance
field support, signedness and size of the split payload and one presence
byte. PHS short and long nullable spellings and nested returns are checked
with the numeric module disabled and enabled. Both new layouts already
existed in lowering. A separate dev002 C++ probe linked the generated public
wrappers against the runtime and checked absence, copy independence, minimum,
maximum and replacement by an empty value.

## 6. Independent expectations

The [PHP table](../../../compiler/tests/compiler_capabilities/scalar_writes/carriers.php)
keeps unavailable shapes distinct from forbidden ones. Of 72 shapes, 68 can
participate and zero are unpublished. For each of nine destinations there
are 18 writable shapes, 14 binary write forms with 68 RHS choices and four
steps with no RHS. This gives 17,208 decisions per destination. The four
invalid type shapes are tested at formation. They account for 1,008 excluded
pairs per destination and do not inflate operator rejections.

[State witnesses](../../../compiler/tests/compiler_capabilities/scalar_writes/states.php)
add empty byte extraction, signed minimum delivery and checked overflow with
an observable RHS and a final read of storage at every destination. The
suite checks 210 expected runtime errors among 714 traces. Generated sources,
native artifacts and raw run directories stay outside Git.

## 7. Verification on dev002

| Partition | Checked | Expected preparation rejections | Executed per backend |
|---|---:|---:|---:|
| Nine write destinations | 154,872 | 76,194 | 78,678 |
| Formation | 72 | 4 | 68 |
| Restricted destinations | 1,150 | 1,150 | 0 |
| Runtime states | 714 | 0 | 714 |
| Total | 156,808 | 77,348 | 79,460 |

Each destination passed 17,208 stage checks and 8,742 executions per backend.
All 9,801 overlapping plain writes reconciled. The replay checked saved
inputs and fingerprints, prepared facts, rejection reasons and available
source spans. LLVM modules passed verification. Both backends matched the
expected exit codes and streams, with byte-identical result files. There
were no blocked admissions. The scope remains PHS scalar statement writes
plus the selected state witnesses, excluding arbitrary alias graphs and
other expression contexts.

SHA-256 of concatenated write `results.json` files in `PLACES` order, and
of the separate state file, using the final scalar contract wording.

| Observations | SHA-256 |
|---|---|
| Write stages | `8b94916c3c81e2881965b02a7f39fcaa2b006edd1af0b918c2d196352c96cfce` |
| Write outcomes, either backend | `01810afc49264983dad33bb35f942b262e7b519b44c28f79dcd9dedecefc4236` |
| State outcomes, either backend | `38d8adb6e60737db6664ad62ac1c9c51b395c3c58c0d68e257f50da8f2640092` |

The default CMake build and the focused optional integer, native and carrier
provider tests passed. The default CTest suite passed 952 of 977, including
all 26 compiler capability fixtures. Its 25 failing names match the saved
baseline. These include frozen artifact checks, so the generated comparison
below uses direct snapshots from the same build configuration.

## 8. Change measurements

| Scope | Lines added | Lines removed | Net |
|---|---:|---:|---:|
| Handwritten preparation | 4 | 3 | +1 |
| Handwritten shared lowering | 9 | 32 | −23 |
| Generator implementation and backend emitters | 0 | 0 | 0 |
| Publication metadata | 2 | 0 | +2 |
| Generated compiler PHP | 155 | 1 | +154 |
| Generated runtime headers and C++ | 176 | 0 | +176 |
| Generated prepared JSON | 1 | 1 | 0 |

The handwritten compiler shrank by 22 lines. The generated registry has
two new specialization arms and updates its published class list. Two
76-line definitions use the existing nullable traits. No generated
operator or conversion pair cases were added. The runtime publishes two
wrappers and short names. The single-line JSON snapshot grew from 25 to 27
carriers with corresponding source types and provider exports. Generated
line counts compare the default dev002 publication immediately before and
after adding the two rows. Tests and documentation are separate from these
implementation counts. Test code changed by +39/−11 lines. The focused PHP
style comparison retained the same 25 findings after normalizing line numbers.
