# Runtime 2 lexical filesystem operations

Doc Status: planning

The Linux x86-64 proof uses composed pin `e977e2ac68e11c7331b96e3ea7262d18a5bbc932`.
The [filesystem contract](../../filesystem_module.md) publishes
`fs_basename` and `fs_dirname` with PHP spellings `basename` and `dirname`.
Both accept a readonly string and return an owned string. The preview
`fs_basename("abc/def")` expects `def`. POSIX treats only slash as a
separator. Trailing separators, runs of root separators, empty paths, raw
bytes, and embedded NUL all follow the target's lexical path behavior.

## Private archive evidence

The [qualification provider](../../../runtime_2/qualification/filesystem_lexical/provider.phs)
uses scoped readonly text, byte indexing, and text slicing. The
[qualification runner](../../../runtime_2/qualification/filesystem_lexical/check.py)
publishes the two managed exports, detaches the producing source, relocates the
archive, and verifies actual use of the relocated archive and no C++ build
inputs. The caller's executable depends on libc.

All 26 byte pairs match a length-aware Linux libc++ `std::filesystem::path`
reference used as an independent test oracle. The relocated LLVM archive
passes ASan, UBSan and LSan across all 26 pairs. Three counted allocation
failures leave zero outstanding blocks. The two failures reaching the
assignment preserve its old value through `finally`. These observations
cover the Linux target and its archive. Windows lexical semantics and
`fs_is_windows()` are separate target work.

Run the archive proof locally in a disposable stage on Linux x86-64.

```bash
repo="$PWD"
proof=$(mktemp -d)
bash runtime_2/stage.sh "$proof/site"
cd "$proof/site"
php8.5 compiler/metadata/publish.php "$PWD/compiler/generated"
php8.5 publish_text.php
python3 -B "$repo/runtime_2/qualification/filesystem_lexical/check.py" "$proof/checks"
```

The runner restores the original stage module catalog and leaves the staged
archive for inspection. Use a fresh stage on each run.

## Publication requirements

The existing trusted module catalog can select and validate the relocated
installation package once its `filesystem` entry is added in a test stage.
Digest damage denies linking and restoring the archive recovers it. The pin
has an installed JSON-specific source binding and has no filesystem-specific
binding. A project-supplied ordinary package leaves canonical filesystem
names unavailable. Its explicit qualified calls require a named local or
parameter, so they cannot implement the published literal witness.

A production binding would reuse explicit `runtime::filesystem` activation,
the current flavor and general-API rules, and the trusted installation
archive checks. The narrow addition would associate only the existing
source names with the two exact readonly canonical-string signatures and
prepare synchronous temporary borrows for expressions. The unchanged PHP
and general-spelling witnesses, no-import and independent project-package
denials, and missing, damaged, and restored installed packages remain the
source publication checks.

## Queue-report

The unchanged [queue-report](../../../examples/queue-report/main.phs) first
denies the missing filesystem submodule. With the verified archive selected
in the test stage it instead reaches `Unknown function: fs_get` at line 7.
The real file read still requires the installed `fs_get(path): result<string>`
provider preserving exact bytes, successful empty files, owned error results,
NUL path rejection, and cleanup. It is an OS operation outside the lexical
provider.

A diagnostic variant with the fixture bytes supplied directly reached
`Unknown function: explode` at line 19 through the public launcher. A
development build with the separately selected authored fields provider then
matched the expected snapshot. Installed fields publication still needs a
public-launcher check for the unchanged example.
