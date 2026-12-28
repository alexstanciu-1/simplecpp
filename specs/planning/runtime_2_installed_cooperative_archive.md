# Staged direct cooperative task archive

Doc Status: planning

This private installation uses the unchanged eight-mode source fixture
qualified at `d35516d0a`. Stage Runtime 2 in a disposable prefix and explicitly
select both the compiler catalog and the private scheduler archive.

```sh
bash runtime_2/stage.sh "$stage"
php8.5 "$stage/compiler/metadata/publish.php" "$stage/compiler/generated" --profile=cooperative-word-v1
php8.5 "$stage/publish_text.php"
php8.5 "$stage/publish_cooperative.php" --activate
"$stage/scpp" run /absolute/path/to/application -- arguments
```

The installer builds [the scheduler](../../runtime_2/cooperative/scheduler.phs)
as ordinary Simple C++ and validates its six physical roles, current target,
and host sleep ABI. It packages that object with the fixed LLVM 2 frame
adapter, then selects the hashed receipt and archive under
`compiler/generated/private-cooperative`. The transient SDK-library interface
is removed with the publisher's temporary work. The installed receipt contains
an artifact digest and target identity. It exposes no source module or callable
role. Only the publisher can bind the internal resume and bounded sleep
operations while compiling the scheduler source.

The launcher admits the frame service only for the selected catalog and
installed receipt. It adds the archive only when a lowered unit requests the
service. LLVM manifest reuse checks the selected generation and hashes, and the
native link step compares the exact path and digest against its link plan.
Applications with no task use add no scheduler archive.

The [staged installation qualifier](../../runtime_2/qualification/authored_scheduler/check_installed.py)
starts from fresh default and opt-in prefixes. It replays all eight original
source modes via `scpp run` in debug and release builds, verifies the two source
units, and checks the exact archive input in each manifest. The test binary
links libc only and resolves `clock_nanosleep@GLIBC_2.17`. The frame and
scheduler operations do not appear in the executable's dynamic exports. The
ordinary default catalog denies the authored async source. Selecting the
compiler catalog without installing the archive denies the service. A warm
or cold damaged archive, missing file, malformed receipt, or mismatched
target rejects before link, and restoring the exact input makes the same
source runnable again.

A permanent host wait failure retains the earlier private fail-stop scope.
The adapter restores the previous scheduler activation and retires the
pending frame followed by its waiting parents. The staged trial then reports
the wait failure and exits. Injected EINVAL against an ordinarily linked
executable verified both the root and child/parent retirement traces. Recovery or propagation to the synchronous
caller's own cleanup remains open before public activation. Neither this
archive nor its compiler catalog is a default installation.

## Ordinary SDK activation

`bash runtime_2/stage.sh "$stage" --cooperative-async` installs the selected
catalog, canonical text, and the verified scheduler as one relocatable SDK.
The opt-in can compose with the existing boxed catalog. Existing async programs
retain their source and manifests. The [ordinary installed probe](../../runtime_2/qualification/authored_scheduler/check_sdk.py)
covers the unchanged managed source, text, checked Result, nullable text and
suspending finalizer fixtures in debug and release. It also checks archive-only
dependency selection, retirement, and recovery after missing or damaged selection.

A two-source witness wraps a suspended child and parent in a synchronous catch
and finally. The qualified Linux preview's `nanosleep` observes an injected
`EINVAL`, resumes the child's finalizer, reports the original error to the catch,
runs caller finally and exits 0. The installed Runtime 2 path observes `EINVAL`
from `clock_nanosleep`, retires the child then parent, reports
`runtime_2 cooperative wait failed` and exits 1 before synchronous finally.
This remains an Alpha gate.
