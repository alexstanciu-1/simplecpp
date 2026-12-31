# Linux Wide provider replay

Doc Status: planning

The [preview module gate](../llvm_module_profiles.md) selected twelve
modules and recorded representative offline observations. The
[installed P01 driver](../../../../runtime_2/qualification/support_witnesses.py)
also has three hosted service routes and a combined desktop selection.
Its complete differential corpus belongs on dev002. The following focused
replay uses the same inputs and behavior checks where applicable.

## Coverage comparison

The original [Wide application](../../../../runtime_2/qualification/wide_selection/main.phs)
requests all twelve modules. Its executable path replaces text using two
regex callbacks and observes a WebView ready event in a GTK window. The
boxed variant adds JSON and query operations. These paths alone cannot
verify the other providers or actual WebView message dispatch.

| Module | Original independent probes | Focused installed check |
| --- | --- | --- |
| numeric | numbers | Unchanged narrow signed and unsigned words plus full-width hash output |
| datetime | clock | Monotonic time, sleep, UTC and local formatting, parse rollback and relative dates |
| filesystem | files | Lexical aliases, file mutations, sorted scans, byte reads, snapshots and reservations |
| io | stream, csv | Forwarded file stream results, aliases, binary writes, position, reads and EOF |
| json | json | Exact scalar encoding and the combined boxed decode, mutation and encode |
| regex | regex, rows, overloads, cells, keyed, outputs, nested, named, flagged, callback_order | Original scalar regex and grapheme probe, plus the combined callback case |
| process | process, callbacks, channel, fragments | Actual child execution, stdin, captured stdout and stderr, exit 127, channel lifecycle, RSS and shell |
| curl | curl, headers | Real file transfers, binary and empty bodies, options, response metadata and closed-handle failure |
| mysqli | batch, statement, sentinels | Disposable MariaDB socket, prepared and direct execution, retained slots, typed cursors, transactions and failure paths |
| fcgi | fcgi | Private listener with cgi-fcgi exchanges, 413, binary 201 reply, repeated headers, abandon and double reply |
| ui | headless failure | Real GTK app, windows, ready and close event routing through a virtual X display |
| webview | inert handle | WebKit readiness, JavaScript messages, success and error replies, evaluation, app assets and loopback navigation |

The seven nonservice probes use the exact source and output from
[independent_modules.py](../../../../compiler/tests/compiler_capabilities/standard_collections/independent_modules.py).
The hosted clients use [service_clients.py](../../../../compiler/tests/compiler_capabilities/standard_collections/service_clients.py)
and its original [execution oracles](../../../../compiler/tests/module_services.py).
The desktop checks use [WebView](../../../../runtime_2/qualification/webview/check.py)
and the [combined selection](../../../../runtime_2/qualification/wide_selection/check.py).
The focused route does not execute every independent probe in the middle
column, the full P01 native differential capture or the release matrix.

## Execution

The [workflow](../../../../.github/workflows/mp-linux-parity.yml) produces
and relocates an ordinary Linux Wide archive. Run the following from the
checkout after provisioning the same local tools and service dependencies.
The work directory must be new.

```sh
TZ=UTC LC_ALL=C.UTF-8 xvfb-run -a dbus-run-session -- \
    python3 -Bu runtime_2/qualification/platform/linux/parity.py "$sdk" "$work"
```

The direct application builds use the packaged launcher with an empty
PATH. The test driver invokes external service clients and test utilities.
MariaDB uses a temporary data directory with TCP disabled. FastCGI uses
a private Unix socket, curl reads local files, and WebKit visits a
loopback HTTP server. The runners have producer and test dependencies
installed. Clean consumer packaging is qualified separately.

## Results at `8baed78`

The joined source was `c619b7e1`. The two added files were the isolated
[Linux replay](../../../../runtime_2/qualification/platform/linux/parity.py)
and its workflow. No compiler, provider or original fixture changed.
[Compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52775315425)
also passed.

| Native Ubuntu 24.04 host and target | Debug and Release application builds | ELF and link checks | Execution |
| --- | --- | --- | --- |
| [x86-64](https://github.com/alexstanciu-1/simplecpp/actions/runs/52775315650/job/163350245288) | Passed | x86-64, all three service libraries | Seven module probes, three hosted clients, desktop and combined checks passed |
| [ARM64](https://github.com/alexstanciu-1/simplecpp/actions/runs/52775315650/job/163350245699) | Passed | AArch64, all three service libraries | Seven module probes, three hosted clients, desktop and combined checks passed |

Both hosts used PHP 8.5.13, Clang and LLD 18.1.3, Ninja 1.11.1, curl 8.5.0,
MariaDB 10.11.14 and WebKitGTK 2.52.6. The direct service clients linked
`libcurl.so.4`, `libmariadb.so.3` or `libfcgi.so.0` respectively, together
with libc. The ten direct applications had no C++ shared-library dependency.
The original WebView oracle passed both standalone and combined UI
selection, including early window release, message replies, application
folder loading and navigation. The original and boxed twelve-module
applications both produced their expected output. No artifacts were
uploaded by this workflow.
