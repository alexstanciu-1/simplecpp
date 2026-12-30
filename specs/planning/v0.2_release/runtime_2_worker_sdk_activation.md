# Runtime 2 worker SDK activation

Doc Status: planning

The [preview R04 contract](../../compiler_entry_v0_2.md#parallel-block-expressions)
makes the published MT segment runtime sufficient for ordinary joined
programs. A client can submit multiple fixed jobs or runtime-sized `each`
entries, request exclusive or shared grants, set worker caps, and receive
results in submission order. Native preview generates that capability from
the `mt_segments` runtime selection. In the Runtime 2 SDK, the
[caller-only profile](../../../runtime_2/README.md#caller-executed-vector-segment)
admits the limited serial vector cases. Its larger batch feature has a
separate verified archive.

## Ordinary installation and launcher evidence

Both Core and Wide were freshly staged from
`75fdd6ab6fa6b27d00655533113183f365eefa0b` with `--boxed-sdk
--cooperative-async`, inserting `--wide` for Wide. Each matched 340
compiler inputs. Wide used the existing isolated WSL development dependency
view. Both stock installs include `workers/` and
`publish_worker_probe.php` but do not publish or select a worker package.
The cooperative archive is independently published by the cooperative flag.

On separate SDK copies, `php8.5 "$SDK/publish_worker_probe.php" --activate`
published the verified package and added one `worker-probe` alias and one
default in the SDK catalog. The launcher used only the verified archive
after publisher source and work directories were removed. Both build modes
showed the same behavior.

| Stock or selected | Unchanged [R04 worker program](../../../compiler/tests/compiler_capabilities/release/workers.phs) | One readonly integer grant and worker-free app |
| --- | --- | --- |
| Stock Core and Wide | Compilation stops at line 18 with `This runtime requires one job with one read-only vector segment`. | Both pass, without a worker archive link input. |
| Selected Core and Wide | Under active and sleep waits, success prints `48\|95\|59\|3`. Overlap fails with prior items `48\|` and index failure prints `49\|`, preserving the disjoint writer's effect. Both failed modes match the preview diagnostics and status. | Both pass. Both manifests include the selected static worker archive. The worker-free executable imports no pthread functions. |

The selected builds use LLVM application inputs and libc as the only
dynamic dependency. Stock hashes remained unchanged. With the worker
alias present but omitted from SDK defaults, both modes still deny the
frozen case, even if an app explicitly requests the installed alias in
its manifest. Capability selection belongs to the installer.

| Artifact | Core | Wide |
| --- | --- | --- |
| Stock catalog | `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3` | `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b` |
| Worker-selected catalog | `6fe811a01d38f4191f25b7dd206e26e65f0184380ce77aa59b1908889893afdf` | `0c5b7e1455282d963bcab7c90b0314bdc2d697e0a5e023a945328a190b2dd0ac` |

Both selected copies resolve worker interface
`726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03`,
archive `0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f.a`,
and required collections generation
`fb85703a67f2dc3ed44ab172fcf52a72a3c4fe130ef313d71bd2e2df2bd29fb9` on
the selected packed value ABI. Publish the exact target facts, value ABI,
collections receipt and archive closure with the SDK. The staged
publisher uses 64-bit PHP 8.5, Clang and the selected archiver. The bound
provider targets Linux x86-64 on the qualified glibc ABI. The probe checks
pthread storage tuples of 8/8 for the thread handle, 40/8 for the mutex,
and 48/8 for the condition variable, plus the POSIX constants and symbols
in the [host proof](runtime_2_worker_host_proof.md). The worker executable
imports `pthread_create` and `pthread_join` at `GLIBC_2.34`. This is a
link symbol floor, with runtime qualification on WSL glibc 2.39. The
worker requires permission to create POSIX threads and no display,
database, or separate pthread DSO on the observed target. Existing Wide
providers retain their own installation prerequisites.

## Selection and integrity decision

A selected default enters the ordinary module loader before preparation.
Removing or corrupting the selected archive rejects both the worker app
and the worker-free app in Core and Wide. The error is `Missing or stale
archive for runtime-worker-probe`. All affected warm executables and
LLVM manifests keep their bytes and mtimes at rejection. Restoring the
archive recovers the original executable bytes. This is the ordinary
strict module policy for an installer-selected dependency.

The existing cooperative private receipt gives a distinct, already tested
model. It binds a selected receipt identity before preparation, then checks
the interface and archive and records the link input only when lowered code
requires the cooperative service. A matching Core control in both modes
continued to run its plain app with the selected cooperative archive missing
or corrupted and denied its async app. The original async build recovered
after restoration.

Alpha approves a `--threaded-workers` installer option with on-demand
archive validation. Use the existing trusted publisher before the atomic
SDK rename and record the selected archive and profile pins. Applications
use `scpp build` or `scpp run` with their ordinary manifests.

Keep the existing worker interface and collection/target closure checks.
The emitted worker service requirement triggers verification and a pinned
archive link, including on reuse. A worker-free application continues to
build with the archive missing or corrupted. A worker application reports
the integrity error and retains its prior build. The change concerns SDK
selection and verification timing. The existing scheduler and segment ABI
apply. The production default remains a separate release decision.

## Installed qualification

Joined `55ed82555` passed the worker SDK qualifier on Core and Wide in
Debug and Release. The unchanged worker fixture matched active and sleep
traces when selected. The stock SDK rejected the fixture. The selected
SDK rejected both warm and cold worker builds with the archive missing
or corrupted and preserved the prior warm executable and LLVM manifest.
Worker-free direct builds and builds through a source-library dependency
continued to run with no worker archive input. The existing manual
publisher and explicit standalone archive checks also passed.

A split-source client using both `mt_join` and `async_wait` printed
`FR|9|5:9` in both modes on both profiles. Its LLVM manifest selected each
archive once and recorded no application C++ or fallback. Packaging the
selected Wide SDK passed the 43-call R05 workflow. The same client ran in
both modes after extraction, with all selected archives inside the
relocated SDK.
[Joined composition results](/tmp/scpp-r2-alpha-55ed.y865qaua/composition.json) ·
[Selected Wide distribution receipt](/tmp/scpp-r2-alpha-55ed.y865qaua/worker-distribution/distribution.json)

[Core and Wide comparison](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/matrix.log) ·
[Cooperative damage control](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/cooperative.log) ·
[App alias control](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/alias.log) ·
[Comparison driver](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/verify.py)

## Composed Core worker replay at 0de41e4d1

A fresh Core SDK installed with `--threaded-workers` on
`0de41e4d1162db2248e1e8b5f6e975d86b0ae034` matched all 342 compiler
inputs and selected worker publication
`b2d6a18c4883f3d30afd447fe80501ea6597e998ec7b94ad7932ef451e76d5cf`.
The ordinary launcher passed Debug and Release active and sleep
checks. It validated the worker archive on demand and recovered after
missing and damaged archive tests. Worker-free applications and an
ordinary source dependency also passed that selection replay.

The separate installed join probe completed workers in order 2, 1, 0
under both wait policies. It released failures 1 and 2 before selecting
submission 0 and released that error after reporting. Injecting the
24-byte result allocation failure after join preserved the prior
destination and left completed segment writes visible. The same
observations passed with ASan and UBSan using the disposable observer.
[SDK attestation](/tmp/scpp-r2-workers-0de.1dFWazwh/selected.json)
· [Launcher selection evidence](/tmp/scpp-r2-workers-0de.1dFWazwh/selection)
· [Instrumented join artifacts](/tmp/scpp-r2-workers-0de.1dFWazwh/join-delivery-sanitized)

## Fresh Wide installer with both runtimes and pinned PCRE2

On `ca3f76064b3bd947af771470336557574d1dcf18`, the ordinary installer
published a fresh Wide SDK in the isolated WSL producer dependency view.
No follow-up publisher invocation was needed.

```bash
XDEBUG_MODE=off bash runtime_2/stage.sh "$NEW_WIDE_SDK" --boxed-sdk --wide \
  --cooperative-async "--pcre2-input=$ABSOLUTE_INPUT_RECEIPT" --threaded-workers
```

The relocated payload verified 342 compiler inputs at digest
`24367e2bbd4d44db030107ea058c95e89f7b34a63a60f242c2e4f4539735e3c1`
with Wide catalog
`0c5b7e1455282d963bcab7c90b0314bdc2d697e0a5e023a945328a190b2dd0ac`.
It selected worker publication
`b2d6a18c4883f3d30afd447fe80501ea6597e998ec7b94ad7932ef451e76d5cf`
and cooperative publication
`74388268a0730727e55a3949229716cd07a60b34e1cab196cdbcb51091a632d3`.
Both archive digests matched their receipts. The Regex receipt preserved
both digests from the explicit input, and all five Wide notice and
receipt files passed the release validator.

The unchanged worker fixture produced its success, overlap and index
traces in Debug and Release under active and sleep waits. A cross-unit
variant ran the same worker cases and appended `|async:42` on success
after waiting for a cooperative timer. Its LLVM 2 manifest selected each
worker and cooperative archive once. The original fixture selected only
the worker runtime, and the same-stage literal control selected neither.
All six builds linked libc, with no application C++ input or fallback
adapters. The relocated payload fingerprint stayed fixed. This verifies
the combined installer flags and focused launcher use. The frozen fresh
receiving-OS qualification remains open.

[Installer log](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/stage.log) ·
[Attestation and installed traces](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/installed-check/report.json) ·
[Focused driver](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/installed-check/verify.py)

A focused package check at the same pin reused the distribution payload
allowlist, canonical tar and gzip writer, SDK identity checks and release
notice validator. The two packs were byte-identical at 2,862,389 bytes
with SHA-256
`f34f1fa5fe6cd0c253cb6782b4f1dbbb16dd00ec2a858da6556f83abd6de2b92`.
Their 618 payload entries matched the verified extraction, including
permissions and links. The extracted worker and cooperative selections
retained their exact publication and archive pins. The PCRE2 receipt kept
both explicit input digests, and all five notice and receipt files matched.

The combined fixture ran through the ordinary launcher in that extraction.
All twelve Debug and Release active and sleep outcomes matched, including
both rollback cases. The LLVM 2 manifests linked the two runtime archives
once each from inside the extraction. The literal controls selected
neither. The extracted payload stayed byte-identical. This focused check
covered packaging and the combined launcher. The full frozen workflow and
fresh receiving-OS qualification remain separate.

[Canonical archive](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/package-check/simplecpp.tar.gz) ·
[Archive and extraction attestation](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/package-check/distribution.json) ·
[Extracted launcher traces](/tmp/scpp-r2-wide-workers-notices.ZZlv5y9K/package-check/launcher-check/report.json)
