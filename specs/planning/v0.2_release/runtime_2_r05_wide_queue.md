# Runtime 2 R05 Wide queue replay

Doc Status: planning

The [R05 release replay](r05_results.md) used preview Wide generation
`e3a81297b6c9d5d89c9b15ff0a06d63fd4869186101ffca177be176a3997ba7a`.
The [category11 preset](../../../CMakePresets.json) selects exactly
`numeric`, `datetime`, `json`, `regex`, `filesystem`, `io`, `process`,
`curl`, `mysqli`, `ui`, `webview` and `fcgi`. The stage's implicit
fields support sits outside this list.

A focused replay from `e438086a85070f660558bfa69e2b14fdfa651e71` on
Linux x86-64 WSL used the existing staged publishers.

```bash
bash runtime_2/stage.sh "$stage"
php8.5 "$stage/compiler/metadata/publish.php" "$stage/compiler/generated"
php8.5 "$stage/publish_text.php"
php8.5 "$stage/publish_fields.php"
php8.5 "$stage/publish_filesystem.php"
```

The unchanged [queue-report](../../../examples/queue-report/module.json)
explicitly requests `filesystem`. It reads through `fs_get` and splits
fields through stock `explode`. Before filesystem activation, both the
Core catalog and its launcher give `Unknown submodule: runtime::filesystem`.
A filesystem catalog without the fields default rejects `explode`.
Restoring both grants recovers the same project.

The public launcher ran from outside the checkout with spaces in the
installation and caller paths. Both debug and release matched the fixture
output for the included snapshot, usage with no argument, absent input and
empty input. The publisher source directories were then moved aside and
the queue and original preview numeric fixture ran against the existing
archives in both modes. The numeric fixture matched the signed and
unsigned narrow values and the full-width text hash. Each queue link
manifest contained only the two archives below, with no application
C++, native adapter or fallback inputs. Both products needed only libc.

| Provider | Publication | Archive SHA-256 |
| --- | --- | --- |
| Fields | `58196e776f79d04006f6496c683658e83ee1dd784600b76bbb4cc62878461bc3` | `41bbde68e7d818ef99f58f7f43e8f9a22c427fb82b95b85e367722413e810664` |
| Filesystem | `097ad750962a6a751c9383501e79c354c4c33ae2a49af911288dd6a458003fb4` | `94d33988cb75964ff5c95e14ed376b20dd8348db789a7ada2c8234e375859013` |

Deleting either selected archive rejected both a warm and cold queue.
Corrupting either archive rejected the warm release queue. The original
publishers rebuilt each removed or damaged artifact at the same path
with the same bytes and generation. A missing catalog manifest had
caused the filesystem publisher to exit with an uncaught PHP type
error. It now exits with its existing catalog diagnostic before
publication. Restoring the exact catalog and invoking the publisher
recovers the original filesystem generation. The [filesystem
qualifier](../../../runtime_2/qualification/filesystem_read/check.py)
includes this check.

## Remaining Wide selection

At the original five-module checkpoint, an additional consumer selected all five available public modules
with their existing publishers, including `--activate` for UTC,
clock, PHP date and process. It composed the fields split, filesystem
checked read, JSON string encoding, UTC formatting, PHP date and
current RSS in the same debug and release consumer. The separate numeric fixture
used the stock declaration grant. The twelve-module request failed at `regex` at that checkpoint,
and the seven then-absent aliases were each rejected individually. The launcher also denied calls to
`fs_file_stamp`, `copy`, `touch`, `dt_parse`, `dt_format_now`, `strtotime`,
`json_decode`, `json_parse`, `process_start` and `shell_exec` with their
respective modules selected.

| Preview module | Available in the stage | Remaining published API |
| --- | --- | --- |
| `numeric` | Stock declaration grant, narrow arithmetic and full-width `uint64` storage, copies, generic delivery and insertion-ordered keys. Binary64 power preserves integral exponent parity and uses the qualified system math library when emitted code requires it. | Replay the full preview numeric operation matrix at the frozen candidate. |
| `filesystem` | File stamps, byte I/O, lexical paths, predicates, mutations, metadata, realpath, scan, snapshot, reservation, read-only file pins and advisory file locks. | Replay the full published filesystem matrix at the frozen candidate. |
| `datetime` | UTC and common local parse, UTC and local format, current local format, clocks, sleep, PHP `date`, `time`, `microtime`, and `strtotime` through its separately installed extension | Replay the complete datetime selection on the frozen candidate. Alpha retains the approved catchable `dt_format_now` errors. |
| `json` | PHP `json_encode` for exact scalar and nullable scalar inputs and field-derived records with inherited fields, vectors and shared owners. The installed companions expose document parsing, the checked node API and all fourteen standalone pull reader methods through normal JSON selection. Generated checked text and started-cursor decoding support nested inline data structs and vectors of those structs with text, Boolean and signed int64 leaves. Recursive data classes, inherited inputs, and shared or inline child fields with authored cleanup also decode. The opt-in v4 SDK installs checked `json_decode`, `json_decode_mixed`, and `json_decode_as<Record>` for managed text, bool and signed int64 fields with defaults, and nominal `vector<int>` and `vector<string>` fields. It also installs compact boxed `json_encode` for the reachable v4 shapes. The packed publication adds the General pretty writer for `mixed`, including checked UTF-8 and shortest binary64 output. Opt-in v5 preserves array shape through removal and adds cardinality and presence operations. | The unchanged JSON composite passes installed Debug and Release. Default boxed profile qualification and the remaining boxed and structural codec surface stay open. Focused installed checks cover recursive inline authored cleanup and both class-owned and inline-root vectors of authored rows. |
| `process` | PHP `memory_get_usage`, `memory_get_peak_usage` and `shell_exec`, plus the managed child start, poll, wait, stop, result and close roles, plus the persistent process channel and all four function-fragment APIs under the installed process selection. | Replay the published process matrix at the frozen candidate. |
| `regex` | Explicit selection installs `regex_test`, `regex_find_span` and both arities of `regex_match`, `regex_match_named`, `regex_match_all`, `regex_match_all_named` and `regex_match_all_pattern_order` through the PCRE2-8 archive. Status-only PHP `preg_match` and `preg_match_all` are installed. The opt-in boxed SDK adds writable `mixed` capture output to both. PHP `preg_match` supports numbered vector and named hash outputs with plain text, nullable text, offset and nullable-offset cells. PHP `preg_match_all` supports plain text, nullable text, offset and nullable-offset outputs in numbered and named set and pattern order modes. The typed fixed-order helpers select the published set or pattern order. General and PHP quote, JIT capability and plain split are installed. General Unicode 14.0.0 grapheme count and slice are installed through the pinned pattern. PHP also installs `preg_split_offsets`. General packed grep and filter, PHP indexed grep and PHP typed vector and keyed filter, nullable scalar filter, General scalar replace and PHP typed replacements, including ordered rule collections, are installed. Single-pattern General and PHP replacement callbacks with numbered string rows and PHP callbacks with plain named rows nullable numbered and named rows, and numbered and named offset and nullable-offset rows are installed. Typed ordered callback patterns cover vector and keyed patterns and the four typed subject forms. PHP installs typed callback tables across all eight capture row signatures and four subject forms. Typed callbacks can snapshot integer, Boolean and text captures by value through inline forms, owned locals and same-program returns. Nullable class and interface owners and polymorphic views also work through a detached ordinary library. | All four modes of the unchanged composite pass in installed Debug and Release on the packed SDK. Replay the published matrix at the frozen candidate. |
| `io` | Normal `runtime::io` installs open, close, byte and line reads, byte writes, position lookup, flush, EOF and error state, plus seek and rewind, with their published PHP aliases where applicable, plus all five `fputcsv` arities and borrowed standard stream wrappers. Unix listener and connection endpoints are installed on Linux. | Use the qualified republication path for legacy echo archives distributed outside the checkout. Replay the full published I/O matrix at the frozen candidate. |
| `curl` | Explicit installed lifecycle, typed string, integer and Boolean options, plus the PHP and general header-list option, shared diagnostics and general `curl_request_exec` with an owned readonly response. General `curl_request_reset` and PHP `curl_reset` share reset behavior. PHP also installs `curl_exec` and `curl_strerror`. Materialized v5 adds the general and PHP information roles. The explicit packed-history ABI adds PHP mixed options. | Default boxed profile qualification and frozen replay. |
| `mysqli` | The opt-in Connector/C publisher installs typed connection construction, aliases and diagnostics, charset selection, buffered query results and row counts, begin, commit, rollback and readonly transaction status, plus prepared statement creation, zero-argument execute, diagnostics, close and detached prepared `get_result`, plus prepared and direct typed streaming cursors with shared layout and getters. PHP `bind_param` supports confined integer, floating-point, and string slots. PHP `execute_id_slice` accepts a named integer vector and the published scalar tail. Typed batch columns, scalar row execution and bulk execution are installed. The opt-in boxed SDK adds packed and associative row fetch, retained `mixed` parameters and direct execution with packed `dynamic` arguments, and boxed prepared streaming cursors. | Default boxed profile qualification and frozen replay. The ordinary opt-in SDK passes the focused packed and associative fetch, retained bind, direct execute and streaming witnesses. |
| `ui` | The opt-in GTK 3 publisher installs all twelve application, window and event roles. Installed Debug and Release checks qualify managed final release of app, window and event on the owner thread and termination on a worker. | Replay the published desktop path at the frozen candidate. |
| `webview` | The opt-in desktop publisher installs the twelve Webview roles together with UI under one archive. The ready event retains its view before first poll. Focused installed Debug and Release checks cover ready-event delivery and close under allocation failure. | Replay the frozen desktop matrix. |
| `fcgi` | The opt-in Linux publisher installs all seven listener, exchange, request and response roles. | Replay the complete FastCGI matrix at the frozen candidate. Fixed and syscall-specific diagnostics passed focused checks. |

The [preview module qualification](llvm_module_profiles.md) records
the corresponding preview scope. The focused WSL replay leaves the
full Wide and language-flavor matrices to the release qualification.

## Legacy echo archive republication

The [focused qualifier](../../../runtime_2/qualification/io_stdout/republication.py)
uses stock producer SDKs from `6fdf67ca5` and `9784ba83f` with I/O installed.
Prepare them with `runtime_2/stage.sh`, run their compiler metadata and text
publishers, and then run `publish_io.php` in each stage. The third input is
a packed-history SDK built from the current source with `stage.sh --boxed-sdk`
for the incompatible value-ABI control.

The pre-dispatch and current stock SDKs share the same canonical value ABI.
Both accepted the genuine old detached archive. On a pipe the old archive
emitted `archive:\0-42true:first:last` when the caller first wrote `first:`
through the buffered stream. Building the same declaration and source with
the current installed `scpp build LIBRARY_SOURCE` produced a detached
archive with `archive-stdout-v1` and imports of `r2.stdout.bytes` and
`r2.stdout.word`. Core and I/O consumers printed
`first:archive:\0-42true:last` in Debug and Release. The detached relay
selected the same leaf generation. A forced short write ran both finalizers
before reporting `echo: stdout write failed`.

| Component | Publication | Producer archive SHA-256 |
| --- | --- | --- |
| Legacy echo producer | `d38c6702a16ea5f3a7f21ea670bb1f8adf6fe94c9da8df5046f1513b6edbcda1` | `09c22f077c7a849d0cde4b7f3e18d91a9e92aea73563ccb2634aa0ba39ec7b95` |
| Republished echo producer | `08209b5aa1729f7dc74746fe0d676bba455829c05eb38a5f6faaa30a518d2e09` | `a10e21a62d96878784cbb659b609f42eb0293bfedc116f186203b7d417c86fe5` |
| Republished relay | `8c8d6e79a2fdc05631bb4b7d0fa46a453913a23a315f7d4224c211353b5ec5f9` | `686f9f783396ab2fb3557b5e49ea808c0ef983bac9264d707f772337ad08a70d` |
| Current stock I/O | `41780f95c8b8380f09916536f8647129e54be0b13c1c090280f96e1714033f3d` | `e7d151683646c780f5765ace78f24cad538bd362018a748a3946d8f36725c7d3` |

The installed launcher rejected a genuine packed-history archive under the
stock value ABI, a conflicting legacy generation alongside the new relay,
and corrupted archive bytes. Restoring the exact selection and artifact
recovered the warm builds. The steady link set used the selected archives
and libc.

The checkout carries the producers as source. Deploying external legacy
archives still requires rebuilding their authored sources and every relay
that pins them, then distributing the generated interface, archive files
and selection manifest together. The full frozen I/O matrix remains a
separate release gate.

## All twelve module selections

After `04cba6c4d`, the staged publishers accepted the exact category11
module list. The [Wide selection witness](../../../runtime_2/qualification/wide_selection/module.json)
compiled and ran through the installed launcher in Debug and Release.
It applied ordered typed regex rules and received a Webview ready event
in one application. Both link manifests contained eleven archive inputs
and no native application, helper, binding or fallback inputs. Xvfb
reported that DRI3 acceleration was unavailable. The application returned
the expected output in both modes.

This smoke run checks the published catalog and exercises desktop and regex
composition. The complete operation, flavor, sanitizer and rollback
matrices still need the frozen candidate.
