# Stream I/O, managed Process and curl

Doc Status: normative

Projects select `io`, `process` and `curl` individually under `dependencies.runtime.modules`.
Build the matching archives with `SCPP_ENABLE_IO`, `SCPP_ENABLE_PROCESS` and
`SCPP_ENABLE_CURL`. PHP publishes the named flavor operations below.
C++ uses the general surface. Other flavors can use it with the project
`general_api` opt-in. The compiler binds each spelling to its native operation.
Copying a handle shares its state. Releasing the final handle releases its native resources.

## Stream I/O

| General | PHP | Source result |
| --- | --- | --- |
| io_open(path, mode) | fopen | result_or_false<file_stream> |
| io_tell(stream) | ftell | result_or_false<int> |
| io_write(stream, bytes) | fwrite, fputs | result_or_false<int> |
| | fputcsv(stream, fields[, separator, enclosure, escape, eol]) | result_or_false<int> |
| io_read(stream, length) | fread | result_or_false<string> |
| io_read_line(stream[, width]) | fgets | result_or_false<string> |
| io_seek(stream, offset[, origin]) | fseek | nullable<int> |
| io_rewind, io_flush, io_eof, io_close | rewind, fflush, feof, fclose | bool |

Strings carry bytes, including NUL. Open accepts r/w/a and their binary and update
variants. An invalid mode raises ValueError. A path containing NUL or an OS open
failure returns false. Reads, writes, seeks and close use the extracted handle.
All aliases share the cursor and observe close. A closed handle, incompatible
read/write access, negative byte count or nonpositive line width raises ValueError.
A line read includes its newline when encountered and consumes at most width
minus one bytes. Width one succeeds with an empty string. EOF before a line gives
false. A byte read at EOF succeeds with an empty string. Seek defaults to SEEK_SET.
SEEK_SET, SEEK_CUR and SEEK_END are available as source constants. Success clears
EOF and returns present zero. Invalid origin, offset outside native range or a failed
seek returns null. A write reports the count actually written.

### PHP CSV

`str_getcsv(record[, separator, enclosure, escape])` is a core string helper. It
returns one native `vector<string>` per input record. A completely blank record
returns one empty string. The parser also preserves quoted empty fields, empty
columns, doubled enclosures, embedded line breaks and NUL bytes.

`fputcsv` accepts a writable file stream and a `vector<string>`. It writes fields
in order and returns the byte count including the ending (a newline by default).
Evaluate all supplied arguments before control validation. Validate separator, enclosure and escape in that order. Format the complete row before checking stream writability and issuing one ordinary byte write. Propagate its count (including zero or a short write) or failure without retry. A formatting failure writes nothing. An explicit empty ending contributes no bytes. Quote fields containing space, tab, CR, LF, separator, enclosure or an enabled escape. Within quotes double an enclosure unless it is itself the active escape or the immediately preceding byte was the active escape. Repeated escapes do not cancel.

Both helpers use single-byte separators and enclosures, defaulting to comma
and double quote. The default escape is backslash. An empty escape disables it.
CSV scanning uses byte comparisons and ASCII whitespace. For round trips of
fields containing backslashes and quotes, pass an empty escape to both helpers.

## Managed Process

Build tools can use the process module's [function-fragment client](compiler_frontends.md#calling-the-fragment-frontend-from-simple-c)
to retain one compiler worker across requests for registered sources.

On Linux, `new process_channel(executable, args, cwd)` opens a persistent duplex
channel to one worker. It inherits the parent's stderr. Pass an absolute executable,
a vector of literal arguments and an absolute working directory or the empty string.
Aliases share the worker. Before an exchange call `$channel->renew($milliseconds)`
with a positive timeout. Each `$channel->step($wire, $sent)` waits for readiness,
advances the supplied byte offset as it writes, and returns available output bytes.
Start the offset at zero and keep the wire stable across steps. A step may return
an empty string after making write progress. Framing belongs to the caller.
The provider renews its monotonic 60-second deadline after each validated reply.
EOF, I/O failure and timeout raise an exception and close the channel. Explicit
`close()` is idempotent. Closing or dropping the last owner releases the worker.

The general surface publishes process_start(executable, args, input, timeout_ms[, cwd])
returning result<process_handle>. Executable, input and cwd are strings, args is a
vector<string> and timeout_ms is an integer. Linux launches the absolute executable
directly using literal arguments. An optional nonempty cwd must be absolute.
Executable paths, cwd and arguments reject embedded NUL. Standard input and both
captured outputs support binary data. Launch requires the default SIGCHLD disposition
and exclusive ownership of child waits. Unsupported hosts return a checked error.

On desktop Runtime 2, native failures during launch, observation, waiting,
termination, capture or explicit close of a managed child use
[SystemException](exceptions_v0_2.md). The same rule covers channel
and fragment worker clock, readiness, read and write failures. Capture
the original POSIX or Win32 code before cleanup. Preserve the existing
message, empty source location, result layout and prior destination.

A failed capture read can report the same message as premature EOF.
Only the failed native call carries a system error. Invalid arguments,
closed handles, elapsed channel deadlines, malformed worker replies
and a later use of a handle whose wait ownership was already lost
remain ordinary failures. An interrupted or temporarily unavailable
transfer retains its existing retry behavior.

process_poll, process_stop and process_close return result<bool>. A pending poll
succeeds with false. A zero timeout disables timing out. Poll observes elapsed
monotonic time and initiates termination when the timeout expires. Explicit stop
preserves collectability. Close reaps as needed, releases capture storage and
succeeds on repeated close. Child exit status, including 127, is observable
separately from an error starting the executable.

`process_wait(handle)` returns `result<bool>`. It blocks until the managed
process is complete and returns true, or returns a checked error. It enforces
the timeout selected at launch, with zero meaning unlimited. It leaves the
handle open for `process_result`, including after timeout or explicit stop.

process_result requires an open, completed process and returns result<process_output>.
Its read-only fields are stdout_text, stderr_text, exit_code, signal, timed_out and
stopped. A signal exit has exit_code −1. A snapshot retains its contents after
close and after releasing the handle.

## curl

The general surface publishes curl_request_init([url]), curl_request_setopt(handle,
option, value), curl_request_exec(handle), curl_request_getinfo(handle, selector),
curl_request_errno, curl_request_error, curl_request_reset, curl_request_close and
curl_request_strerror. Init returns result<curl_handle>. Setopt, reset and close
return result<bool>. Exec returns result<curl_response>. Getinfo returns result<mixed>.
Errno returns int. Error and strerror return string. PHP uses the matching curl_*
spellings. Its init returns a falseable handle, exec a falseable body string, and
setopt/reset/close return bool. PHP getinfo returns a boxed scalar, a table when the
selector is omitted, or boxed false on error.

| Option | Accepted value |
| --- | --- |
| CURLOPT_URL, CURLOPT_CUSTOMREQUEST, CURLOPT_USERAGENT | Text string without NUL |
| CURLOPT_POSTFIELDS | Binary string including empty |
| CURLOPT_HTTPHEADER | vector<string> of header lines without NUL |
| CURLOPT_TIMEOUT, CURLOPT_CONNECTTIMEOUT | Nonnegative integer seconds |
| CURLOPT_RETURNTRANSFER, CURLOPT_POST, CURLOPT_FOLLOWLOCATION, CURLOPT_SSL_VERIFYPEER | Bool or integer |
| CURLOPT_SSL_VERIFYHOST | Integer 0 or 2 |

Boolean option values use the integer overload's zero/one interpretation. PHP
also accepts mixed and inspects its kind, including packed strings for headers.
RETURNTRANSFER retains the body-returning behavior in this surface. Empty
successful responses carry an empty body. HTTP error status codes still produce
a response on successful transport. Redirect following defaults to off and TLS
verification defaults to on.

Response snapshots have read-only fields status_code, headers, body, effective_url,
content_type, total_time_ms, header_size, request_size and redirect_count.
Headers are nonempty lines with trailing CR/LF removed. The seven selectors are
CURLINFO_RESPONSE_CODE, CURLINFO_EFFECTIVE_URL, CURLINFO_CONTENT_TYPE,
CURLINFO_TOTAL_TIME_MS, CURLINFO_HEADER_SIZE, CURLINFO_REQUEST_SIZE and
CURLINFO_REDIRECT_COUNT. CURLINFO_HTTP_CODE is an alias of CURLINFO_RESPONSE_CODE. The PHP table uses the corresponding lowercase keys and
also includes http_code. Source constants have module-local identities. Their
translation and the libcurl headers belong to the native provider. Reset clears
options, diagnostics and cached response. Close invalidates aliases. Returned
snapshots survive both operations.

## PHP process observations and shell output

Selecting the process module exposes `memory_get_usage([bool]): int` and
`memory_get_peak_usage([bool]): int`. They report the current process RSS and
peak RSS in bytes on Linux. Either value of the optional flag selects the same
process metric. An unavailable measurement returns zero.

`shell_exec(string): result_or_false<string>` runs a command through the Linux
host shell and captures stdout byte for byte. Stderr is inherited. An empty
command or an embedded NUL raises an Exception before execution. Failure to
open, read or close the pipe returns false. A successfully collected stream
can be empty, and a nonzero child exit status preserves the captured output.

### Standard streams

The general I/O API exposes `io_stdin()`, `io_stdout()` and `io_stderr()` as
ordinary `file_stream` handles backed by the C runtime standard streams.
Each call creates a wrapper. Aliases of the wrapper share its closed status.
Closing a writable standard-stream wrapper flushes it. Closing or dropping a
wrapper leaves the process stream available to other wrappers and host code.

Check the byte count from `fwrite` for short writes and the boolean from
`fflush` before waiting for another request. A failed line read returns false;
`feof` reports EOF and `io_error(stream)` reports the C stream error indicator.
A partial final line is delivered before EOF. A byte read returns an empty
string at EOF, or false on an error before any bytes are read. OS stream and
signal policies, including the host's broken-pipe policy, apply.

### CSV reader compatibility for authored providers

Validate separator, enclosure and escape widths in that order before scanning.
Remove one final LF and then one final CR if present. Skip ASCII whitespace
other than the separator only to recognize a leading enclosure. In ordinary
unquoted fields preserve whitespace and interior enclosure bytes, and strip
the same line ending from the field. Within quoted data a doubled enclosure
contributes one byte. An enabled escape and its following byte are both
retained, with enclosure handling taking precedence. Preserve text between
the closing enclosure and the next separator. Restore the removed record
ending inside an unterminated quoted field. Preserve embedded NUL, high
bytes, empty columns and the existing one-empty-string blank record.
