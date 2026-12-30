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
