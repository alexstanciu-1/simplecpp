# Staged direct cooperative task archive

Doc Status: planning

This private installation uses the unchanged eight-mode source fixture
qualified at `d35516d0a`. Stage Runtime 2 in a disposable prefix and explicitly
select both the compiler catalog and the private scheduler archive.

```sh
bash runtime_2/stage.sh "$stage"
php8.5 "$stage/compiler/metadata/publish.php" "$stage/compiler/generated" --profile=cooperative-word-v1
php8.5 "$stage/publish_text.php"
php8.5 "$stage/publish_cooperative.php" --activate
"$stage/scpp" run /absolute/path/to/application -- arguments
```

The installer builds [the scheduler](../../runtime_2/cooperative/scheduler.phs)
as ordinary Simple C++ and validates its six physical roles, current target,
and host sleep ABI. It packages that object with the fixed LLVM 2 frame
adapter, then selects the hashed receipt and archive under
`compiler/generated/private-cooperative`. The transient SDK-library interface
is removed with the publisher's temporary work. The installed receipt contains
an artifact digest and target identity. It exposes no source module or callable
role. Only the publisher can bind the internal resume and bounded sleep
operations while compiling the scheduler source.

The launcher admits the frame service only for the selected catalog and
installed receipt. It adds the archive only when a lowered unit requests the
service. LLVM manifest reuse checks the selected generation and hashes, and the
native link step compares the exact path and digest against its link plan.
Applications with no task use add no scheduler archive.

The [staged installation qualifier](../../runtime_2/qualification/authored_scheduler/check_installed.py)
starts from fresh default and opt-in prefixes. It replays all eight original
source modes via `scpp run` in debug and release builds, verifies the two source
units, and checks the exact archive input in each manifest. The test binary
links libc only and resolves `clock_nanosleep@GLIBC_2.17`. The frame and
scheduler operations do not appear in the executable's dynamic exports. The
ordinary default catalog denies the authored async source. Selecting the
compiler catalog without installing the archive denies the service. A warm
or cold damaged archive, missing file, malformed receipt, or mismatched
target rejects before link, and restoring the exact input makes the same
source runnable again.

The initial private wait behavior retired the pending frame followed by its
waiting parents, then exited. This baseline is recorded below. Neither this
archive nor its compiler catalog is a default installation.

## Ordinary SDK activation

`bash runtime_2/stage.sh "$stage" --cooperative-async` installs the selected
catalog, canonical text, and the verified scheduler as one relocatable SDK.
The opt-in can compose with the existing boxed catalog. Existing async programs
retain their source and manifests. The [ordinary installed probe](../../runtime_2/qualification/authored_scheduler/check_sdk.py)
covers the unchanged managed source, text, checked Result, nullable text and
suspending finalizer fixtures in debug and release. It also checks archive-only
dependency selection, retirement, and recovery after missing or damaged selection.

A two-source witness wraps a suspended child and parent in a synchronous catch
and finally. The qualified Linux preview's `nanosleep` observes an injected
`EINVAL`, resumes the child's finalizer, reports the original error to the catch,
runs caller finally and exits 0. The installed Runtime 2 path observes `EINVAL`
from `clock_nanosleep`, retires the child then parent, reports
`runtime_2 cooperative wait failed` and exits 1 before synchronous finally.
This was the baseline Alpha gate.

## Bounded timer failure comparison

Run `check_wait_modes.py PREVIEW_CHECKOUT SDK` from the
[authored scheduler qualification](../../runtime_2/qualification/authored_scheduler/check_wait_modes.py).
The preview checkout needs the native archive built with the Clang preset.
The probe compares two source units compiled through the native preview and the
ordinary installed Runtime 2 launcher. Its real mode delegates 37 ms and 11 ms
waits to each host library. The other modes intercept only those binaries'
wait calls. The probe records `clock_gettime` calls separately.

| Mode | Native preview observations | Initial Runtime 2 observations |
| --- | --- | --- |
| Real waits | 37 ms then 11 ms, original error observed, leaf and parent retire, synchronous finally runs | Same request lengths and source effects |
| Repeated EINTR | 86400 s, 9,000,123 ns, 4,000,456 ns, 3 ms, then the separate 11 ms timer | Same requests, replacement error and finally |
| EINTR followed by EINVAL | 86400 s, 9,000,123 ns failing with EINVAL, then 3 ms and the separate 11 ms timer both succeed | Stops after EINVAL, retires leaf then parent, no synchronous finally |
| Late EINVAL | 86400 s succeeds, 3 ms fails, separate 11 ms timer succeeds | Stops after EINVAL with the same retirement |
| Every wait reports EINVAL | 86400 s, 3 ms, and the separate 11 ms timer, replacement error reaches the catch and finally runs | Stops after the first failed chunk with the same retirement |
| INT64_MAX and EINVAL | Five consecutive 86400 s requests before the bounded observer stops the program | Stops on the first failed chunk |

Neither binary refreshes a deadline or calls `clock_gettime` during these
waits. On ordinary-sized timers the preview consumes a whole requested chunk
when a permanent wait error terminates it, even after EINTR. It resumes only
after attempting the remaining chunks. For INT64_MAX milliseconds, repeating
that behavior under continuous immediate failure would attempt
106,751,991,168 host calls before resuming. Skipping future chunks after one
error changes the later-successful-chunk trace.

## Approved Runtime 2 wait policy

A permanent host wait failure restores the prior scheduler activation and
retires the selected frame followed by its waiting parents. Frame retirement
drops active owned values and saved errors. A suspended producer's finally
body does not resume, and pending async return or throw state is canceled.
The synchronous waiter receives an owned, originless `Exception` with message
`runtime_2 cooperative wait failed`. Its ordinary catch and finally execute.
A failed attempt to acquire the exception uses the existing allocation failure
path after frame retirement. No destination is committed on either failure.
A surrounding scheduler can catch a nested synchronous wait's error and then
suspend again on its own activation.

Normal success and EINTR retry behavior are unchanged. The checked error
bounds permanent failures to the first failed host call, including an
INT64_MAX timer. The revised private archive receipt rejects the original
fail-stop archive. Use `--fail-stop` with the bounded comparison to reproduce
the baseline on its original SDK.
