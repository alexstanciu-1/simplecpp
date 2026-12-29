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

For Alpha, the existing explicit command runs immediately after staging a
disposable SDK and before making it available to applications. An installer
option such as `--threaded-workers`, orthogonal to the boxed, Wide and
cooperative selectors, could invoke the very same trusted publisher before
the final protected SDK rename and record the selected archive and profile
pins. That would deliberately retain current strictness within the selected
SDK. A normal app would use `scpp build` or `scpp run` with its ordinary
manifest and no private flags. With the feature unavailable on stock
installs, release material should tie the larger R04 claim to that selected
profile.

For a later stock default, prefer verification on demand using a
cooperative-style trusted selection. Keep the existing worker interface
and collection/target closure validation, and separate its selected
capability from ordinary eager module graph loading. The emitted worker
service requirement should trigger verification and a pinned archive link,
including revalidation on reuse. A worker-free app should continue to build
without the archive while an affected worker app should report the integrity
error and retain the prior build. This changes selection and verification
timing, independently of the scheduler and segment ABI. Keeping strict
ordinary module semantics in a later default is also possible if the
release explicitly requires worker package integrity for all applications.
No installer or default policy was changed for this comparison.

[Core and Wide comparison](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/matrix.log) ·
[Cooperative damage control](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/cooperative.log) ·
[App alias control](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/alias.log) ·
[Comparison driver](/tmp/scpp-r2-worker-sdk-activation.JytpCGM4/verify.py)
