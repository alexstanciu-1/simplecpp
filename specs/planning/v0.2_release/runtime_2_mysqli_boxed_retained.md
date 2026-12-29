# Runtime 2 retained mysqli parameters with mixed slots

Doc Status: planning

The opt-in packed-history SDK admits the existing PHP
`mysqli_stmt::bind_param(string, mixed& ...)` form alongside typed slots.
Preparation still requires named caller slots and a fresh, confined statement.
It rejects dynamic values and temporary mixed values. The previous associative
package continues to admit its typed slots.

The publisher verifies a new private bridge export with the existing parameter
shape. The 16-byte address description and the 24-byte mixed value layout stay
the same. An LLVM-generated callback reads the current mixed value when
`execute()` captures the parameters. It sends counted text, scalar bits, or
SQL NULL to the existing synchronous Connector/C adapter. The callback
borrows the current text through the synchronous host call. The private
retained descriptor adds one callback pointer.

Binding validates the type codes and statement arity. Execution accepts
SQL NULL with any valid code. Present values require the exact matching
kind for `i`, `d`, `s`, or `b`. A mismatch frees the capture, discards any
previous response, and returns false with `bound argument type mismatch`.
Allocation failure while replacing the binding or reserving a capture
preserves the prior response. The existing unwind path releases temporary
and retained storage.

The [focused qualifier](../../../runtime_2/qualification/mysqli/boxed_retained/check.py)
uses native Connector/C preview, installed Debug and Release, and a
disposable WSL Unix socket. It compares binary data containing NUL and FF,
present-empty bytes, null and scalar values, invalid binding replacement,
and mismatch/retry. It checks the selected archives and absence of native
application code, runs allocation denial and release counters, replays typed
slots with the prior package, and restores the current pin in a warm project.

Stage with `bash runtime_2/stage.sh NEW_DIRECTORY --boxed-sdk`, then activate
the staged mysqli publisher. The qualifier takes the relocated SDK, previous
compatible mysqli package directory, a new work directory, and the native
preview executable built from its unchanged `main.phs`. Direct
`db_execute(stmt, types, dynamic)` remains a separate publication row.

The focused run on base `d8d6420f84bd916429199786f056befba01b20f5` selected
publication `936e7685b6604a0ebeb6c4d42073723c128027d8a8a75aee37393892177655e6`
and archive `3993a5dd71fee4f9e23b5d5a8b0bf606228458e25ab83c99042e7f2c197893ec`.
The previous associative publication
`3ffbf802095887610913b78e2a012058ca61819f88dc54f58da8c4926bfe0a38`
rejected the mixed call and ran the typed control. Each installed mode freed
two of two descriptors and five of five execution captures, and sent four
executions to Connector/C in the ordinary run, including one rejected
capture. The two injected allocation failures per mode each preserved the
prior unread SQL response and retried successfully, with one of one
descriptors and two of two captures freed in each injected run.
