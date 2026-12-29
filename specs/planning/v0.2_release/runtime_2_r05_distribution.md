# Runtime 2 R05 archive relocation

Doc Status: planning

The Wide SDK staged from `1e6095413` relocates as a local tar.gz. The
first extracted SDK failed the unchanged R05 workflow at the generic
`export data struct Values<T>` in the ordinary library fixture. The same
file failed at the same line in a private copy of the complete stage
before packaging. The parser gate introduced for nominal readonly
projections required the nominal `is_data` flag on the generic
declaration. The generic family had previously been admitted through
its distinct prepared declaration kind. Restoring that parser arm
preserves the generic library and the existing nominal projection
validation. A mutable checked projection and an exported data class
still fail.

## Payload and replay

The repository's release workflow produces an active source ZIP. The
Runtime 2 staging script produces an installed directory. This replay
packages the runtime payload of that directory with a local tar.gz
recipe. Its top-level files are `scpp`, `scpp-selector`, `compiler/`,
`runtime_2/`, and `tools/`. This keeps the installed type registry,
target and service receipts, canonical text and cooperative selections,
runtime catalog and its pinned archives, selector helper, API generator
files and the verified sparse authored source. Publisher sources,
publisher working directories and test scripts from the staging root
were excluded. Store the launcher executable bits and the SDK-relative
layout when transferring this payload.

```bash
mkdir -p "$PAYLOAD/simplecpp" "$EXTRACTED"
cp -a "$PRIVATE_SDK"/{scpp,scpp-selector,compiler,runtime_2,tools} "$PAYLOAD/simplecpp/"
tar --sort=name --format=gnu --mtime=@0 --owner=0 --group=0 --numeric-owner \
  -C "$PAYLOAD" -cf - simplecpp | gzip -n > "$ARCHIVE"
tar -xzf "$ARCHIVE" -C "$EXTRACTED"
PHP=php8.5 XDEBUG_MODE=off python3 -B compiler/tests/compiler_capabilities/release/workflow.py \
  "$NEW_WORK" --runtime2-stage "$EXTRACTED/simplecpp"
```

The two fixed tar.gz runs from the same private input produced identical
2,828,082-byte archives with SHA-256
`38a3db48661ce54348b153a8cca2f733f73ae1eb8ffd2bcf13b2272856ee4dd4`.
This establishes repeatable packaging of one staged directory. The fixed
parser matches `4e160653a`. The catalog digest is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
All twenty selected ordinary package interfaces and their archive members
passed a digest readback. The sparse authored source matched its receipt
and the numeric alias points at its staged descriptor.

The extracted launcher returned `Simple C++ 0.2.0-dev`, target
`x86_64-linux`, backend `LLVM 2`. The unchanged R05 driver passed all 43
calls against a relocated copy of the extracted tree. It covered
`check`, `build`, `run` and `test`, source and archive dependency
selection, missing host tools, receipt and registry restoration, and the
Wide filesystem queue example. The installed selector qualifier passed
both build modes on the extracted SDK using ordinary `scpp.selector`
and reproduced the prior selector archive pin.

A second driver ran the unchanged R05 library and client directly from
the extracted installation with a fresh project outside the checkout
and `PATH=/usr/bin:/bin`. Public `check` published the source dependency
while leaving the application unbuilt. After ordinary library
publication and source removal the application used detached
`234d1ee749a12181cad22428933f1d9d40d18afd34c9c2296cd7cdf24f2c8220`.
Five cases rejected public `check`, `build`, and `run` in Debug and
Release: missing library manifest, missing or corrupt ordinary archive,
and missing or corrupt selected SDK fields archive. Restoring the exact
bytes recovered the previous application output. Both executable and
LLVM manifest digests and mtimes remained unchanged for every failure
and recovery. Both clients linked the verified archive inputs through
LLVM without application C++ or fallback.

```bash
python3 -B "$RECOVERY_DRIVER" "$PRIVATE_EXTRACTED_SDK" \
  "$PWD/compiler/tests/compiler_capabilities/standard_collections" "$NEW_RECOVERY_WORK"
```

The recovery driver temporarily removes and corrupts a selected SDK archive,
then restores it. Use a disposable extraction.

[Workflow log](/tmp/scpp-r2-r05-package.lRVZRhSP/workflow-fixed.log) ·
[Selector log](/tmp/scpp-r2-r05-package.lRVZRhSP/selector-fixed.log) ·
[Recovery log](/tmp/scpp-r2-r05-package.lRVZRhSP/direct-recovery.log) ·
[Recovery driver](/tmp/scpp-r2-r05-package.lRVZRhSP/relocated-recovery.py) ·
[Catalog inventory](/tmp/scpp-r2-r05-package.lRVZRhSP/catalog-inventory.tsv)

## Distribution boundaries

The replay used the existing Ubuntu 24.04 WSL x86-64 host with PHP CLI
8.5.7, Clang 18.1.3, GNU binutils 2.42 and glibc 2.39. The local archive
contains the SDK, while host executable resolution, linking, libc, and
any additional shared libraries still come from the destination system.
The fresh hosted Wide test remains governed by the separate dependency
and display setup in the
[joined review](runtime_2_alpha_joined_review.md#wide-host-dependency-preflight).
This replay ran the filesystem example and detached library and selector
clients. The hosted Wide module cases and cold deployment to a clean host
remain separate qualification.

The remaining distribution tooling work is to freeze the installed SDK
payload and identity, host prerequisites, and transfer through the
reviewed release workflow. The existing active-source release attachment
does not publish an installed Runtime 2 SDK. The tar.gz and checksum are
local evidence for this layout and host. No dev002 run was used.

## Repeatable installed archive qualification

The repository's [distribution qualifier](../../../runtime_2/qualification/distribution.py)
accepts a staged Core or Wide SDK and an independent compiler revision,
catalog pin, and generated fundamentals pin. It checks the staged compiler
and package inputs, packages the runtime payload twice with normalized
ownership and timestamps, compares the archives, and rechecks the extracted
files and package IDs. The unchanged R05 public workflow consumes a private
relocated copy through PHP 8.5 and Clang. A successful run writes the archive
SHA-256, source and extracted identities, and launcher call count to
`distribution.json`. The supplied SDK remains untouched.

```bash
XDEBUG_MODE=off python3 -B runtime_2/qualification/distribution.py \
  "$SDK" "$NEW_WORK" --revision "$REVISION" --profile "$PROFILE" \
  --catalog "$CATALOG_SHA256" --fundamentals "$FUNDAMENTALS_SHA256"
```

This command qualifies a local archive with the destination host's existing
tools. Publication through release tooling and clean-host hosted module
qualification remain open.

At `75fdd6ab6`, Core and Wide each passed all 43 public workflow calls from
their extracted payload. Both installations verified the 340 staged input
files. Separate runs rejected a wrong catalog pin and a work directory inside
the supplied SDK before creating output.

| Profile | Archive bytes | SHA-256 |
| --- | ---: | --- |
| Core | 1,614,689 | `4094fba871146d6e0a480da7b6e034f52660c04359c0d98837f3a1291a2bd44c` |
| Wide | 2,805,366 | `8d35f30aeafed41b1ce71b4614ea896b6fb9eaa08af7445fa09251d8f21fb9a8` |

[Core receipt](/tmp/scpp-r2-r05-75fdd-core.2iexlnwp/package/distribution.json) ·
[Wide receipt](/tmp/scpp-r2-r05-75fdd-wide.lccjso25/package/distribution.json)

After the compiler cleanup commits were joined, both profiles repeated the
same 43-call workflow at `765116f2a`. The archive hashes are recorded in the
new receipts alongside the exact compiler and package identities.
[Joined Core receipt](/tmp/scpp-r2-alpha-765.2j9qh5k8/package-core/distribution.json) ·
[Joined Wide receipt](/tmp/scpp-r2-alpha-765.2j9qh5k8/package-wide/distribution.json)

## Extracted Wide SDK on a runtime dependency view

At `64ac58ede78ee05b35d97f494425ff3a43b3315d`, the installed Wide SDK
verified 342 compiler inputs at digest
`6070f874424c9090e12204f8cb46fb16e2060bedbaed04c24b9a1119c09b69d9`.
The 2,828,478-byte archive had SHA-256
`731a1af8c869fd44302076181aa21899b4009d2bef7123191a2bc635c5d6d6b8`.
The extracted SDK passed all 43 ordinary R05 workflow calls. The same
extraction on plain WSL reached the hosted smoke's first link and reported
`Missing qualified Runtime 2 Webview webkit library`.

The isolated Ubuntu 24.04 WSL deployment view used 95 previously cached
runtime and support packages. The 81 development packages were omitted
from the isolated payload. The base WSL system supplied PHP 8.5.7,
Clang 18.1.3, the linker and some existing runtime libraries. The qualified
driver resolved the versioned GTK, WebKitGTK, JavaScriptCoreGTK, JSON-GLib,
and FastCGI libraries through the normal system search path. The probe
confirmed that GTK, WebKitGTK, JavaScriptCoreGTK, JSON-GLib and GIO Unix
`pkg-config` metadata and `fcgiapp.h` were absent. This separates the tested
SDK consumer prerequisites from the development dependencies of Wide
publication. The consumer uses the installed archives and host runtime
libraries. The Ubuntu WebKitGTK runtime in this replay used
`libwebkit2gtk-4.1-0`, `libjavascriptcoregtk-4.1-0` and
`libjson-glib-1.0-0` with their dependencies.

Run the Wide smoke against the extraction after the distribution qualifier
finishes. On an X11 test host, use an authenticated display or supply a
working local Xvfb with `xauth`. From the checkout containing the qualifier,
use a new fixture work directory.

```bash
install -d -m 700 "$DISPLAY_WORK"
xvfb-run -a -e "$DISPLAY_WORK/xserver.log" \
  env XDG_RUNTIME_DIR="$DISPLAY_WORK" \
  python3 -B runtime_2/qualification/wide_selection/check.py \
    "$PACKAGE_WORK/extracted/simplecpp" "$NEW_SMOKE_WORK"
```

A display preflight can distinguish desktop startup errors from link
failures. The first sandboxed Xvfb attempt failed to bind its Unix socket.
`XOpenDisplay` and `gtk_init_check` both failed, and the launcher reported
`carrier_no_value` at desktop initialization. A run with permission to
create the disposable socket in the private namespace confirmed both
native display calls and passed the original and boxed hosted programs in
Debug and Release. All four emitted LLVM application inputs and linked the
expected native provider archives. The extracted payload kept the same
content and permissions throughout.

This establishes deployment on the isolated WSL dependency view. A fresh
destination OS and the actual GitHub release attachment remain separate
qualification. The existing active-source archive workflow still supplies
the source ZIP. The hosted smoke covers desktop initialization and local
application behavior. Curl, MySQLi and FastCGI service execution have their
own witnesses.

[Archive receipt](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/package/distribution.json) ·
[Plain WSL failure](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/plain-smoke.log) ·
[Hosted replay](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/runtime-smoke-confirmed.log) ·
[ELF and manifest evidence](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/hosted-artifacts.json) ·
[Runtime package list](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/runtime-packages.tsv) ·
[Excluded development packages](/tmp/scpp-r2-wide-deploy-runtime-only.Z3KJMbwV/excluded-devel.tsv)

## Local Core and Wide artifact handoff

The dry run used published compiler
`271b3ab02bfa4194100d3f37ea23b67a909448fe`. Fresh Core and Wide
publications used `--boxed-sdk --cooperative-async` and
`--boxed-sdk --wide --cooperative-async` respectively. The Wide producer
used the existing isolated WSL development dependency view. Both
installations attested 342 staged compiler inputs at digest
`cbfd155a733c48e11ae9d82f0a2e0a6034f2a3c72160a05d6e7e9c16bf509e58`.
The independently recorded Core and Wide catalog and fundamentals pins
matched. The existing distribution qualifier reproduced each archive from
its staged payload and passed all 43 extracted R05 calls in each profile.

| Local asset | Bytes | SHA-256 |
| --- | ---: | --- |
| `simplecpp-runtime2-sdk-core-linux-x86_64-271b3ab02.tar.gz` | 1,639,181 | `07bdfa5dc8020b8c6898e07686b60adc58f79b3428021beb99f82f6006bec025` |
| `simplecpp-runtime2-sdk-wide-linux-x86_64-271b3ab02.tar.gz` | 2,830,689 | `178a592d2a16e9cc38b5279e2e2373c52374400cabe5d2afc24bbe672d0967f7` |
| `simplecpp-runtime2-sdk-linux-x86_64-271b3ab02.SHA256SUMS` | 248 | `a9b042577bf1b701ab2efc3addde8a03a298298fa194a91a21c0794a7a1049b0` |

The handoff copies the qualified archives to their outward-facing names
after verifying each receipt's full commit, profile and archive digest.
It writes one standard SHA-256 line per SDK archive with its final
basename. The existing qualifier's `simplecpp.tar.gz` name stays confined
to the private per-profile directory. The receiver can verify the outward
names before unpacking.

```bash
cd "$HANDOFF_DIRECTORY"
sha256sum --strict --check simplecpp-runtime2-sdk-linux-x86_64-271b3ab02.SHA256SUMS
```

Each archive has a `simplecpp/` root. Extract the profiles into separate
destination directories. Both named assets passed the checksum and gzip
checks, and their independently extracted launchers reported LLVM 2.
A private Wide archive copy with added bytes failed checksum verification.
The two local qualification receipts stay with the handoff so the reviewer
can match assets to their compiler revision, selected provider IDs and
verification results.

The active-source workflow uses a separate artifact name,
`simplecpp-active.zip`. Its local recipe at the same commit passed ZIP
validation, contained `CMakePresets.json`, and omitted `v0.1/`. The SDK
checksum manifest covers the two SDK archives. The source ZIP keeps its
existing workflow and attachment path. An approved release attachment can
transfer the already-qualified SDK archives and their manifest using these
names, with the content digests verified at handoff. This dry run created
only local files.

R08 also calls for clean installation, dependency manifests, documentation
and review of third-party notices. The Wide archive includes the timelib
and Unicode license notices associated with their installed providers.
The remaining release work includes a fresh destination OS replay of the
exact receiving archives, review of the dependency and notice inventories,
and verification of the SDK artifacts attached by the approved release
workflow.

[Local artifact handoff](/tmp/scpp-r2-sdk-handoff.d7cgo5KP/handoff) ·
[Core receipt](/tmp/scpp-r2-sdk-handoff.d7cgo5KP/core-qualified/distribution.json) ·
[Wide receipt](/tmp/scpp-r2-sdk-handoff.d7cgo5KP/wide-qualified/distribution.json) ·
[Local handoff driver](/tmp/scpp-r2-sdk-handoff.d7cgo5KP/handoff.py) ·
[Receiver verification](/tmp/scpp-r2-sdk-handoff.d7cgo5KP/verify-handoff.log)

### Date archive notice

The Date publisher now places the bundled timelib notice
`LICENSE.timelib.rst` beside its selected archive. On the private Wide
SDK at `51636bfdf`, a missing source notice rejected republishing before
the selected manifest, interface or archive changed. Restoring the
source notice reproduced all three artifacts byte for byte and supplied
the matching sidecar. The selected Date interface stayed
`e978e7bdc9ffd958df3f5cb92d76d5914621a33803590e38a1adf96ecbe67817`.
[Date notice replay](/tmp/scpp-r2-temporary-cursor-joined.K7McuPN9/date-notice)

## Payload audit and native notices

The checksum-verified local `271b3ab02` assets were extracted again for
inspection. The RT1 inventory accounted for all seven Core static archives
and all 22 Wide static archives through installed interfaces or the private
cooperative receipt. Neither archive contained a standalone ELF or DSO.
Within this static inventory, each strong undefined archive symbol mapped
to an installed archive definition, generated SDK text, libc or a declared
system companion. This inventory matches names across an installed profile.
Application link maps and transitive host dependencies have separate evidence.

The isolated host resolved Core's numeric math role and all twelve Wide
companion roles, with eleven distinct libraries. Plain WSL lacked
`libwebkit2gtk-4.1.so.0`, `libjavascriptcoregtk-4.1.so.0`, and
`libjson-glib-1.0.so.0`. The table records the Ubuntu package mapping for
the bytes used in the existing isolated dependency view.

| Consumer role | Ubuntu package supplying the library |
| --- | --- |
| libc startup and math | `libc6` |
| GTK | `libgtk-3-0t64` |
| GLib, GObject and GIO | `libglib2.0-0t64` |
| WebKitGTK, JavaScriptCoreGTK and JSON-GLib | `libwebkit2gtk-4.1-0`, `libjavascriptcoregtk-4.1-0`, `libjson-glib-1.0-0` |
| Curl, MariaDB and FastCGI | `libcurl4t64`, `libmariadb3`, `libfcgi0t64` |

These are destination OS libraries. The compiler host supplies PHP,
Clang, the system linker and their platform inputs. Wide publication
also uses the development headers and import libraries for the retained
native providers. The approved artifact workflow still needs a reviewed
dependency manifest for those distinct roles.

The inspected Wide tarball contained the repository's Unicode notice
under the Regex generation and the repository's timelib notice under
`datetime-strtotime`. The static PCRE2-8 archive matched
`libpcre2-dev:amd64 10.42-4ubuntu2.2` byte for byte, but the package's
local copyright file was absent from the tarball. The separately
selectable `datetime-date` generation also contains timelib calendar
objects and lacked a notice in its own directory. The Strtotime notice
was available elsewhere in the Wide payload. These are file and source
provenance observations for R08 review.

Date now copies the verified repository notice beside its archive, as
Strtotime already does. Wide staging can take an explicit pinned PCRE2
archive and notice pair. Place both files under the directory containing
the input receipt and provide the full SHA-256 values.

```json
{
  "origin": "libpcre2-dev:amd64 10.42-4ubuntu2.2",
  "archive": {
    "path": "libpcre2-8.a",
    "sha256": "5ed0d1c223f4f367a492fa0b4a2afa105ec9752d44f9575504a6c49ecf048f6a"
  },
  "notice": {
    "path": "copyright",
    "sha256": "030511beb4d9d620ad09914c369c36ec0528dcf301d1923cc643c948ee7c6a38"
  }
}
```

```bash
bash runtime_2/stage.sh "$NEW_WIDE_SDK" --boxed-sdk --wide --cooperative-async \
  "--pcre2-input=$ABSOLUTE_INPUT_RECEIPT"
```

The two inputs must match the pinned bytes before publication. The
existing PCRE2 ABI probe also checks the chosen archive. Ordinary discovery
still follows Clang. When both files match the installed
`libpcre2-dev` ownership and checksums, the publisher can carry the
package notice automatically. Other ordinary installations retain their
existing Regex path. An explicit receipt supplies the two files on hosts
without the dpkg package inventory. The installed Regex generation carries
the notice and a provenance receipt with the archive and notice digests.

Use `distribution.py --require-notices` when qualifying the local release
handoff. It verifies the Date, Strtotime and Unicode notices against the
repository at the requested revision. It matches the PCRE2 receipt to the
engine archive in the selected Regex interface and verifies the notice
digest. This check also runs after extraction. Rejected archive or notice
pins and incomplete explicit inputs leave the prior package untouched.
The [focused receipt qualifier](../../../runtime_2/qualification/regex/package_notice_check.py)
also checks ordinary Regex operation when dpkg provenance is unavailable.
The original Date qualifier and the new receipt qualifier passed locally.

With these changes, fresh Core and Wide notice-qualified archives at
`d28bff2628c8b6708c80f59af3c723356adb981e` each passed all 43 extracted
R05 calls and pack-twice checksum verification. Core remained byte
identical. Wide added the Date notice, PCRE2 notice and PCRE2 receipt,
and verified five notice or receipt files in total. The old Wide archive
still qualified without the opt-in flag and reproduced its previous
digest. The opt-in run rejected it before creating output.

| Notice-qualified asset | Bytes | SHA-256 |
| --- | ---: | --- |
| Core | 1,639,181 | `07bdfa5dc8020b8c6898e07686b60adc58f79b3428021beb99f82f6006bec025` |
| Wide | 2,835,503 | `c8efecef2d946455d70c0df2d7d3cacdcb248c620ba671e3ce5af5c62ac03e52` |

[Original payload audit](/tmp/scpp-r2-sdk-payload-audit.H2jwtWoQ/payload-audit.json) ·
[Host packages and versions](/tmp/scpp-r2-sdk-payload-audit.H2jwtWoQ/host-packages.json) ·
[Core repack receipt](/tmp/scpp-r2-sdk-notices-verification.kbQrohb4/core-qualified/distribution.json) ·
[Wide repack receipt](/tmp/scpp-r2-sdk-notices-verification.kbQrohb4/wide-qualified/distribution.json)

## Promotion checklist for the receiving host

The published joined review records the local `271b3ab02` Core and Wide
handoff, the `64ac58ede` relocated Wide replay on an isolated WSL runtime
view, and focused RT1 client link maps. The notice-qualified repacks above
are separate evidence at `d28bff262`. The explicit PCRE2 receipt removes
the producer's dependency on dpkg provenance for that input. A receiver
can use the shipped PCRE2 archive directly. Record all results below
against one frozen compiler revision and the actual Core and Wide bytes
proposed for release. See [R05](r05_results.md),
[RT1](rt1_runtime_2_inventory.md), and the [R08 scope](README.md#r08--package-and-document-the-release).

### Fresh receiver with no module development packages

- [ ] **R05, clean installation and everyday workflow.** Verify both
  archive digests and extract each into a clean destination OS at a
  different path. Supply the documented PHP, Clang and system link
  toolchain, including the target startup and linker inputs it requires.
  Install only the destination runtime companions for the selected
  profile. Use the packaged launcher and ordinary discovery from outside
  the checkout. Replay the relocated R05 project and standalone workflows
  in Debug and Release, including an incremental edit and rejection with
  warm output preserved. Record the OS image, installed packages,
  compiler and archive pins, selected backend and tool trace showing
  LLVM 2 with zero application C++ compilation and no fallback. A
  fixture bundle and its Python runner can accompany the test; SDK
  publishers and module development packages are unnecessary on the
  receiver.
- [ ] **RT1, shipped and selected native inputs.** Check installed package
  manifests, archive digests and members, and host companion resolution
  through the normal linker search path. Replay representative client
  link maps with same-profile nonusing controls and attribute selected
  members, dynamic imports and reverse imports. The existing inventory
  covers both profiles and the focused link maps cover specific clients.
  Finish the outstanding attribution on the frozen candidate, including
  actual hosted clients in their corresponding environments. Offline
  archive inventory and companion lookup can run before any service is
  started. Any separate rebuild of native providers belongs on a producer
  with the required development inputs.
- [ ] **R08, exact handoff and documentation.** On the producer, verify
  reproducible Core and Wide packs with `--require-notices`, review the
  compiler-host, SDK and application dependency lists and third-party
  notices, and verify the active source ZIP excludes `v0.1`. On the fresh
  receiver verify the handed-off checksums and notice bytes, then rehearse
  installation and rollback using those same archives. Record the final
  filenames and digests for review. The previous pack-twice and WSL
  relocation runs supply a baseline for this exact-artifact check.

### Hosted fixtures

- [ ] **UI and Webview.** Run the ordinary Wide selection and desktop
  witnesses with an authenticated X11 display or disposable Xvfb with
  `xauth`, a writable runtime directory, and the GTK and WebKitGTK
  runtime companions. The isolated WSL replay passed original and boxed
  Debug and Release builds with these prerequisites. Repeat at the
  frozen pin. [Desktop qualifier](../../../runtime_2/qualification/wide_selection/check.py)
- [ ] **Curl, MySQLi and FastCGI.** Run Curl against a controlled loopback
  HTTP server, MySQLi against a disposable MariaDB instance with its own
  socket and test data, and FastCGI with `cgi-fcgi` and a private Unix
  socket. These fixtures need their server, client or socket tooling in
  addition to the SDK's runtime companions. Preserve independent results
  for linking and the service exchange. The desktop smoke and static
  companion inventory leave the service exchanges to these witnesses.
  [Curl](../../../runtime_2/qualification/curl/transfer/check.py) ·
  [MySQLi](../../../runtime_2/qualification/mysqli/boxed_stream/check.py) ·
  [FastCGI](../../../runtime_2/qualification/fcgi/check.py)

### After publication approval

- [ ] Verify the reviewed release notes and approved tag on main, then
  publish the release and attach the frozen Core and Wide archives and
  their checksum manifest through the reviewed workflow. The existing
  release event attaches the active source ZIP. Review SDK attachment
  permissions and workflow behavior before publication. Download the
  public attachments and compare them with the approved digests.
  [Release procedure](../../git_workflow_release_procedure.md) ·
  [Active source workflow](../../../.github/workflows/active-source.yml)

### Composed notice-qualified SDKs

At `17afb6171abe1e29df1e51425fbb26cb91535327`, both fresh SDKs passed
43 extracted R05 workflow calls and reproduced identical bytes on
repeat packaging with `--require-notices`. The Wide package contains
five verified notice and receipt files. The explicit input,
discovery and negative notice controls passed on that SDK. The
composed Core and Wide archive SHA-256 values are
`ba649e371da807fadbec8f56365b3365831168f854d520e92f85239dde5f88f2`
and `49b9a324794f2e8640aec09eb264857da99cd4752375b6ec29770d63995645a1`.
These are local candidate artifacts for the reviewed pin.
[Core receipt](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/package-core/distribution.json)
· [Wide receipt](/tmp/scpp-r2-bounds-notices-rebased.Q5NuNJGL/package-wide/distribution.json)

### Hosted desktop replay from the `0de41e4d1` Wide archive

The Wide SDK at `0de41e4d1162db2248e1e8b5f6e975d86b0ae034` verified 342
compiler inputs at digest
`9a2256a99850b76c6ba1e4d38c5c0e0c36dea0d969665c84e456f29b5dad745c`.
The local `--require-notices` pack passed all 43 extracted R05 calls and
verified five notice or receipt files. Two packs produced identical bytes.
The 2,844,801-byte Wide archive SHA-256 was
`8c2a72fdea360a355f315b7e078030f0b7e102d4318b221c4c14b2abc32514c7`.

The [unchanged Wide qualifier](../../../runtime_2/qualification/wide_selection/check.py)
ran from that extraction in the isolated WSL runtime dependency view.
Its authenticated private Xvfb display passed `XOpenDisplay` and
`gtk_init_check`. GTK, WebKitGTK, JavaScriptCoreGTK, JSON-GLib and GIO Unix
`pkg-config` metadata and `fcgiapp.h` were absent. Clang resolved the
installed versioned library companions on normal system paths. The test
network namespace had only loopback and no routes.

Original and boxed each passed in Debug and Release. The original trace
was `wide selection verified`. The boxed trace was
`symbol=A+B|{"symbol":"C+D"}|{"ready":true}|wide selection verified`.
All four runs observed `webview_ready`. Xvfb reported only the expected
libEGL warnings about unavailable accelerated rendering. Each build emitted
39 LLVM inputs. The original linked 17 SDK archives and boxed linked 18.
The manifests showed zero application C++ input, support source or fallback
adapters. The four ELFs had direct GTK, WebKitGTK, JavaScriptCoreGTK,
JSON-GLib, GLib, GObject, GIO and libc dependencies. The release executable
and LLVM manifest digests are recorded in the artifact receipt. The extracted
SDK matched the packaged payload after the desktop builds and runs.

This replay qualifies the local Wide archive on the isolated WSL view.
The final frozen archive still requires a fresh receiving-OS replay.

[Local Wide archive](/tmp/scpp-r2-desktop-0de.dlShjjU2/package/simplecpp.tar.gz) ·
[Distribution receipt](/tmp/scpp-r2-desktop-0de.dlShjjU2/package/distribution.json) ·
[Desktop runner](/tmp/scpp-r2-desktop-0de.dlShjjU2/hosted.sh) ·
[Hosted log](/tmp/scpp-r2-desktop-0de.dlShjjU2/hosted.log) ·
[Desktop traces and artifacts](/tmp/scpp-r2-desktop-0de.dlShjjU2/artifacts.json)

## Freeze preflight at `299851bb4`

Private Core and Wide copies verified all 342 compiler inputs at
`299851bb43f100f0c4755e377f49fe54d3471de4`, with compiler input digest
`f7f617a0ba9e1e984ff676b254d097b73a0ad11fc3b1dbef7a7cd1b31b394a3f`.
The static RT1 command verified package ancestry and seven distinct Core
and 22 Wide archives. The five Wide notice and receipt files matched their
pinned inputs, and the explicit PCRE2 producer receipt matched both local
files. These copied stages provide preflight evidence for the commands.

| Needed before running | Preflight finding and required setup |
| --- | --- |
| Frozen stages and packaging | Produce fresh Core and Wide from the same full commit and record each catalog and fundamentals digest. Select boxed and cooperative profiles and explicitly use `--threaded-workers` for the worker-qualified pair. The inspected copies have cooperative active and no worker publication. Wide needs the development inputs on the producer. Supply the verified `--pcre2-input=/absolute/input.json` before the optional trailing `--threaded-workers`, then use `distribution.py --require-notices`. |
| RT1 and installed Wide host libraries | Plain WSL lacks `libwebkit2gtk-4.1.so.0`, `libjavascriptcoregtk-4.1.so.0` and `libjson-glib-1.0.so.0`. The existing isolated runtime dependency view resolved all twelve Wide companion roles and the Core math role using normal system paths. Use the same qualified runtime view for the WSL receiver. |
| Hosted display | The desktop qualifier accepts a working authenticated X11 display or disposable Xvfb with `xauth`. The aggregate `support_replay.py --display` preflight also requires `xdpyinfo`. WSL currently lacks that executable, supplied by Ubuntu's `x11-utils`. The existing direct desktop run verified the authenticated display without that probe. |
| Hosted services | Request the Curl, MySQLi and FastCGI fixtures explicitly. The current WSL host has the MariaDB server, initializer, admin and client tools and `cgi-fcgi`. The commands need permission to bind a private Unix socket or loopback address. Each service fixture has independent installed evidence. |
| P01 native references | The full route reads one captured Preview reference and its independently supplied SHA-256. Prepare a single compatible capture for the required unpaired controls rather than combining captures with distinct SDK provenance. A focused `--p01-case` run omits supplemental module probes. Some of those probes use their own specialized fixtures for the final evidence. |

The P01 route initially failed before compiling `sequence_assignment/batch.phs`
because its work path treated part of the fixture ID as an uncreated parent
directory. Replay now percent-encodes each offline fixture ID as a single
path component and retains the original ID in the report. All 145 current
IDs map to distinct reversible paths. `sequence_assignment/batch.phs` and
`structured/loops.phs` built through installed LLVM 2 in Debug and Release
and matched the verified native reference with SHA-256
`753e247e2a1a0c6f00aaf796976ea279499a2061be57d38b18f3b950ccd0001e`.

After the freeze, run the full R05 extraction and relocation replay, RT1
inventory and selected link maps, and hosted checks with the exact archives
under review. The final clean receiving OS install, executable and manifest
rollback, and attachment digest verification still need the frozen assets.
Public attachment remains subject to publication approval.

[Static inputs and notices](/tmp/scpp-r2-preflight-299.qCjtjkw5/static-inputs.json) ·
[Plain RT1 inventory](/tmp/scpp-r2-preflight-299.qCjtjkw5/inventory-plain.json) ·
[Runtime view inventory](/tmp/scpp-r2-preflight-299.qCjtjkw5/inventory-runtime.json) ·
[Host tool preflight](/tmp/scpp-r2-preflight-299.qCjtjkw5/tools.txt) ·
[P01 before](/tmp/scpp-r2-preflight-299.qCjtjkw5/p01-runner-reproduction/report.json) ·
[P01 paired replay](/tmp/scpp-r2-preflight-299.qCjtjkw5/p01-runner-fixed/report.json)
