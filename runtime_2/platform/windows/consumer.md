# Private Windows x64 consumer replay

The Core and Wide packs contain PHP, php8ts, vcruntime140, Clang,
LLD, llvm-ar, Ninja, notices, the compiler and published Runtime 2
modules. A Windows consumer still needs the following inputs.

| Operation | External inputs |
| --- | --- |
| Launch, list targets and create a project | Windows x64 and its standard command processor |
| Compile and link a desktop project | Three MSVC x64 startup libraries and three Windows Kit libraries |
| Link every Wide provider | Fourteen further Windows Kit import libraries |
| Attach a browser | Installed WebView2 runtime |
| Check an embedded Android target or link JNI | [External Android NDK](android.md) |

The desktop startup set is `libcmt.lib`, `oldnames.lib`,
`libvcruntime.lib`, `libucrt.lib`, `kernel32.lib` and `uuid.lib`.
The SDK's `host-tools/manifest.json` lists provider libraries by service
under `external.provider_imports`. For ordinary consumer use, set LIB to
the x64 library directories in the current shell or use a configured
developer prompt. Consumer builds use the bundled compiler tools.
Producer-side C compilation also needs the headers and developer tools.

See the [producer inventory](inventory.md) for tool pins, notice inputs and
offline archive verification.

## Prepare a private local trial

Use an existing, trusted pack with no extra targets installed. This
procedure copies licensed inputs for local testing only. Keep the
temporary trial on the same machine and discard it after testing.
Do not distribute the trial or use it as a product archive.

From the checkout on the Windows builder, adapt these paths to the
installed x64 toolset and use a new destination. The producer uses
native Python 3.11 or later. The consumer uses Windows PowerShell.

```powershell
$vc = 'C:\Program Files\Microsoft Visual Studio\2022\Community\VC\Tools\MSVC\14.44.35207\lib\x64'
$kit = 'C:\Program Files (x86)\Windows Kits\10\Lib\10.0.26100.0'
$trial = 'C:\scratch\Core trial'
python.exe -B runtime_2/qualification/platform/windows/guest.py 'C:\private Core' $vc "$kit\ucrt\x64" "$kit\um\x64" $trial --replay
```

Repeat with the private Wide pack and a new trial directory. Omit
`--replay` to prepare a guest-only trial. Use `--without-browser` for
a Wide trial where the consumer has no WebView2 runtime. By default
the Wide replay expects normal attachment after testing a deliberately
empty fixed-runtime directory.

The [producer](../../qualification/platform/windows/guest.py) stages
a pack copy, only the selected libraries, a SHA-256 receipt and the
[PowerShell replay](../../qualification/platform/windows/clean_consumer.ps1).
The optional local replay starts a fresh process with a short allowlist
of Windows environment variables, System32 alone on PATH and a read-only
target lock. It retains access to the machine's installed files and
network. It cannot certify a clean or offline OS.

## Run on a prepared Windows Sandbox host

On a Windows 11 machine that already has [Windows Sandbox](https://learn.microsoft.com/en-us/windows/security/application-security/application-isolation/windows-sandbox/windows-sandbox-configure-using-wsb-file),
open the generated `trial.wsb` without moving the trial. Its configuration
maps only the inputs directory, read-only at `C:\Trial`, and disables
networking, clipboard sharing, audio input, video input and printer
redirection. The guest checks for active network adapters, ambient build
tools, Visual Studio discovery, the Windows Kit library directory and
developer environment settings before running the same replay. The guest
console stays open for inspection. No writable return directory is mapped.

The replay checks the host manifest and library pins, places copies of
the libraries in an isolated LIB directory, masks Visual Studio discovery
and tests missing library failures. It exercises target listing, doctor,
project creation, Debug and Release application output and tests. The
Wide case selects all twelve modules, checks Connector/C deployment
and verifies browser capability changes and profile ownership.

## Evidence

On Windows 11 build 26300 both private profiles passed the local replay
with six and twenty distinct libraries respectively, using MSVC
14.44.35207 and Kit 10.0.26100.0. A read-only lock originally caused
target listing to fail. The shared reader now opens it read-only and
the exclusive installer still needs write access. Withholding each
of libcmt, libucrt and kernel32 caused a precise failure. Restoring the
inputs allowed both profiles to build. Wide additionally rejected a
missing normaliz library. An altered library pin failed before compiling.
Guest preflight rejected the developer machine as intended.

Windows Sandbox was unavailable on the test PC. The generated guest
configuration has not run in a clean VM. Neither the local environment
check nor the missing fixed-runtime probe establishes the behavior of a
machine without an installed WebView2 engine.
