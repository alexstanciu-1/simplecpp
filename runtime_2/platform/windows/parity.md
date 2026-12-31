# Installed Windows Wide service and module checks

[parity.py](../../qualification/platform/windows/parity.py) exercises the private
Windows Wide pack through `scpp.cmd`. Use a native Windows Python with
assertions, a fresh work directory for each command and short paths for
AF_UNIX. Each application requests its own module. The sources and expected
outputs come from [independent_modules.py](../../../compiler/tests/compiler_capabilities/standard_collections/independent_modules.py)
and the [shared service checks](../../../compiler/tests/module_services.py).
The script copies the same service fixtures as `service_clients.stage`.
Importing the Unix walkthrough runner directly would require fcntl.

Run a focused selection in Windows PowerShell from the checkout.

```powershell
$check = 'runtime_2/qualification/platform/windows/parity.py'
$sdk = 'C:\private Wide'
python.exe -B $check $sdk C:\trial\services curl fcgi mysqli
python.exe -B $check $sdk C:\trial\base numeric.numbers datetime.clock filesystem.files json.json io.stream regex.regex
python.exe -B $check $sdk C:\trial\desktop process.process ui.ui webview.webview webview.attach --release
```

Append `--release` for Release. Other cases use the original
`module.case` labels, such as `curl.headers` and `process.fragments`.
The bare `mysqli` case in Windows PowerShell only runs the offline checks.
For live checks use the WSL driver below.

## Live database from WSL

Use an existing WSL MariaDB server binary, database initialization and client
tools, OpenSSL and a native Windows CPython with the Windows pipe API.
The following example assumes a new Windows work directory each time.

```sh
python3 -B runtime_2/qualification/platform/windows/live_database.py \
    /mnt/c/msys64/mingw64/bin/python.exe '/mnt/c/private Wide' /mnt/c/trial/live
```

The [driver](../../qualification/platform/windows/live_database.py) starts
the shared disposable database with `--skip-networking` and its own temporary
data directory, Unix socket, one-day server certificate and key. The server
needs TLS for the tested Connector/C 3.4.11 client. Client verification and
the machine certificate stores remain unchanged. The native app uses the
packaged Connector/C DLL and a unique local named pipe. The [test transport](../../qualification/platform/windows/database_pipe.py)
rejects remote clients and carries opaque byte streams over the child
process's standard pipes to the private Unix socket. It supports concurrent
connections, including the second connection in the cursor fixture.
The test closes pipe handles and Unix sockets and stops the server on
exit. Its temporary database, logs and keys are discarded. No TCP listener
or installed database service is involved.

## Windows 11 build 26300 evidence

The installed Wide pack based on 2fe9e2a4 with the Windows Android installer
and read-only lock fix passed the following Debug and Release checks.
This is representative coverage per module. The complete independent
module matrix and a native Windows database server were outside this run.

| Provider | Case and Windows inputs |
| --- | --- |
| numeric | numbers, including unsigned 64-bit hash output |
| datetime | clock, ISO round trip, UTC and local parses |
| filesystem | files, with the expected Windows predicate, directory scans, snapshots and staging |
| json | json, exact string encoding |
| io | stream, binary data and handle aliasing |
| regex | regex, scalar PCRE2 checks |
| process | process, using packaged PHP workers and Windows shell line endings |
| ui | Win32 event and ownership fixture in place of GTK display denial |
| webview | inert handle case plus WebView2 attachment, duplicate attachment rejection and close |
| curl | native file URLs, binary data, aliases, empty response and closed-handle failure |
| fcgi | Windows AF_UNIX, exact idle, extraction, oversize, reply, abandonment and finished-exchange results |
| mysqli | all seven shared offline and live outcomes against MariaDB 10.11.14, including prepared statements, typed cursors, transactions, receiver forms and failures |

The focused Debug checks also covered CSV, cURL headers, statement packs,
MySQLi sentinels, process callbacks, duplex channels and the installed
fragment worker. Release also covered regex callback order, MySQLi batches
and inert FastCGI handles. The [combined replay](../../qualification/wide_selection/check.py)
and [consumer replay](consumer.md) cover simultaneous module selection.

## Independent selection follow-up

The Windows 11 follow-up used a fresh private Wide pack from the same
source stage. The targeted checks above and the follow-up together covered
all 28 independent case labels in Debug and Release. This is cumulative
evidence from focused runs. The Win32 UI case exercises real windows in
place of the GTK-specific headless denial. The file URL, filesystem and
child process substitutions described above remain in effect.

| Module | Independent labels |
| --- | --- |
| numeric, datetime, filesystem, json | numbers, clock, files, json |
| io | stream, csv |
| regex | regex, rows, overloads, cells, keyed, outputs, nested, named, flagged, callback_order |
| process | process, callbacks, channel, fragments |
| curl | curl, headers |
| mysqli | batch, statement, sentinels |
| ui, fcgi, webview | ui, fcgi, webview |

The first flagged-capture replay exposed a Windows harness error. Python
decoded UTF-8 through the host code page, changing the byte offset of the
Greek and accented input. The Windows driver now selects UTF-8 before
loading the shared cases and writes the source bytes without newline
conversion. A direct comparison confirmed unchanged bytes for this fixture.
Both modes passed the original offset assertions.

[selection.py](../../qualification/platform/windows/selection.py) checks each
isolated build's LLVM manifest and selected provider generations. It
expects only the requested Wide module, the default packages and permitted
datetime or JSON companions. Numeric has no standalone archive. Each
selected archive must match the installed interface and its SHA-256 name.
The checker also requires the exact import services, permits the pinned
adjacent Connector/C DLL only for mysqli and rejects unrelated DLLs,
external provider markers and application native sources. Each of the
twelve providers was checked with these rules in at least one mode.

The [isolation replay](../../qualification/platform/windows/provider_isolation.py)
uses a temporary copy of the pack. Without regex selected the caller
received an unknown-function diagnostic. Removing the selected PCRE2
archive caused a checked build failure, preserved the existing executable
and allowed an unrelated filesystem build. Corrupt bytes were rejected.
Restoring the original archive allowed the regex application to run again.

```powershell
python.exe -B runtime_2/qualification/platform/windows/provider_isolation.py $sdk
python.exe -B $check $sdk C:\trial\captures regex.named regex.flagged regex.callback_order --release
```

## Replay a frozen Windows candidate

From a WSL checkout containing the candidate Git commit, set the following
variables to the full 40-character commit ID and existing absolute WSL paths.
Use a mounted Windows Python executable with assertions and the native pipe
API. Supply the reviewed Wide manifest beside its five input directories,
the six external notice texts and the archive directory described in
[the inventory](inventory.md). Set `vc_x64` to the MSVC 14.44.35207
`lib/x64` directory and `kit_lib` to the Windows Kits
`10/Lib/10.0.26100.0` directory containing `ucrt/x64` and `um/x64`.

```sh
bash runtime_2/qualification/platform/windows/replay_candidate.sh "$candidate" \
    --python "$windows_python" --wide "$wide_json" \
    --notices "$notices" --upstream "$archives" \
    --vc "$vc_x64" --kit "$kit_lib" --smoke
```

The [entry point](../../qualification/platform/windows/replay_candidate.sh)
requires its own contents to match the supplied Git commit. It exports
the compiler, tools and runtime trees directly from that commit. It
creates disposable directories under WSL and the native Windows temporary
directory. The smoke checks the reviewed manifest and provider files,
vendor archive hashes, native tool and notice pins, the six Core and
twenty Wide library hashes, rejection of changed libraries before a trial
is published, PowerShell observer syntax, all 28 case
labels, both source stages, native extraction and installer syntax. It never starts the database or builds an application.

Each WSL launch gets one private permit. Native Python must rename that
file before starting the requested operation. The driver allows up to two
retries only while the original permit remains and WSL exits with status 1
and the single `UtilAcceptVsock` diagnostic `accept4 failed 110`. A delayed
launch competes for the same permit. Any failure after entry stops the
replay. Run `python3 -B runtime_2/qualification/platform/windows/check_wsl_launch.py`
for local fault injection without a Windows launch.

For the approved candidate replay omit `--smoke`. Keep both output
streams in the local qualification log and preserve the exit status.
The host needs the private pack producer prerequisites, the local
MariaDB tools and OpenSSL described above, 7z for the archive audit,
an interactive Windows desktop and the installed WebView2 runtime.
Use a short native temporary path to fit the FastCGI socket name.

The full run installs and packages fresh Core and Wide SDKs, checks
strict provenance against the exported candidate and original archives,
and exercises relocated tools, project commands, combined clients and
the selector. Each profile also prepares a private trial with
`guest.py --frozen --replay` and verifies the PHP loader and real Release
link with `link_inputs.py`. The [concurrency check](../../qualification/platform/windows/concurrency.py)
builds nested timers and workers with only System32 on the launcher PATH,
checks the selected archives and runs both active and sleeping worker
waits in Debug and Release. These local checks never launch a guest.

For offline Android coverage append `--ndk "$windows_ndk"` to the full
replay with an absolute WSL path to the extracted Windows NDK r27c.
The option has no effect on smoke. Each relocated SDK publishes both
[target sets](android.md) using its packaged PHP, exercises installation,
rollback and removal, and links three JNI libraries. The driver requires
matching Core and Wide SHA-256 digests for every target. It leaves the
external NDK intact. This check covers native linking only.

Wide adds provider isolation, all 28 independent labels
in each mode, browser attachment, curl, FastCGI and the private database
oracle in Debug and Release. The driver retires both producer trees
before launching the [application-only checks](consumer.md).
It reports source and manifest digests and removes temporary trials
on completion or ordinary failure. A successful smoke only confirms
the orchestration. The full local run still uses the installed OS and
cannot certify a clean guest. The log and private inputs stay local.

## Native clock and wait errors

Run the following separately from the ordinary package replay. The driver
exports the candidate and test sources from the same commit, changes only
the temporary clock adapter, and publishes the resulting test SDK.

```bash
bash runtime_2/qualification/platform/windows/clock_errors.sh "$pin"
```

Debug and Release exercise clock reads, direct sleep and a timer-only
cooperative client. Each client checks Win32 code 4, a high-bit DWORD,
failure without a native code, invalid parameters and a real retry.
The timer client also checks that both frames retire before the catch.
The injected SDK is discarded and never used for the ordinary package run.

For a frozen SDK that predates the extra observers, use
`replay_supplement.sh` in place of `replay_candidate.sh` with the same
arguments. It exports the SDK from the supplied ancestor commit and
overlays four committed Python test drivers. Its log identifies both
revisions. It rejects compiler, runtime or tool changes between them,
excluding qualification files and this procedure. The ordinary candidate
driver always runs its own revision's tests.
