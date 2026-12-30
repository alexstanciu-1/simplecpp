# Runtime 2 relocated retained frontend

Doc Status: planning

[The R01 provider checkpoint](r01_results.md) qualified the preview PHP
analysis service against the same provider as the build path. The
[R05 workflow results](r05_results.md) timed ordinary commands with no
resident frontend. The Alpha replay keeps [ordinary distribution](runtime_2_r05_distribution.md),
the retained compiler and the PHP service as separate checks.

## Relocated Wide retained compiler

On WSL, a fresh stage from `e22acb03a8cdeb7a85b5cdc892707f5ba3b87482`
used `--boxed-sdk --wide --cooperative-async` and moved to a separate SDK
directory before use. The support replay attested 341 installed compiler
and launcher inputs, with file inventory digest
`a46fb3667713392b516cc79bb9c80174386a941b2de04a5843f767cc3dbf24a9`
and Wide catalog
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

The existing [retained Wide qualifier](../../../runtime_2/qualification/retained_wide.php)
uses the installed PHP host, the trusted collection sources and the selected
JSON archive. It passed Debug and Release. Each cold run prepared 29 bodies;
the no-op reused all 29 and emitted no units. A same-size JS edit at a fixed
timestamp prepared one body and reused 28. A rejected edit preserved the
previous LLVM manifest and executable. Rewind matched fresh LLVM artifact
identities and native executable bytes. Ordinary `scpp check` and
`scpp run` also passed on the same restored client in both modes and printed
the JSON string containing an escaped NUL. Both paths used LLVM 2 without
application C++ sources, adapters or fallback. The selected JSON publication
was `0a73d4b367bba1bbd3639595f38a6ea2e9a6eeff50931e1b921fb589325120c0`
and its archive was
`c2d36d1bc4f7b8838155097fd84f9f42efdf34e04419aae7425b21e56c1866a3`.

## Baseline PHP analysis service failure

At `e22acb03a`, the relocated Runtime 2 `scpp frontend` exits 2 with
`Invalid arguments. See scpp --help.` The stage also copies
`compiler/main.php` and the PHP analysis daemon. A direct invocation through
that entry point starts the Unix socket, but two requests return exit 1 and
`Missing or invalid standard SDK selection. Build scpp_standard_sdk or reinstall the SDK.`
The same daemon responds to `status` at generation zero and stops normally.
This happens with both the Wide JSON client and the three-source, service-free
[records fixture](../../../compiler/tests/fixtures/lowered_ir/records)
used by the switch rehearsal.

As a positive control, the matched preview SDK from source
`e826418d3cca00c49e01da3d9712c06af550a586` and selection
`ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
accepted the same three-source application. The same daemon reported
generation 1 with three added roots and generation 2 with all three roots reused.

[The service](../../../compiler/host/frontend_service.php) called
`Library_Build::with_project`, which resolved the preview consumer and
its `native-layout/facts.json`. [The Runtime 2 launcher](../../../runtime_2/scpp)
selects the installed scalar target independently through
`Developer_Command`. The translated native frontend has a separate
development-only disposition in R01.

## Approved daemon ownership

Alpha binds the Runtime 2 analysis service to the installed SDK used by
the existing private `compiler/main.php frontend` command. Each canonical
installed Runtime 2 SDK path owns an independent app-local socket, lock,
log, and retained dependency directory. The preview keeps its existing
socket and protocol. The existing `frontend`, `status`, and `stop` actions
operate on the service for the requesting SDK. Replacing an SDK at the same
path retains the existing stop and restart workflow.

## Installed service qualification

The installer-owned profile selects the ordinary Runtime 2 target facts
and provider graph. The three-daemon replay passed on joined
`7a10ab60b8d9e4676790325c7228c4623eafad71` with 342 attested compiler
and launcher inputs, using the matched unmodified preview installation.
Two relocated Runtime 2 SDKs and preview used separate PIDs and published
an ordinary source library to three isolated dependency workspaces. A
symlink alias of SDK A reused its PID. A stale Fields archive left A at
generation 2 while B advanced. Mismatched target facts left A at
generation 3. Restoring each input reused all three application roots in
A's existing process. Stopping A through its alias left B and preview
running. Restarting A at the same path started a new PID at generation 1.

The worker's fresh stage at `c8784184e47604b8e70330708758f2f598923d58`
also passed the ordinary JSON launcher and retained build checks in Debug
and Release. [Joined replay](/tmp/scpp-r2-joined-frontend.ko00ddyd/socket-proof)
· [Fresh install replay](/tmp/scpp-r2-r05-installed-frontend-final.ycPK0s2i)

## Focused replay

Use the stage's usual Wide host prerequisites, PHP 8.5 and a local Unix
socket. Set `ROOT` to a new disposable directory outside the checkout.
Set `PREVIEW` to the matched preview installation. The socket replay
uses the unchanged three-source switch rehearsal app and gives all three
daemons the same application and ordinary source library dependency.

```sh
export XDEBUG_MODE=off
bash runtime_2/stage.sh "$ROOT/stage" --boxed-sdk --wide --cooperative-async
mkdir "$ROOT/relocated"
mv "$ROOT/stage" "$ROOT/relocated/sdk"
SDK="$ROOT/relocated/sdk"
for mode in debug release; do
  php8.5 runtime_2/qualification/retained_wide.php "$SDK" "$ROOT/$mode" "$mode"
done
"$SDK/scpp" check "$ROOT/debug/app"
"$SDK/scpp" run "$ROOT/debug/app" --release
python3 -B runtime_2/qualification/installed_frontend_service.py \
  --preview "$PREVIEW" --runtime2 "$SDK" --work "$ROOT/socket-replay"
```

[WSL capture](/tmp/scpp-r2-r05-live-retained.39pRrOTG) includes SDK
attestation, both retained reports, ordinary executable products and the
socket diagnostic on the service-free Runtime 2 client.

## Replay after keyed weak delivery

The Wide SDK at `25f016463b5b342443a12756f85503520b0f69da` passed the
retained Debug and Release replay for a counted heap label across
PHP and JavaScript units. Cold, unchanged, edited, rejected,
restored, and fresh builds used the LLVM 2 path. The ordinary Preview
SDK and two relocated Runtime 2 SDKs also passed the three-daemon
qualifier. A stale archive and mismatched target facts kept the affected
generation and left the other processes available. Restoring each input
reused the same daemon. Stopping through an SDK alias left the other
daemons running, and a restart at the original path used a new process.
The daemon replay used approved disposable Unix sockets in WSL.
[Retained Debug report](/tmp/r2f25.S9kdKm/retained-debug.json)
· [Retained Release report](/tmp/r2f25.S9kdKm/retained-release.json)
· [Three-daemon replay](/tmp/r2f25.S9kdKm/socket-authorized.json)

## Replay on the public combined owner-condition candidate

The installed Wide stage passed at exact
`6ad912994828c6435646e2b7da9bf5c2bc19adcf`. The relocated copy attested all
342 compiler files with digest
`e8b3a8d914bf44eaef6f17f9130680189b371e0a51bf4c483dd2d7d4f956e6ad`
before and after the replay. The matched installed Preview copy used the
sealed provider `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`.

The existing three-daemon witness used one disposable project and two SDK
paths plus Preview. All three started in separate processes and dependency
workspaces. The SDK A symlink resolved to A's existing process. A stale
Fields archive and mismatched target facts each held A's previous generation.
Restoring each input reused all three application roots in the same process.
Stopping through the alias stopped A alone. Preview and SDK B kept their
original PIDs. Restarting A used a new PID at generation 1. The daemon
qualifier found no generated C++ in either Runtime 2 workspace and left no
sockets after cleanup. The initial sandboxed run could not bind a Unix
socket. The authorized replay used only local disposable Unix sockets.

The installed retained JSON witness passed in Debug and Release. The cold
run prepared 29 bodies, the unchanged run reused all 29, and the same-size
JS edit prepared one and reused 28. The rejected edit preserved the previous
manifest and executable. Rewind and fresh builds agreed on LLVM artifacts
and executable bytes. Ordinary `scpp check` and `scpp run` also passed in
both modes with the counted NUL output. The artifact audit verified pinned
JSON linkage, LLVM 2 products, libc as the only direct dynamic dependency,
and manifests free of application C++, native or support sources, and fallback
adapters. The replay covered the installed PHP host and the retained build
witness. Production settings were untouched.

[Installed stage attestation](/tmp/r2f6.eGrxVA/wide.json) ·
[Three-daemon replay](/tmp/r2f6.eGrxVA/socket-authorized.json) ·
[Retained Debug report](/tmp/r2f6.eGrxVA/retained-debug.json) ·
[Retained Release report](/tmp/r2f6.eGrxVA/retained-release.json) ·
[Ordinary artifact audit](/tmp/r2f6.eGrxVA/ordinary-artifact-audit.json)
