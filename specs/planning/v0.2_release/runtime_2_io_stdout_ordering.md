# Runtime 2 selected stdout ordering

Doc Status: planning

On the isolated branch composed from
`8f8c630e4236acac7b8f1d196581c8dd57ce9c4e`, a private installed target
now shares libc stdout between echo and the ordinary byte sink.
The [first byte-sink proof](runtime_2_io_stdout_sink_proof.md) distinguished
the preview's `firstsecond` from Runtime 2's `secondfirst` for one ordered
stream write followed by echo. Preview echo sends text, booleans and
numbers through one `fwrite(stdout)` per rendered output. Runtime 2
Core uses a descriptor write loop for bytes and `dprintf` for words.

Run the private [target selector](../../../runtime_2/qualification/io_stdout/select_target.py)
on the disposable stage before publishing compiler metadata and canonical
text. The stdio facts participate in the target ABI fingerprint and
ordinary package publication. Applications cannot select the target by
requesting a module. The default target bytes match the joined baseline.
Core's debug and release programs still use `write` and `dprintf`,
and both reject an archive from the selected target as incompatible.
The public `io` alias stays omitted.

In the selected target, byte and cursor echo and the private stream write
reach one shared `fwrite` emitter. Signed and unsigned integer echo first
formats into a fixed 21-byte stack buffer using qualified LP64
`snprintf`, then calls the same sink. C17 qualification checks the
shared file symbol, `fwrite`, `ferror`, `fflush`, and the numeric format
boundary. The stream still returns its actual count, checking `ferror`
only for a nonempty write returning zero. Echo requires the full count,
reports `echo: stdout write failed`, and uses the ordinary cleanup and
pending diagnostic route. The explicit proof export `flush_stdout`
returns the boolean from one `fflush(stdout)`.

## Focused evidence

The [installed qualifier](../../../runtime_2/qualification/io_stdout/check.py)
ran from a detached caller against a relocated stage on WSL x86-64.
The launcher debug and release results both matched a preview PHS
consumer with the same operation order and controls. The following
comparisons used the ordinary launcher-built Runtime 2 products and,
where called for, a host interposer over the selected libc calls.

| Observation | Result |
| --- | --- |
| Stream write, then text, signed word, unsigned word and bool echo | Output preserves the order and bytes, including NUL and 0xff and a signed word at its minimum. |
| Echo, then stream write | Output preserves both positions and includes NUL and 0x80. |
| First group before and after the explicit flush | No data reaches the pipe before the call. The pipe is immediately readable after the call. The interposer checks exactly one application flush. |
| Redirect to a regular file | Same exact bytes and application exit 17. |
| Short echo | One short write, no retry. Exit 1, stdout `before:br:finally`, stderr `echo: stdout write failed\n`. The finally ran and the root catch did not consume the diagnostic. |
| Explicit flush to `/dev/full` | Small buffered write returned its full count. Flush returned false and the application exited 19 with empty stderr. |
| Short, zero and error stream writes | Existing counted stream probes match, including preservation of the prior integer on failed `take`. |

Selected sink generation
`423da405d058470b24df80c598cbf9b194c6274c9f269cf1e778a9e7b0b7dd1f`
contains archive
`2d2ebe2a475a0b9eb6db34cdb5af3a67c5ad632870e30f5937c1a5f357054af0`.
Selected products remain libc-only, with exact ordinary archives and
no application C++ or fallback. The focused run did not extend to
terminal line buffering, concurrent writers, or general stream handles.

## Performance boundary

The normal Core echo operations retain their existing code paths and
library dependencies. The private target adds a libc stdio lock and
buffering to byte delivery, so short redirected writes can share kernel
writes. Explicit flushes and immediate host failures control when
syscalls are paid. Numeric output pays for stack formatting plus the
shared stdio call instead of the direct `dprintf` call. There are no
added language heap allocations on that formatting path. No timing or
syscall-count claim is made from the focused test. The next performance
comparison should separate small byte, numeric and flush-heavy output
with a tty, a pipe and a regular-file destination.

## Standard output error indicator

A separate private export `error_stdout(): bool` qualifies the
`io_error` observation on known-live stdout. It reads `ferror` once,
treats every nonzero value as present, and leaves the indicator unchanged.
The debug and release applications and the corresponding native preview
`io_error(io_stdout())` read clear before an explicit flush. Both remain
clear after a successful flush. With stdout redirected to `/dev/full`,
both observe the indicator set on two successive queries after flush
returns false. The private sink publication for these three exports is
`2d17fa97ad32773d5bda2936534f031cb868ae949c2f61bf6d10d542c08eb983` and
the archive is
`2d7416d439fe3397295e0c9166550688bed301f95de1e7a46ceffc445b9d712b`.

The scoped stdout operations establish the inner write, flush and error
observations. General source signatures for those operations still
require an admitted nominal `file_stream` and its shared state. Owned
files also require a falseable carrier that can distinguish absent
from a successful empty handle, with admission, return, copy, and
cleanup through the real launcher.
