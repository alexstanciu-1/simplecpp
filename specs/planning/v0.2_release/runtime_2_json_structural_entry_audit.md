# Installed JSON structural entry and selector presence

Doc Status: planning

Focused ordinary Wide SDK evidence on
`f1db3f537447d394f7d6d64c1da4633677d5f52e`. All 340 tracked installed
compiler and launcher inputs were attested. The Wide catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The native comparator uses preview `e0cb73aca22cda4b4cd609fdb8ef8ab6d88395a7`.

## Ordinary structural decode

The [JSON module contract](../../json_module.md#source-bindings)
requires a concrete data class or struct as the nominal target and
one complete JSON object as the root. Both the preview and installed
Debug and Release rejected `json_decode_as<vector<Row>>` with
`json_decode_as requires a concrete data record type`. Both rejected
a second PHP runtime argument to `json_decode_as<Row>` with
`Use json_decode_as<Record>(text) with one type argument and one text argument`.
Neither is a supported structural entry needing implementation.

A concrete `Envelope` root containing a readonly `vector<ElementRow>`
with counted text fields matched six native outcomes in each installed
variant, using only `runtime::json`. Cases cover present empty output,
heap text and an embedded NUL, missing and duplicate keys, and a type
failure after staging the first element. The existing destination
vector remains visible on failure. The LLVM manifest links the installed
JSON reader and carries no application C++ inputs.

## Selector path and first missing admission

The [selector contract](../../selector_writers.md#full-and-selected-json)
validates known unselected fields as JSON without constructing their
typed values. Duplicate keys, including duplicates of a known
unselected key, reject the complete result. Declaration order governs
publication. An omitted selected nullable field remains distinguishable
from a present null and zero. The [ordinary installed workflow](../../../runtime_2/README.md#installed-typed-selector-libraries)
uses declared selector inputs and typed readonly presence cells. It
keeps selector choice in the generated ordinary library.

The reduced native model and selector are:

```php
data class Cell {
    public readonly string $Label;
    public ?int $Value;
}
data class Grid {
    public vector<Cell> $Rows;
    public string $Ignored;
}
```

```php
return Grid::{Rows.Value, Rows.Label, Rows.Value};
```

Native preparation merged the duplicate path and ordered `Label`
before `Value`. On three rows with omitted, null and zero values the
compiled native catalog printed `rows:3|a:omitted|b:null|c:0`. The
ordinary installed `scpp.selector` library build failed before
publication with `Invalid Runtime 2 readonly projection: GridRowsCell`.
The element correctly becomes presence storage v2. The current compact
vector export path accepts only v1 element records.

The adjacent `Rows.Label` selection published and detached normally.
Both installed variants matched ten native outcomes, including omission
versus present empty, counted NUL, validation and skipping of the
known unselected `Value`, escaped duplicate-key precedence, missing
required `Label`, unknown field and malformed input. Checked selected
encode preserved the same order and bytes. The rejected edit adding
`Rows.Value` kept the generated directory and selected archive.
Restoring the original selection recovered exactly. The detached v1
archive remains libc-only and its publication is
`e0ee5fe69898dea3066d93fe6ac8220ff7c97f1948008a40f165241650d63d75`.

## Approved bounded descriptor extension

Alpha approves extending existing v2 metadata through a verified compact
vector of nullable selector rows. Reject incompatible archive metadata before
linking. Preserve the existing source selector syntax and identity rules.

## Joined qualification

The implementation landed in `93472fec4`. Installed Wide at `30efc68ac`
matched ten native outcomes per mode, including omitted, null, and zero
and a vector growing to 25 heap-backed text rows. Each mode passed 744
allocation denials during growth and 635 during late-error handling. The
prior destination survived and the observer finished with no live blocks.
The old reader denied this detached archive. Seven re-pinned metadata
mismatches per mode preserved the retained products, and restoring each
pin recovered the exact build. [Joined log](/tmp/scpp-r2-alpha-30ef.y5f60gun/selectors.log)

## Descriptor and lifetime design

Use the existing v2 storage tag transitively for an owning readonly
record that contains a compact vector of a qualified v2 element. Start
with this acyclic element closure: scalar and owned text fields,
inline child records, and an existing ordered `Seen` plus nullable
int64 cell. Keep nullable-text elements, nullable record owners, and
nested vector elements as separate qualifications. The existing
layout geometry, compact collection generation, readonly import and
projection export binding remain the authorities.

The local Layout/LLVM 2 control already constructs, appends, moves
and traverses the same readonly cell types with no archive. It
preserves the three presence states and counted heap text in both
variants. The exact proposed archive rows rederive these measurements:

| Row | Size and alignment | Field offsets |
| --- | --- | --- |
| `CellLabelCell` | 32 bytes / 8 | `Seen` 0, owned text `Value` 8 |
| `CellValueCell` | 24 bytes / 8 | `Seen` 0, nullable word `Value` 8 |
| `CellProjection` | 56 bytes / 8 | `Label` 0, `Value` 32 |
| `GridRowsCell` | 24 bytes / 8 | `Seen` 0, compact vector owner 8 |
| `GridProjection` | 24 bytes / 8 | `Rows` 0 |

Keep the exact element identity, size, alignment and stride in the
vector field row, and bind the complete dependency closure to the
producer export symbol and selected collections generation. Require the
importer to reconstruct and rederive the same field and lifetime facts.
The old consumer verifier is expected to deny a new v2 vector element
while retaining its earlier pins. Verify that expectation with the
actual published candidate. Scoping v2 propagation to new closures
preserves the old v1 symbols and archive contents. The same readonly
consumer access and `Seen` tests apply. Decoding bytes still supplies
no original source identity. The source-local identity reader and the
existing borrow policy remain independent of this archive admission.

The owning vector must use ordinary element acquisition, transfer and
retirement with the exact field descriptors. Qualify growth of multiple
completed rows, failure after owned text has been staged in a row,
malformed later input, early consumer drop, and counted allocation
denials. Establish zero live values after rollback and preserve the
previous destination. For a warm importing application, also qualify
re-pinned mismatches of element identity, geometry, storage tag,
field lifetime/offset, collection generation, and export closure,
with prior product and restored pin checks. Current v1 controls
already reject stride, element and storage-tag mismatches in both
variants while keeping the prior executable and LLVM manifest bytes
and timestamps. They recover on the original pin.

[Attestation](/tmp/scpp-r2-json-structural-entry.hREqYaFX/stage.json) ·
[Ordinary selector replay](/tmp/scpp-r2-json-structural-entry.hREqYaFX/installed-proof.log) ·
[Warm mismatch controls](/tmp/scpp-r2-json-structural-entry.hREqYaFX/warm-mismatch.log) ·
[Local geometry](/tmp/scpp-r2-json-structural-entry.hREqYaFX/geometry.log) ·
[Nominal wrapper replay](/tmp/scpp-r2-json-structural-entry.hREqYaFX/wrapped.log)
