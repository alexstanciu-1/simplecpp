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
python.exe -B runtime_2/qualification/platform/windows/guest.py 'C:\private Core' $vc "$kit\ucrt\x64" "$kit\um\x64" $trial --frozen --replay
```

Repeat with the private Wide pack and a new trial directory.
The `--frozen` switch checks the copied files against
[the library pins](../../qualification/platform/windows/guest-pins.json).
Use the same reviewed inputs for both profiles. Other local toolset
experiments can omit the switch and record their own trial hashes. Omit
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

## Validate a prepared offline guest

For a prepared Windows 11 x64 desktop guest, use a standard user,
Windows PowerShell x64, writable temporary storage and an interactive
desktop. The target CPU must support x86-64-v2. Present one prepared
`inputs` directory read-only at `C:\Trial`. No Python, PHP, compiler,
Visual Studio, Kit installation, network access or repository checkout
is needed in the guest. The SDK and explicit libraries are inside the
trial. Use an existing offline guest with no active network adapters.
Guest preflight checks the desktop OS, architecture, ambient tools,
developer environment and adapter status. It records whether a system
VC runtime is present. For independent evidence of app-local VC startup,
retain a run where the reported system runtime is absent.

On a prepared guest run the following in x64 Windows PowerShell.
The generated Sandbox configuration runs the same command automatically.

```powershell
Set-Location C:\Trial
$check = [scriptblock]::Create((Get-Content -Raw -LiteralPath '.\clean_consumer.ps1'))
& $check -Kit $pwd -RequireCleanGuest
```

With a Wide trial in a guest that lacks WebView2, append
`-WithoutBrowser` to the last command, or prepare the trial with
`guest.py --without-browser` for Sandbox. A separate Wide run with an
existing WebView2 engine exercises real attachment and cache retirement.
Record the guest OS, PowerShell version, reported VC runtime state,
library hashes, test results and which browser condition was observed.
Keep the guest inputs private and local. The script does not change
machine policy, install prerequisites or configure networking.

The reference builder used Windows 11 Pro 10.0.26300, Windows PowerShell
5.1.26100.10248, native Python 3.14.3, the MSVC and Kit versions shown
above and WebView2 159.0.4402.78 for the observed browser load. The
private package includes PHP 8.5.4 ZTS, LLVM 22.1.3, Ninja 1.13.2 and
VC143 x64 runtime 14.44.35112.1. These are observed versions for replay.
The OS and browser versions are not proposed minimums. The builder had
a system VC runtime and developer tools, so an independent offline guest
run remains outstanding.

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

## Rehearse application-only deployment

Use the [producer](../../qualification/platform/windows/standalone.py)
on the builder with a private pack. This creates a fresh local trial
with the Debug and Release application files, their SHA-256 receipts
and a [Windows PowerShell observer](../../qualification/platform/windows/standalone.ps1).
It removes the temporary project and build tree before returning.
Keep the trial local. Use a disposable builder copy if retiring the
entire SDK after producing the applications.

```powershell
python.exe -B runtime_2/qualification/platform/windows/standalone.py 'C:\private Wide' 'C:\scratch\Wide trial'
```

Repeat with the Core pack and a separate destination. In a fresh x64
Windows PowerShell session, enter a trial directory. The observer uses
only Windows and the trial files. The Wide fixture needs the installed
Evergreen WebView2 runtime.

```powershell
Set-Location 'C:\scratch\Wide trial'
& ([scriptblock]::Create([IO.File]::ReadAllText((Join-Path $pwd 'standalone.ps1')))) -TrialRoot $pwd
```

For each mode the observer creates a blank application directory and
copies only the checked EXE and, for Wide, the checked Connector/C DLL.
It starts the EXE directly with a new environment containing SystemRoot,
windir, System32-only PATH, private TEMP and TMP, and WebView2 flags to
disable background networking and first-run prompts. No SDK, development
library, compiler or source paths are supplied. The application performs
JSON, query encoding and a binary file round trip with an embedded NUL.
Wide additionally selects the twelve modules, calls Connector/C against
a unique absent local named pipe, checks regex callbacks and receives
a real WebView2 ready event. The observer inspects loaded modules at a
bounded handshake, resumes the program and checks exact output, empty
stderr, zero status and file cleanup. An unexpected image outside Windows,
the deployed files or the versioned WebView2 engine path fails the trial.

On Windows 11 build 26300 both modes ran after removing the temporary
producer SDKs and project trees. A changed application-local DLL was
rejected before launch. Both profiles passed again after restoration.
Core loaded its EXE and three Windows
images. Wide loaded its EXE, the deployed libmariadb.dll, 51 Windows
images and EmbeddedBrowserWebView.dll from the installed engine. These
counts describe the observed machine. A snapshot can miss transient
loads and excludes browser subprocesses.

The local inventory found no usable Sandbox or Windows container tooling.
The only reachable registered VirtualBox guest ran Windows XP. Four
other registered guest configurations were unavailable. Ordinary
privileges did not expose Hyper-V guest inventory. The existing hosted
workflow uses Windows Server developer images. No guest was started
and no package was uploaded. The installed OS, registry, developer
tools, browser and networking remained on the machine. Application
isolation cannot establish clean Windows 11 installation or offline
behavior. That claim requires a separate run of the prepared guest
trial above on an eligible host. Windows 10 22H2 remains experimental.

## Observe the host loader and actual application link

After preparing a fresh local trial with `guest.py`, use the independent
[link input check](../../qualification/platform/windows/link_inputs.py)
on the Windows builder. Pass the trial directory containing `inputs`.
Use the reviewed Wide receipts and a freshly built host pack that pins
the application's UTF-8 manifest. No SDK or compiler path is needed in
the caller's environment beyond the trial itself.

```powershell
python.exe -B runtime_2/qualification/platform/windows/link_inputs.py $trial
```

The check validates the package and trial receipts before starting PHP.
The observed processes receive the Windows system root, command processor,
executable extensions, System32-only PATH, private temporary directory and
the explicit trial LIB directory. The [PHP observer](../../qualification/platform/windows/host_loader.ps1)
starts the private PHP with `-n` in a blank working directory and checks
loaded module paths at a handshake. The application build adds
`LLD_REPRODUCE` for one temporary archive of the final Release link. The
check reads archive members directly, verifies exact paths and SHA-256
digests against the external library and SDK records, and permits generated
project objects, manifest resource and linker response text. The archive
contains private libraries and stays inside the temporary directory.
A normal exit or exception removes it.

Windows 11 build 26300 produced the following observations. Core compiled a
minimal application. Wide compiled the original twelve-module selection
fixture. The link check does not execute these applications.

| Release link | External libraries | Packaged inputs | Generated application objects |
| --- | ---: | ---: | ---: |
| Core | 6 | 16 | 3 |
| Wide | 20 | 36 | 39 |

Every observed external library came from the explicit trial directory.
The PHP process loaded the packaged php8ts.dll and vcruntime140.dll
alongside 27 Windows images. Changing the VC runtime or kernel32.lib
failed preflight. Changing `runtime_2/platform/windows/utf8.manifest`
failed package publication and launcher validation. Restoring it allowed
target listing again.

This checks the inputs actually consumed by the linker and the PHP
images loaded at the handshake. It does not record every registry lookup,
transient load or tool subprocess. The startup and import libraries remain
external prerequisites. Visual Studio and Windows Kit discovery is
unnecessary with a complete explicit LIB. A Windows installation without
developer tools, without a preinstalled VC runtime and with networking
disabled still needs the independent guest replay.
