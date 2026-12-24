# RT3.2 — CSV writing and ordinary text algorithms

Doc Status: planning

Static audit at `e67bf74a3`. See [RT3](rt3_audit.md), [results](rt3_2_results.md) and [RT3.1 qualification](rt3_1_results.md).
The original proposal below preserves source permissions, ABI and defaults.

## CSV boundary

[Publication](../../../runtime/metadata/io_publication.json) admits PHP
`fputcsv` with 2–6 inputs in the I/O module. The former SDK bridge (`csv_writer.inc` at `e67bf74a3`)
projects a string list, resolves omitted controls and splits the result.
[Native policy](../../../runtime/src/io/csv_writer.hpp) validates controls,
builds the entire row and calls [write_bytes](../../../runtime/src/io/streams.inc)
once. Ordinary `io_write` already reaches that same sink.

[Ordinary exports](../../../compiler/types/library.php) support int64 words,
readonly text and string vectors, and fresh managed results.
[Role binding](../../../compiler/04_analyze/prepare/authored_roles.php) rejects
module functions and requires exact input, mode, arity and result agreement.
A stream in and a result_or_false out cannot use a direct alias. The row alone fits.

1. Keep the existing public declaration, labels, diagnostics and I/O gate.
   Validate the trusted composition against the installed encoder and original
   native write signatures. Reject stale, missing or conflicting mappings.
2. In ordinary preparation bind the row export and existing write together.
   Capture the stream first, preserve the original order of all supplied
   arguments and stabilize earlier values across mutating later arguments.
   Validate controls only after evaluating inputs. Keep the row alive through
   the write and clean up normally and on exceptions. Reuse prepared call
   lowering and the existing result destination in both emitters.
3. Prefer five fixed-arity authored entry points sharing one encoder, following
   the reader. Defaults belong in source. Omitted controls mean comma, double
   quote, backslash and LF respectively. Explicit empty escape disables it.
   Explicit empty ending writes no suffix. Keep helpers internal where possible.
   Avoid source-visible new builtins, arbitrary call recipes and reverse native calls.
4. Reuse [check_csv](../../../runtime_next/src/fields/controls.phs) and its
   ordered ValueError diagnostics. Quote on space, tab, CR, LF, separator,
   enclosure or enabled escape. Double an enclosure only if it is neither an
   escape nor immediately preceded by an escape. Repeated escapes use the
   previous byte, not odd/even parity. Preserve equal escape and enclosure
   behavior independently of reader normalization. Preserve NUL and arbitrary endings.
5. [Checked views](../../../compiler/04_analyze/prepare/byte_view.php) restrict
   the originating parameter and destination. Use ordinary checked indexing
   in the row loop or a private field helper with a readonly string parameter,
   scalar controls and a local output. Do not assume a foreach binding or
   mutable output reference qualifies. Measure intermediate copies.
6. Write only after successful formatting. Preserve stream checks, zero-byte
   success, false on the existing error path and positive short writes without
   retry. One call does not guarantee atomic I/O. Retire the installed
   `scpp_write_csv` route only after checking [module generation](../../../runtime_next/string/generated_modules.php),
   [collection projection](../../../compiler/04_analyze/prepare/collection_io.php),
   [omitted arguments](../../../compiler/05_backend/lowering/runtime_calls.php),
   inventories and native reference profiles.

## Text inventory

Local PHP screen of the 66 string-function and 13 helper plan rows from
[sdk_runtime_plan](../../../runtime_next/string/sdk_plan.php). Expand adapter
names per flavor, resolve generated declarations, exclude existing roles and
module gates, then compare result and all parameter types and modes with
library_value. Count supplied arities from required through total. This
conservative screen checks a whole declaration, even when a shorter call
omits the unsupported argument. It does not prove body or bootstrap eligibility.

| First disposition | Adapter keys |
|---|---:|
| Ordinary string functions passing the shape check | 60 |
| General helper signatures passing the shape check | 8 |
| Already bound directly | 10 |
| Result outside ordinary vocabulary | 22 |
| Parameter outside ordinary vocabulary | 6 |
| Writable count parameter | 2 |
| Module gate | 1 |
| Separate lookup or overload resolution | 6 |

The 68 candidates cover 95 supplied arities. Six exceptional lookups are
three join/implode entries with existing vector roles, overloaded number_format
and the unqualified func keys for strlen and string_byte_from_int. They are
outside the candidate count. The 60 ordinary keys span 37 plan names.

| Group | Candidate plan names |
|---|---|
| Case and comparison | strtolower, strtoupper, lcfirst, ucfirst, ucwords, strcmp, strcasecmp, strncmp, strncasecmp, strnatcmp, strnatcasecmp |
| Trimming and construction | trim, ltrim, rtrim, chop, str_repeat, str_pad, pad_start, pad_end, chunk_split |
| Search and replacement | substr, substr_count, substr_replace, str_replace_first, str_replace, strtr, strpos, strrpos |
| Byte transforms | chr, ord, addslashes, stripslashes, bin2hex, quoted_printable_encode, quoted_printable_decode, str_increment, str_decrement |

Qualify each flavor independently. C++ and JS integer positions and pure
replacement fit. PHP position sentinels and mutable replacement counts do
not. Keep PHP replacement together across arities unless separately approved.
Check defaults, named argument gaps, receiver position, byte ordering,
bounds, diagnostics, locale assumptions and failure paths before removing a body.

The eight helper keys comprise hash_string, content_sha256, string_byte_at,
string_byte_len, string_byte_slice, string_utf8_codepoint_at,
string_utf8_codepoint_count and string_utf8_slice_codepoints. Separate
physical leaves and digest providers from authored text policy. Audit
UTF-8 invalid sequence semantics and bootstrap consumers before migration.
The current sdk_native_text filter handles string_functions only. Preserve
native peers, bootstrap dependencies and internal callers such as parse_str
using urldecode. Check emitted references and archives before pruning.
Keep boolean, nullable, callback, result, mutable and module extensions for
separate review. Shape compatibility alone does not authorize an alias.

## Proposed checkpoints and acceptance

1. Bind and execute the composed CSV operation on both backends. Checkpoint
   on argument traces, result handling, module isolation and cleanup before
   removing the installed bridge.
2. Complete CSV parity and qualify representative integer-returning,
   optional and receiver-based text calls. Checkpoint on cross-flavor
   behavior, installed publication and absence of self-recursion.
3. Migrate the compatible ordinary groups in batches. Record every retained
   flavor and native caller with a reason. Keep primitive and digest work separate.
4. Verify source and installed SDK producer/consumer combinations on dev002,
   incremental edits, failed publication, sanitizers, both default suites,
   LLVM application independence and symbol inventory. Compare allocations,
   execution, build cost and binary size to the baseline.

Extend [write_csv.phs](../../../compiler/tests/compiler_capabilities/standard_collections/write_csv.phs)
and streams.py. Retain all arities, mutation, byte counts and embedded NUL.
Add equal controls, multiple escapes, empty row versus empty field, vertical
tab and form feed, invalid controls together, later argument exceptions,
stream effects, unwritable streams and deterministic short/error writes
where the test harness permits. Check bytes independently of reader round trips.
