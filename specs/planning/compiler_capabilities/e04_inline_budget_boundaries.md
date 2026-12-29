# E04 inline buffer budget boundaries

Doc Status: planning

The joined `cfb3663eab0533c27d1a7a9518bfd1fb59eb1196` compiler matches
all 342 inputs in the tested copy of the E04 Core stage. The
[original budget fixture](../../../compiler/tests/compiler_capabilities/element_eligibility/budget.phs)
first stops at `buffer<Problem,127>`. The original Core and Wide report
also records early range denials on the `Problem,128` and `SharedSlots,64`
oversize controls.

## Exact behavior

The frozen C++ and LLVM 1 builds both printed `budget` from the unchanged
fixture. Their verified SDK pins were
`ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
and `d49180b53847fa421af059c8258e143721850823b96cb21890d44a08e82a1924`.

| Reduced declaration | Frozen C++ and LLVM 1 | Installed Core |
| --- | --- | --- |
| `buffer<Problem,127>` | Capacity 127 | Missing buffer layout for Problem |
| `buffer<Problem,128>` | Exceeds local storage budget | Missing buffer layout for Problem |
| `buffer<SharedSlots,63>` | Capacity 63 | Needs active-case range lifetime |
| `buffer<SharedSlots,64>` | Exceeds local storage budget | Needs active-case range lifetime |

Both frozen backends also matched reduced live operations for each element
at extent two. The Exception record retained the prior message through
inline-to-heap growth and kept both messages across replacement, erase and
reset. The enum retained two heap-backed strings across the same operations,
including a transition between cases that share one payload position.
The installed compiler rejects both at buffer admission. Ordinary Runtime 2
local copy and replacement work for both types.

## Prepared evidence and missing operations

- **Problem.** The record and its exact-root `Exception` field both
  have semantic Element admission. The field has no installed range
  provider. `Element_Provider::record_lifetime` therefore declines the
  record before its inline extent is charged. The installed native-storage
  registry has no `exception` entry. Ordinary LLVM 2 record lowering
  marks the root field and emits a controlled pointer, including its
  acquire and release paths. `layout_sizeof`, `layout_alignof` and
  `layout_field_sizeof` observe 8, 8 and 8 on Runtime 2 and 16, 8 and
  16 on frozen LLVM 1. The frozen two-word control/view handle gives
  owners of 2040 and 2056 bytes at 127 and 128. The existing Runtime 2
  pointer stride would give 1024 and 1032 bytes at those counts. With
  that stride, 255 is the exact fit and 256 exceeds the limit.
- **SharedSlots.** Both targets observe a 32-byte slot aligned to
  eight bytes. The two string cases share one 24-byte payload position
  and the tag occupies eight bytes. This gives owners of 2024 and 2056
  bytes at 63 and 64. Prepared semantic Element and per-child lifetime
  facts are present. `Element_Provider::missing_range_lifetime` still
  rejects the managed payload enum. LLVM 2's `geometry` rejects a
  managed `active_cases` layout, and its ordinary compound descriptor
  visits every physical field. The lowered tag and active field map
  already exists. The native range plan uses it through `range_entries`.
- **Nullable text behind the first stops.** A disposable copy of the
  original fixture with only Problem and SharedSlots removed reaches
  `Buffer layout mismatch` at `emit_llvm_2/buffers.php:66`. The
  reduced `buffer<?string,128>` reaches the same assertion. Preparation
  charges the old eight-byte carrier, allowing a 1032-byte owner. The
  installed reserved nullable text slot actually has stride 24,
  alignment eight and an absent tag at byte 23. Emission requires
  3080 bytes. Even extent two reserves 24 bytes in preparation and
  requires 56 in emission. With the installed stride, 85 exactly fills
  2048 bytes and 86 requires 2072. The other seven reduced capacity
  declarations from the original fixture ran on installed Core.

## Smallest implementation path

The first geometry-compatible slice is SharedSlots. Admit only the
managed case shape whose prepared tag map and child operations are
complete. Keep the 32-byte layout and existing physical descriptor width.
Select dedicated acquire, retire and replacement callbacks for the
qualified tag shape. Acquire only the active children, unwind the completed
prefix on a later failure, and stage the incoming case before dropping the
old one. Preserve the existing relocation transfer and keep inactive fields
out of all lifetime walks. Verify native-matched 63/64, live same-slot case
changes, the no-payload case, present empty text, failure on acquisition or
growth, and retry after failure. Coordinate this shared range work with E01 and E06.

Problem needs a separately qualified exact-root element descriptor and
ordinary buffer transfer using the current root pointer lifetime, or a new
storage choice if the frozen capacity ceiling must remain. Nullable text
can use one consistent 24-byte layout to replace the late assertion with
correct admission, but that cannot deliver the frozen 128-slot success.
Preserving both frozen capacity outcomes would require verified physical
storage choices that preserve their budget boundaries, including an
eight-byte nullable-text representation. Do not silently charge one stride
and emit another. The [buffer contract](../../buffer_storage.md#dense-storage)
requires actual stride and shared preparation and lowering evidence.
Resolve the two target-layout differences with the coordinator before
changing representations, generic projections or the release oracle.
Neither a narrow SharedSlots slice nor a diagnostic correction alone closes
the unchanged E04 row.

[Original joined E04 report](/tmp/scpp-r2-alpha-joined-d038.pRfMPuao/element-boundaries/report.json) ·
[Reduced native and installed results, commands and prepared facts](/tmp/scpp-r2-e04-inline-budget.xudPQ1Nl)

## Qualified SharedSlots slice

Candidate `641232cab` on joined `b4131ec9d` admits exactly two
alternatives with a single required string in their common position and
one empty alternative, independent of case names and order. The existing
prepared enum map supplies the inactive tag. The Runtime 2 physical layout
remains 32 bytes aligned to eight, with a 2024-byte inline owner at extent
63. A generic borrowed capacity call verifies the same descriptor, and
extent 64 now fails the existing source budget check. Other managed enum
shapes, including one string alternative, mixed scalar and text
alternatives, and a multi-payload alternative, keep their range denials.

The tag-aware leaf reuses canonical checked text operations and the
existing acquire/retire/replace loop. It publishes the new active tag
after acquisition and retires only an active text slot. The borrowed
descriptor keeps its existing width. The grow and erase paths use the
existing nonthrowing relocation of owned bytes. Dropping private staging
and retiring a published cell both release only the active string.

The unchanged [focused fixture](../../../runtime_2/qualification/tagged_text_buffer/main.phs)
matches frozen C++ and LLVM 1 across four modes in installed
Core and Wide, each in Debug and Release. It covers copy-range rollback, replacement, growth, owner copy,
erase, reset and retained snapshots with both active tags, the empty
case, present empty text and counted NUL bytes. An allocation observer
denied all seven allocations before publication in each installed build
(two range copies, two replacement-path allocations, one grow and two
owner-copy allocations). Failure left the prior capacity, count and
values visible, retried successfully in the same process, and reported
zero live tracked allocations. All four installed builds used ordinary LLVM 2
without application C++ or fallback.

```sh
for profile in core wide; do
  XDEBUG_MODE=off python3 -B runtime_2/qualification/tagged_text_buffer/check.py \
    "/tmp/scpp-r2-e04-tagged-text-b413.iLifFIbt/$profile" "/tmp/scpp-tagged-text-replay-$profile" \
    --native-reference /tmp/scpp-r2-e04-tagged-text.eUjLjqYP/native-cpp/bin/program \
    --native-reference /tmp/scpp-r2-e04-tagged-text.eUjLjqYP/native-llvm/bin/program
done
```

[Joined SDK attestation and qualification](/tmp/scpp-r2-e04-tagged-text-b413.iLifFIbt)
records 342 candidate compiler inputs per profile and the updated target-facts
digest `a4674f8ddccf87af60ed98221f7e99bbbe9098cea8c1aa89f3de6fb6ce0ddd08`.
The original [frozen build capture](/tmp/scpp-r2-e04-tagged-text.eUjLjqYP)
records the native commands and executables. Both native sources matched the
rebased fixture exactly. The copied catalogs and archive pins match their
joined package selections. Problem and nullable text remain separate from this
scope, so the complete unchanged E04 row remains open.

## Approved Alpha representation choices

The buffer-only nullable-text slot preserves the published
`buffer<nullable<string>,128>` source case and the 2,048-byte inline owner
limit. Ordinary nullable text keeps the 24-byte reserved-byte carrier.
The compact buffer owns an eight-byte slot with a null pointer for absence.
A present slot owns a private text cell. Reading delivers an independent
canonical string value. Copying compact slots may retain immutable cells.
The fixed extent keeps its live-slot count and has no separate backing
allocation at construction. Preparation charges the actual eight-byte slot,
and LLVM 2 uses the same validated slot after growth.

Exception-bearing buffers keep the existing eight-byte exact-root control
pointer. For the original Problem record with 32-bit counters, the actual
Runtime 2 boundary is 255/256. The original positive extent 127 still fits.
Extent 128 is admitted on this target. Qualification uses extent 256 as the
oversized control and retains the frozen preview's distinct 127/128 evidence.

### Compact text feasibility

A two-unit installed Simple C++ prototype represented absence with an empty
shared slot and a present value with a text cell. It admitted 128 inline
slots, emitted a 1,032-byte owner, distinguished absence from present empty
text and preserved counted NUL bytes across owner copy, erase and growth.
Debug and Release produced `128|54|2|3`. The prototype used explicit
`buffer<shared<TextCell>,128>` and pack and unpack calls. The source-level
`buffer<nullable<string>,128>` boundary still needs compiler integration.

The authored text provider also compiled private pack and unpack bodies
over `StringStorage` and an exact shared cell to checked
`i64(ptr,ptr)` LLVM functions. Packing stages allocation and acquisition
before publishing the pointer. The compact range can use the existing
strong-slot copy, retirement and relocation operations. The compiler
adapter selects the present-only authored roles after testing the actual
nullable state. Calls and range operations use explicit physical projections
when the same source type has both standalone and compact forms.
[Installed feasibility](/tmp/scpp-r2-e04-compact-authored.RCnMWDuP)
· [Authored provider prototype](/tmp/scpp-r2-e04-compact-provider.USKCWwjo)

### Installed compact buffer and E04 replay

Fresh Core and isolated Wide SDKs on `f4815ff43` each matched 342
compiler inputs and selected sealed text publication
`4013957e77adf441b62f39e37b830686651790841b731bb78e46c1dda4daa482`.
Each SDK passed 20 observations in Debug and Release combined. The direct
and shared generic witnesses distinguish absent and empty text and retain
counted NUL bytes. A generic record carries distinct physical projections
for its inline and heap buffers while keeping one shared body. Copy, growth,
overlapping replacement, erase, reset and the 255/256 boundary matched.
For each SDK and mode the copy, pack and unpack programs exercised 10,
12 and 10 allocation-denial positions respectively. The guarded denial
positions preserved prior values. All runs left zero tracked allocations.
ASan and UBSan were enabled. The counted heap probe supplied leak evidence
with LeakSanitizer disabled on this host.

The rebased `64ac58ede` stage passed the Core E04 route's 30 observations.
The unchanged budget source printed `budget` in both modes. The observed
inline owners include 1,032 bytes for 128 nullable-text slots and 1,024
bytes for 127 exact-root Exception records. The oversized diagnostics
include the new Exception extent 256. The null extraction control exits
with `carrier_no_value`. Packing a present value owns an allocated cell.
A range copy retains the cell, and reading may allocate the independent
canonical text payload. Collect final cold-build and lifetime allocation
measurements on the frozen Alpha candidate.

A detached concrete archive using the compact buffer calls new private text
roles. Its installation must require the compact text service so an older
SDK rejects the receipt before linking. Existing shared generic export
restrictions remain part of the compatibility qualification.
[Fresh stage and compact checks](/tmp/scpp-r2-e04-compact-exact.nndmmocC)
· [Rebased E04 report](/tmp/scpp-r2-e04-rebased.oXGMYRNJ/e04/report.json)

### Joined compact buffer and detached archive

At `454c263b442b92b9bbed751cb8111485bc97707e`, the installed Core E04
route passed its 30 observations with the unchanged budget source. The
runner verified 342 compiler inputs per staged SDK before and after the
replay. The focused ASan and UBSan qualifier passed 20 observations on
each of Core and Wide across Debug and Release. The allocation probe
counted 128 denial positions with zero live blocks. LeakSanitizer was
disabled for these runs.

In Debug and Release, concrete libraries that call the compact codecs
publish the private `compact-inline-nullable-text-v1` service requirement.
The source and detached archive paths produce the same result. An older
SDK denies the receipt before linking. Five invalid sealed-provider cases
preserve the prior executable and LLVM manifest. Restoring each provider
recovers the same artifacts and timestamps. The capacity-only library
and an existing generic archive work on both SDK generations. Shared
generic descriptors with private inline-buffer or codec projections still
follow the existing archive publication restrictions.

[Installed E04 report](/tmp/scpp-r2-e04-receipted-final.TeVFPmPr/e04-hardened/report.json)
· [Detached archive replay](/tmp/scpp-r2-e04-receipted-final.TeVFPmPr/archive-hardened)
· [Focused Core and Wide report](/tmp/scpp-r2-e04-receipted-final.TeVFPmPr/qualified-hardened/report.json)

### Combined nested completion refresh

The installed Core and Wide SDKs at
`2badd2dd06be86373a351b4b489d76119da772fb` attested all 342 compiler
inputs at digest
`ce8cf5e72b22a416578e6ad981067c954550c42618d2c4f9c57023c08c1f7df4`.
The ordinary Core E04 route passed all 34 observations. The unchanged
`budget.phs` printed `budget` in both modes. Its LLVM owner allocations
include 1,032 bytes for 128 compact nullable text slots and 1,024 bytes
for 127 exact-root records. The cross-unit nullable-text field retains
its 85-slot success and 86-slot rejection. A field-layout edit exceeds
the budget while preserving the previous executable and manifest. The
restored source runs again. Both stage attestations stayed stable.

The existing nested authored nullable buffer witness passed in both
profiles and modes with its full retirement trace, counted NUL text,
and 88-byte holder aligned to eight. A focused capacity pair reused its
same two-destructor record type. `buffer<?Row,23>` emits a 2,032-byte
owner, and capacity 24 rejects through the storage budget diagnostic.
This covers the prepared stride including nested authored completion fields.

The compact nullable-text qualifier verified the ordinary original,
range, limit, generic, and projected record paths on both profiles.
The instrumented copy, pack and unpack relinks reached the expected
success trace before the sandbox's LeakSanitizer leak phase reported its
ptrace restriction. Rechecking those same relinked executables with
address and undefined behavior sanitizers enabled and leak scanning
disabled verified 128 allocation denials. Guarded failures preserved
prior values and all 12 probes reported zero live tracked blocks.
LeakSanitizer evidence remains a separate host prerequisite.

[Exact E04 runner](/tmp/scpp-r2-e04-current.fU1PmLtS/e04/report.json) ·
[Nested record and capacity pair](/tmp/scpp-r2-e04-current.fU1PmLtS/nested/report.json) ·
[Compact ordinary paths and LeakSanitizer diagnostic](/tmp/scpp-r2-e04-current.fU1PmLtS/compact/report.json) ·
[Counted allocation recheck](/tmp/scpp-r2-e04-current.fU1PmLtS/compact-guard-recheck.json)

### Tagged-text range after the nullable hash owner batch

The freshly installed Core SDK at
`896e85933fb9b68f7c0ae3dbeba04b091b57a771`, which includes `892829cd3`,
attested all 342 compiler inputs at digest
`253466d631ef6fa19de5ea950541dab0cf476a45b9ddb743447add39b183bafe`
before and after the replay.

The existing tagged-text qualifier passed in Debug and Release for both
one and two required string alternatives with exactly one empty case.
The unchanged two-alternative fixture also matched both frozen Preview
executables. Both layouts use a 32-byte slot aligned to eight and a
2,024-byte inline owner at capacity 63. Capacity 64 rejects on budget.
The four cases in each build cover copy, replacement, growth, erase,
reset and retained snapshots. The positive paths preserve present empty
text and counted NUL bytes. The 28 allocation denials preserve the prior
contents, retry in the same process, and leave zero live tracked blocks.
Each ordinary build uses LLVM 2 without application C++ or fallback.
The qualifier still rejects no-empty, multiple-empty, scalar-and-string,
and multi-payload managed case layouts.

The unchanged E01 `enums.phs` still fails in both modes at line 13, where
`buffer<Reading,2>` requires active-case range lifetime for its empty,
integer, string, and `(string, Probe)` cases. A reduction containing the
original trailing `hash<Reading,int>` path gives the same denial in the
installed collection's backing buffer. The original scalar-only
`Measure` tuple operations pass when replayed separately in both modes.
The remaining E01 gap is active-case acquisition, replacement and
retirement for mixed managed tuple payloads, including retention of the
`Probe` owner when its active case moves through a range.

[Attested Core stage](/tmp/scpp-r2-tagged-text-current.tWouFmJV/core-attestation.json) ·
[Tagged-text results](/tmp/scpp-r2-tagged-text-current.tWouFmJV/tagged.log) ·
[Original E01 enums](/tmp/scpp-r2-tagged-text-current.tWouFmJV/e01-enums-report.json) ·
[Isolated tuple and hash paths](/tmp/scpp-r2-tagged-text-current.tWouFmJV/parts/report.json)
