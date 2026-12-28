# Runtime 2 file stamp checkpoint

Doc Status: planning

The isolated `codex/r2-nominal-stamp` branch starts at joined review
`a8f3019b3`. The authored stamp function constructs an inline record
with readonly `mtime` and `size` and delivers it through the existing
`result<T>` transport. The private host projection reuses the validated
Linux pathname and `stat` layout for both words from one lookup. It
leaves the output slots alone on lookup failure. Simple C++ owns range
validation, the two published diagnostics, and result construction.

The disposable filesystem publisher included `stamp.phs` and a temporary
string-returning witness in addition to the current source inventory.
The witness calls `filesystem_stamp` and uses `take` to recover into a
prior record. It reports `mtime:size` on success and the diagnostic
followed by the prior fields on failure. The detached archive at
`b68a5333ee06a2612e35e37e1556914d231bb4291a401122b5a3bba3172a5d3a`
passed installed debug and release after the publisher source was
removed. A binary file and a link both returned `-7:8`. A missing
path and an embedded NUL returned `fs_file_stamp: cannot stat path`
with `-99:-98` still in the destination. Both link manifests named
only the installed filesystem archive and declared no C++ sources,
adapters, helper calls or fallback inputs. The provider rebuilt through
the qualified Linux C ABI probe.

At the initial checkpoint, changing the authored function to export the real
`result<file_stamp>` was rejected during ordinary signature admission as
`Unsupported export: filesystem_stamp`. The checkpoint leaves the
normal filesystem source inventory alone pending the nominal interface.

The subsequent nominal return implementation uses a versioned declaration with
provider identity and the ordered published fields from
[`filesystem_publication.json`](../../../runtime/metadata/filesystem_publication.json).
Preparation must resolve the installed signature and source type spelling
to the same declaration. Lowering must derive its geometry and tagged
return from that validated declaration. The normal consumer must see a
successful typed record, retain its prior record on failed extraction,
and reject stale or mismatched nominal metadata before using the archive.
A separate `file_stream` case will exercise the owned nominal payload
under the same declaration and delivery boundary.

The normal `runtime::filesystem` installation now exports the typed row
at `a145ea413`. Debug and release clients with two source units passed
across the detached archive. The warm filesystem qualifier rejected
reordered field metadata, then recovered after restoring the generation.
A joined client composed the stamp, `regex_match_named` and `dt_parse`.
Opaque `file_stream` publication still needs a managed declaration and
lifetime policy under the same general SDK boundary.
