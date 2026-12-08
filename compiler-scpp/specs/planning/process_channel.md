# Interactive process channel investigation

Doc Status: planning

Tested locally on WSL2 Linux against `6c257aa4f`. The [on-demand probe](probes/process_channel/probe.cpp)
uses the private interactive launcher from `runtime/src/process/process.cpp` in the
same translation unit. It shares the real process handle's ownership and cleanup.
The candidate I/O loop is experimental. The runtime publication, fragment client
and PHP provider continue to use their existing implementations.

## Reuse boundary

The fragment client attaches stdin and stdout to the peer of one full-duplex
Unix socketpair. The parent socket supports nonblocking send and receive per
call. The launcher already handles exec errors, working directory, process
group creation, ownership after fork, descriptor lifetime and child reaping.
The fragment client duplicates the socket for a buffered FILE reader and sends
the complete request before reading. Its two 30-second socket options time
individual blocking operations. It captures stderr in a private file for
diagnostics. The provider inherits stderr and uses a 60-second deadline that
advances after each complete reply.

One bounded I/O step can accept pending input, writable receive storage and a
monotonic deadline. It waits for read readiness and, while bytes remain, write
readiness, and moves bytes in either direction. A consumer owns framing, unread
bytes, validation and deadline renewal. A published channel should distinguish
EOF, timeout and OS failure. Aborting an incomplete exchange must invalidate
all aliases and reap the worker. Use one reader per session to preserve bytes
read ahead, and allow the launcher to inherit stderr for provider sessions.

## Observations

- The worker read the first of 64 ordered 4 KiB requests, wrote part of its
  128 KiB reply until EAGAIN, and stopped itself. The parent filled the other
  direction to EAGAIN before resuming the worker. Both directions really
  stalled. The parent verified every byte of 256 KiB input and 8 MiB output,
  including frame order, then completed another exchange on the same worker.
- With a 150 ms deadline both a silent worker and one sending a byte every
  10 ms timed out at 150 ms with input still pending. Explicit close with an
  alias and last-owner destruction each reaped the direct child. Closing twice
  succeeded. Partial output followed by EOF was detected and exception unwinding
  cleaned up. The parent descriptor count returned to baseline.
- The same channel completed the actual PHP fragment worker's greeting,
  registration and parse, including the length-prefixed parameter name.
  The probe uses known replies as its oracle. The production protocol parsers
  and a source-language binding were outside the experiment.

## Reproduction

In an isolated checkout with the process publication enabled, run:

```sh
cmake --preset default -DSCPP_ENABLE_PROCESS=ON
cmake --build --preset default --target scpp_process
clang++ -std=c++23 -stdlib=libc++ -O2 -Wall -Wextra -Wpedantic \
  -Iruntime/src/process -Iruntime/src/sequence \
  -Iruntime/generated/private -Iruntime/generated/public \
  compiler-scpp/specs/planning/probes/process_channel/probe.cpp \
  build/clang/libscpp_runtime.a -pthread -o /tmp/scpp-channel-probe
timeout 12 /tmp/scpp-channel-probe "$(command -v php)" "$PWD/compiler/host/fragment_worker.php"
```
