# Runtime 2 installed I/O byte-sink proof

Doc Status: planning

This focused experiment starts from
`837d2ac1fd1ab5ab56e8bb737fa6d74637070743` on Linux x86-64 glibc under
WSL. The [preview manifest](../../../runtime/metadata/io_publication.json)
publishes 25 operations, three handle types and three seek constants.
The [ordinary stream contract](../../stream_process_curl_modules.md#stream-io),
[offline stream suite](../../../compiler/tests/compiler_capabilities/standard_collections/streams.py)
and [frozen lowered I/O witness](../../../compiler/tests/fixtures/lowered_ir/io_module/main.phs)
exercise shared cursors, handle forwarding, alias close, seek, a live stdin/stdout
exchange, and CSV argument and byte behavior.

The first reusable operation inside `io_write`, PHP `fwrite` and `fputs`,
and the output step of `fputcsv`, is one byte write to a live writable
stream. This experiment supplies the C process stdout stream and tests
that operation before choosing a Runtime 2 source handle. The trusted
publisher alone admits the private host call. No stage script installs the
qualification package. A consumer explicitly selects the ordinary
archive to call `io_proof\write_stdout(const string&): result_or_false<int>`.

The provider reads the installed canonical string view synchronously and
removes its storage terminator from the length. It keeps embedded NUL
and high bytes. Linux x86-64 `fwrite` and `ferror` signatures reuse the
existing filesystem ABI facts, and a C17 check verifies those signatures
and the additional libc `stdout` pointer symbol and alignment. The
provider performs one `fwrite` with element width one, including empty
input. It queries `ferror` only after a zero-count nonempty write. The
authored wrapper maps that error to ordinary false and retains every
other count, including zero and a short count. It neither owns nor
flushes the process stream. The target metadata update gives the
experimental stage a new ABI identity, so the canonical text and test
packages are published for that exact target.

## Installed evidence

After staging and publishing compiler metadata and canonical text, run
`python3 -B runtime_2/qualification/io_stdout/check.py "$stage" "$work"`.
The [focused qualifier](../../../runtime_2/qualification/io_stdout/check.py)
uses a relocated stage and caller with spaces in their paths. It publishes
the sink, relocates the archive, and removes its build tree. It also
publishes the [existing authored CSV formatter](../../../runtime_2/fields/write.phs)
with its five ordinary arities, then removes its source and build tree.
Using the ordinary launcher in debug and release, the sink emitted
`A 00 B ff` byte for byte and delivered the complete separately formatted
row `"a,b",c 00 ff LF`. Product link manifests contain the pinned sink
archive and, for the CSV client, its pinned formatter. Neither product
uses application C++, a native adapter, or fallback. Dynamic linkage
is libc only. The unrelated program links neither archive.

| Artifact | Publication SHA-256 | Archive SHA-256 |
| --- | --- | --- |
| Byte sink | `a16fce414d1512f956eabd7db866b3551314e5d5d909a7eacd09852b39a0ab57` | `2cbefd173ff22906405585f4224274ea66c25fc76a1adb9c59c9dd792c499384` |
| CSV formatter | `f8e7aa023f8100b4105f73c4043208b5de197a0050b2114a82f1b2f641c9246b` | `fa7a55c472677a7fe074e90b75a631ff671fecd4c97fee2b7f21976c18c09ed5` |

The controlled run preloads the interposer into the exact executable built by
the ordinary launcher, leaving compiler and linker selection intact. It
asserts four writes of width one, with lengths 4, 0, 4 and 5, and exactly
two error queries on the latter two calls. The outcomes are present 2,
present 0, present 0, and false. The last failed `take` preserves the
previous destination value 37. The same source checks using preview
`io_stdout` and `io_write` matched all four outcomes and emitted exactly
`A 00`. The native harness separately allowed one final empty write
from libc++ iostream teardown, identified by its stack. The preview
`libscpp_io.a` digest was
`25e101a904678b7cf61dfdc5aa64d098fc3628745685a27971a86f164b42b222`.

Removing or damaging the sink archive rejects the warm launcher build.
Restoring exact bytes recovers it. The launcher rejects the ordinary
operation with no dependency, the host intrinsic with the dependency,
and the host intrinsic from a source library copying the trusted name.
The original frozen witness still rejects `runtime::io`. The catalog
bytes remain identical.

A separate pipe-captured comparator wrote `first` through the stream,
then echoed `second`. The preview produced `firstsecond`. The experimental
stage produced `secondfirst` without an intervening flush. The stdio
write remains buffered while Runtime 2 echo writes to the descriptor.
Changing the counted write to flush implicitly would add a host effect
outside the preview write contract. Public standard stream integration
needs a shared output ordering decision.

## Remaining preview surface

| Surface | Published operations still to bind | Provider constraints |
| --- | --- | --- |
| Standard and owned stream acquisition | `io_stdin`, `io_stdout`, `io_stderr`, `io_open` / `fopen` | Nominal retained `file_stream`, fresh borrowed wrapper per standard-stream call, matching mode validation, prior owner reservation before file creation or truncation, false on path NUL and OS open failure, and an owned `result_or_false<file_stream>`. |
| Output | `io_write` / `fwrite` / `fputs`, `fputcsv`, `io_flush` / `fflush` | Live/writable checks with preview error transport, source alias and arity binding, ordered readonly argument snapshots for CSV, complete row before stream check and write, explicit flush. Mixed echo and standard stream output ordering shown above. |
| Input and status | `io_read` / `fread`, `io_read_line` / `fgets`, `io_eof` / `feof`, `io_error` | Shared `FILE` state, readable guard, exact length/width checks, successful empty byte reads at EOF and empty width-one lines, false on line EOF, partial line, error indicator and owned-byte publication. |
| Position and lifetime | `io_tell` / `ftell`, `io_seek` / `fseek`, `io_rewind` / `rewind`, `io_close` / `fclose` | Signed native `long`, exact `SEEK_SET`, `SEEK_CUR`, `SEEK_END`, nullable seek, clear EOF on successful seek, shared alias invalidation, one final close for owned streams, and borrowed close flushing without closing the process stream. |
| Unix endpoint I/O | `io_unix_listen`, `io_unix_listening`, `io_unix_accept`, `io_unix_connect`, `io_unix_connected`, `io_unix_close_listener`, `io_unix_close_connection`, `io_unix_read_line`, `io_unix_set_timeout`, `io_unix_write_all` | Separate retained `unix_listener` and `unix_connection` identities, trusted Linux socket and time ABI, socket lifecycle and endpoint-specific cleanup, path and timeout/error semantics. |

The ordinary file prototype qualified private v3 aliasing and allocation
before open. Public source identity, a falseable carrier that can also
hold a successful empty handle, transfer rules, and the catchability of
native `ValueError` remain review items. In prior preview runs,
`stream is closed` and `unsupported stream mode` bypassed the source
root catch while executing its finally. The existing path-based
filesystem provider closes its stream inside each call and cannot carry
this shared lifetime. The CSV formatter addresses rendering before the
stream operation. It leaves the public argument snapshots and handle
validation to the eventual adapter.
