# Runtime 2 lexical filesystem operations

Doc Status: planning

The private Linux x86-64 proof used composed pin `e977e2ac68e11c7331b96e3ea7262d18a5bbc932`. The staged source binding uses composed base `f1703da96`.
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
php8.5 publish_json.php
python3 -B "$repo/runtime_2/qualification/filesystem_lexical/check.py" "$proof/checks"
```

The runner restores the original stage module catalog and leaves the staged
archive for inspection. Use a fresh stage on each run.

## Staged source binding

The compiler uses the existing explicit `runtime::filesystem` activation and
trusted archive checks to bind the two exact readonly canonical-string
signatures. The source roles prepare a synchronous temporary borrow for
expressions. General names are available in C++ flavor and wherever the
existing `general_api` flag grants them. PHP spellings stay PHP-only. An
ordinary dependency still requires a named local or parameter for readonly
inputs and supplies only its ordinary qualified names.

The qualification runner installs the archive in the disposable catalog. It
runs the existing PHP and general literal witnesses, general spellings in all
four flavors, and an exact import and rooted call. It rejects missing
activation, a foreign runtime manifest, private archive names, a catalog entry
redirected away from the trusted package location, and a valid archive with a
mismatched return type. It verifies the launcher's link
manifest and reuses the same warm project across missing and damaged archives,
restoration, an activation edit, and a source edit. A combined caller exercises
the installed JSON and filesystem archives with canonical text. Standalone
JSON and the canonical text publisher and incremental library checks also
pass in WSL. The shipping catalog and stage publication procedure are
independent of this proof.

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
