# Runtime 2 function-fragment client candidate

Doc Status: planning

The opt-in process publisher adds the four existing general fragment functions
to the cumulative channel-capable archive. The installed launcher uses the
existing process catalog selection and the stage's PHP worker. The previously
published channel generation remains loadable on its exact pin.

[The authored client](../../../runtime_2/process/fragment.phs) owns the protocol
state, byte buffers, source handles, deadline and typed result construction.
Requests send their bounded ASCII headers and raw source/path bytes in order.
The parser projects signed 64-bit numbers using checked arithmetic, reads
length-delimited bytes and publishes one readonly result after all fields have
arrived. A diagnostic reply keeps the source registered. A broken transport or
invalid response retires the shared session. A staged destination stays live
when a replacement throws.

[The existing POSIX adapter](../../../runtime_2/process/child.c) adds a private
captured-stderr mode using its current tempfile, startup and cleanup paths.
A directional readiness probe and a one-read tail observation serve the
fragment owner. The launched worker sees the same binary socket on stdin and
stdout. The authored client starts another 30-second monotonic window after
each transfer that makes progress. The error message includes up to 4096 bytes
of captured stderr.

The archive uses `ordinary-opaque-record-v1` for the readonly session argument
and admits `inline<function_fragment>` at the exact fragment parser endpoint.
The ordered descriptor supplies the boolean, canonical string vector, three
span words, error path, error offset and error text. LLVM uses the previously
qualified checked return and per-field record ownership. Selection validates
the descriptor's shape and the exact collections generation.

## Focused WSL evidence

Base `db4ac8ac090d5d078b70fd4447652ccd4f02a5eb`. The library generation was
`e19a6288cffb8081ece3283da599bf5cc5c4c62db3e22a2d291a49cdb4ad1977`, with
archive `22ab2f4dc28057f56c5042f4a92d1129298e167420145f3c43232922bd8ee0e3`
and collections `15cc22dae34325b3da943ec2353a57093141d1b2a9ea95d121c995400aede5ac`.
[The launcher qualifier](../../../runtime_2/qualification/process_fragment/check.py)
runs the existing worker fixture across two source units and launches the
ordinary worker script. Debug, release and preview exercised repeated
queries, diagnostics followed by valid fragments, multiple registered
snapshots, a raw binary reply split across reads, alias closure and reaping
when a session unwinds through an exception.

Failure probes compare exact output and one reap for malformed headers,
negative length, signed overflow, invalid span, partial byte payloads and
partial parameter vectors. A worker writes over 256 KiB to stderr, and both
clients preserve only the last 4 KiB including an embedded NUL. The timeout
probe observes the original 30-second host request, compresses the wait in
the disposable harness and confirms rollback and final reaping in both builds.
The current and previous exact archive selections, wrong carrier, bad member
order, stale collection pin and detached stock-worker exchange were checked.
The application executable links one process archive and only `libc.so.6`.
