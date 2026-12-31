# Private macOS package qualification

Use a native Apple Silicon macOS 15 producer with Xcode 16.4 selected,
Python 3.12 and Homebrew PHP 8.5, llvm@18, ninja, coreutils, pcre2,
fcgi and mariadb-connector-c. The hosted check uses the PHP setup action
and records the installed package and interpreter version. A separate
checkout can provide the exact joined revision being tested.

```sh
bash runtime_2/platform/apple/tools/qualify.sh "$checkout" "$fresh_directory"
```

The script uses the ordinary boxed Wide installer with cooperative async
and threaded workers. To add the tool payload to a different fresh
disposable native Core or Wide stage, run the following command once.

```sh
python3 -B runtime_2/platform/apple/tools/bundle.py "$sdk"
(cd "$sdk" && /usr/bin/shasum -a 256 -c SHA256SUMS)
env -i PATH= HOME="$HOME" "$sdk/scpp" doctor
```

The producer preserves the original compiler and SDK generation. It
installs shell entry points for `scpp` and `scpp-selector` and puts PHP,
Clang, llvm-ar, Ninja, compiler-rt and their private library closure under
`host-tools`. PHP starts with `-n`. The launcher selects its private tool
directory for the compiler. Xcode's developer SDK and linker, Apple
frameworks and system utilities remain external.

Wide adds a separate `host-tools/runtime` directory. Its manifest records
each native service's direct dylib followed by its transitive dependencies.
A deployed Wide executable can carry that directory as `lib` beside the
actual executable. Copy the executable bytes, resolving the development
build symlink. The host SDK need not accompany the deployed app.

The producer rewrites private load paths and applies ad-hoc signatures.
Tool and runtime manifests identify package versions, hashes, system
dependencies and notices. Keep the archive and all generated binaries
local during qualification. Checksums cover accidental changes within a
trusted transfer. Signatures here confer no distribution identity.
Redistribution review, source obligations, Developer ID signing,
notarization and independent clean-host testing remain open.

The [SQLite dedication](https://sqlite.org/copyright.html) is recorded
from the installed public header when the keg lacks a separate notice.
For Tidy 5.8.0 the producer can set `SCPP_TIDY_NOTICE` to a local copy of
[the matching upstream text](https://github.com/htacg/tidy-html5/blob/5.8.0/README/LICENSE.md).
The hosted producer supplies this file and the bundler verifies its pinned
SHA-256 before copying. The consumer never needs to retrieve notices.
Review `review.missing_notices` in the host manifest before using any new
input versions.

## Offline Mac consumer

Use a separate Apple Silicon macOS 15 machine with a graphical session,
Xcode 16.4 selected and first-launch setup complete. Keep the package on
trusted private storage. Transfer only the following inputs locally after
the required approvals. The consumer requires no source checkout.

- The producer's `sdk.tar.gz` and its SHA-256 from a trusted record
- `consume.sh` from this directory
- `main.phs` and `module.json` from
  `runtime_2/qualification/wide_selection` together under `fixture/`

Place these files outside `/opt/homebrew` and `/usr/local`. In a terminal
set `expected` to the independently verified digest and run

```sh
bash consume.sh sdk.tar.gz "$expected" "$HOME/Apple SDK replay" fixture
```

Choose a fresh workspace for every run. The script checks the archive
digest before extraction, verifies the file hashes and makes the SDK
read-only. It runs the packaged launcher and its children with an empty
PATH and a fresh home. The macOS 15 sandbox profile denies reads from
both Homebrew prefixes and outgoing IP connections. It requires the
system sandbox-exec utility. The script checks target discovery, doctor,
project creation, checking and Debug and Release runs for the starter,
a datetime client and a twelve-module Wide project. It copies both Wide
executables and their adjacent runtime libraries, records each dependency
listing, moves the SDK, Wide project and build home under `retired/`,
then runs each standalone executable with a fresh home. Preserve
`dependencies-debug.txt`, `dependencies-release.txt` and the command
output, OS and Xcode versions, digest and independent machine identity
in the qualification record.

In CI this replay uses another workspace on the producer. No SDK or app
binaries are uploaded. An independent machine still needs a separate run.

## Hosted qualification

Push an integrated revision to `codex/v02-mp-apple-package-check` to test
that exact checkout with `mp-apple-tools.yml`. This route needs no manual
dispatch registration on the default branch. The workflow also declares
manual dispatch for repositories where it is registered. Both modes use
one checkout at the event SHA. Only development pushes on
`codex/v02-platform-apple` with a `[macOS tools]` subject prefix use a
separate harness and pinned joined source. Inspect `package/revision.txt`
inside the receipts to identify the installed source.

## Optional Android smoke packages

Use the shared producer at the same source revision as the private Mac
SDK. Set `ANDROID_NDK_HOME` to an external Android NDK 27.2.12479018 for
Darwin. From the source root, choose a fresh absolute package directory.

```sh
python3 -B runtime_2/platform/tools/android_package.py "$ANDROID_NDK_HOME" "$sdk" "$packages"
```

The two outputs under `$packages` contain the same private embedded
fixture used by the other desktop hosts. Transfer trusted packages
locally, keeping the NDK external. Installing and listing require only
the packaged Mac tools. Make `$sdk/targets` writable for maintenance.
The manager and readers lock the packaged manifest. Keep that file
unchanged. Set `ANDROID_NDK_HOME` on the consumer before running doctor.

```sh
manager="$sdk/host-tools/manage-target"
"$manager" android add "$packages/baseline"
"$sdk/scpp" targets
"$sdk/scpp" doctor --target=android-arm64-api33
"$manager" android add "$packages/expanded"
"$sdk/scpp" doctor --target=android-x86_64-api35
"$manager" android export android-x86_64-api35 "$HOME/new-android-fixture"
"$manager" android rollback
"$manager" android remove
```

Baseline has ARM64 and x86-64 API 33. Expanded adds x86-64 API 35.
An export contains the archive, header, Runtime 2 manifest and JNI
adapter. The private check links each export using the NDK and inspects
the resulting ELF library. Application lifecycle, packaging, signing and
emulation stay outside the Mac package. The iPhone smoke payloads use
their own [restore procedure](../../../qualification/mobile/iphone/PACKAGE.md).

## Individual Wide clients

The [independent client runner](parity.py) reuses the compiler's
[installed module cases](../../../../compiler/tests/compiler_capabilities/standard_collections/independent_modules.py)
and [service checks](../../../../compiler/tests/module_services.py).
Run on an Apple Silicon Mac with a graphical session, the restored Wide
package and the matching source checkout. The test driver needs Python
with assertions, OpenSSL, the FastCGI client and a private MariaDB
installation. The hosted job uses the keg-only
[MariaDB 11.4 formula](https://formulae.brew.sh/formula/mariadb@11.4)
without starting a Homebrew service. The test creates a disposable
database under a temporary directory, with a private socket, a temporary
certificate and TCP disabled. Database logs, keys and data stay there.

```sh
export PATH="$(brew --prefix mariadb@11.4)/bin:$(brew --prefix fcgi)/bin:$PATH"
python3 -B runtime_2/platform/apple/tools/parity.py "$checkout" "$sdk"
```

Append case names to restrict the replay, for example `io.csv curl.headers`
or `fcgi.live mysqli.live`. The app and its compiler get a fresh home,
a system-only PATH and a sandbox blocking reads from Homebrew prefixes
and outgoing IP traffic. The independent database and FastCGI drivers
remain outside that sandbox. The script inspects actual Mach-O imports
and exercises one selected module per project in Debug and Release.
The Apple development push prefix `[macOS tools] [parity]` runs package
preparation and these checks without repeating mobile and selector tests.

The default set follows every label in `independent_modules.cases()`.
The following adaptations keep the named checks meaningful on macOS.

- The UI case runs the AppKit event and window ownership fixture. A
  missing GTK display has no equivalent on this host. The extra WebView
  case releases the initial view reference and checks event retention.
- File URLs, socket names and the process working directory use the
  actual scratch path. Darwin provides `true` at `/usr/bin/true`.
  Fragment parsing uses PHP and the worker from the restored package.
- The CSV case compares the shared exact byte string. The cURL service
  uses the shared success and closed-handle oracle. The header test uses
  its binary file fixture and exact success output.
- Live FastCGI and MySQLi supplement the inert and failure checks. The
  test peer resolves `cgi-fcgi` before clearing its PATH. Only this
  separate peer and the database driver need the Homebrew executables.
  The clients use their SDK's service libraries.

## Evidence required from a second Mac

A sandboxed replay on the producer shares the machine's filesystem and
installed software. Empty PATH and HOME overrides do not remove other
developer installations, framework search locations, build caches,
system services, user keychain state or the GUI session. The sandbox
rules block specific prefixes and outgoing IP traffic. The OS can still
resolve absolute paths elsewhere, including the producer checkout and
runner tool directories. The local deployment checks likewise establish
only that the original SDK path can be retired on that machine.

For a separate-host result after transfer approval, retain all of the
following evidence in a text receipt.

1. Record different producer and consumer machine identifiers, the tested
   source revision, macOS build, CPU architecture, selected Xcode version
   and SDK version. Use non-sensitive test labels for the machines.
2. On the consumer, use a fresh local account, a graphical session and
   the declared Xcode tools. Confirm that the checkout, producer workspace,
   package manager installations and pre-populated compiler caches are
   absent. Keep the network disconnected throughout the check.
3. Match the archive SHA-256 to an independently trusted producer record,
   run the offline procedure in a fresh directory and retain its output
   and file-verification summary. Rebuilding the SDK changes the specimen.
4. Save both application profiles' dependency listings. Repeat the detached
   executable check with its adjacent runtime libraries after retiring the
   SDK. Record any extra framework, runtime tool, permission prompt or
   application launch exception required on that machine.
5. Keep SDKs, applications, libraries, keys and database contents off the
   public artifact service. Preserve only non-sensitive text results.
