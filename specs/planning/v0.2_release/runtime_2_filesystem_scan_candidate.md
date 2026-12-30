# Runtime 2 filesystem scan candidate

Doc Status: planning

The candidate extends the opt-in filesystem publisher from 22 to 24 exports on base `6e40a8b38650316cd87a15b8b39df4f8fd8481e8`. All 22 existing archive function rows compare equal to the prior publisher output. The two source roles are general `fs_scan(path)` and PHP `scandir(path)`. The ordinary archive reuses `ordinary-v2` and the established `result<vector<string>>` and `result_or_false<vector<string>>` carriers. Publishing requires the standalone text and collections inputs and makes filesystem available for explicit selection in the disposable catalog. The repository catalog has no filesystem entry or default grant.

The private host adapter checks the Linux x86-64 glibc declarations and `dirent` layout at publication. It rejects NUL in the input before any open, clears errno before reading each record, bounds the name to the record, and captures owned bytes before the next host read. It closes the acquired directory once before returning to authored code. The authored merge sort compares unsigned bytes by offset and length in the captured frame and makes one final string per name. Exact synthetic dot entries are excluded. The scan route returns an originless root error on open or iteration failure. The PHP route reports the false sentinel and failed extraction preserves the previous destination in both forms.

## Qualification

The public launcher generated both clients with one exact archive input and libc as the only dynamic dependency. The source publisher directory was detached during consumer builds. The checks exercised PHP with and without the general API as appropriate, all supported general spellings, exact arity, absent module and grant, ordinary dependency, private operation denial, warm archive removal and corruption, and success after restoring the original bytes.

The two original preview caller sources matched exit, stdout and host trace in 17 cases each. Coverage includes unsigned order, equal prefixes, real dot-prefixed names, 255-byte names, symlinks, empty directories, NUL rejection before open, failed open, first and partial EIO, and close EIO after actual release. Four synthetic record cases per role exercised reuse of borrowed storage, stale errno, truncated record, NUL beyond the record and an empty name. The exact scan block from the frozen runtime-module fixture produced `|A.txt:z.txt|z.txt`.

One forced allocation failure in each production-linked executable reproduced the native one-close and finally outcomes. The Runtime 2 process exits with `allocation_failed`. The preview exits with `std::bad_alloc`. The diagnostic remains under review. The separate counted probe instruments the actual archive units and generated callers under ASan and UBSan. It denied 15 allocation requests in success and five after a partial read failure for each role. All 40 injections observed one open, one close, a preserved heap-backed prior destination and zero outstanding counted blocks.

The WSL archive identity for this qualification is:

```text
fa3c5505510d702abbc14a0c39d03a808dab435e531f1a83017a6da686a7fda6/
6df8aad61eb8cc0954de9074dbd27ff57052b9451e49211a7a3752f485f75f32.a
```

From the repository root, build a fresh isolated stage and run the focused qualification:

```sh
stage=/absolute/path/to/new/filesystem-stage
work=/absolute/path/to/new/filesystem-check
bash runtime_2/stage.sh "$stage"
php8.5 "$stage/compiler/metadata/publish.php" "$stage/compiler/generated"
php8.5 "$stage/publish_text.php"
python3 runtime_2/qualification/filesystem_scan/check.py "$stage" "$work" --sanitize
```

Use `--native-reference /tmp/scpp-r2-fs-scan.jBCYRKZa` when the WSL preview artifacts from the earlier comparison are available. The fresh target catalog and standalone text publication are required because the target facts are included in the Runtime 2 archive ABI fingerprint.

## Direct owned name consolidation

The scan now copies each bounded `readdir` name into a fresh canonical
string slot before calling `readdir` again. The bridge publishes only fully
constructed slots. On failure it closes the acquired directory and retires
the partial vector before returning the existing error. The authored heapsort
orders unsigned bytes using the canonical readonly comparator and in-place
slot moves. The private projection supplies the checked addresses for the
comparator and swaps the owned slots. Indexed element references are not an
ordinary public operation. The sort makes no extra vector and does not copy
heap filename bytes. The buffer maximum comes from the existing sequence
header layout. The shared counted-byte helper accepts a preallocated view for
the scan loop. Its existing callers emit the same LLVM.

The matched WSL baseline is `561260ef3`. Its filesystem publication is
`2908ced65f02d98cecb00245fc80c1f5461e4d558149e1b8653d2833ee978f59` and
its archive is `e6330d55eb4d08b161ed21c520638e333e97eb5b48e35f4c8e40ad599c4aa36f`.
The candidate publication is
`c6630350ad2011491816f9dd578e445f07998649d4fa7ebaff886cceb772ced9` and
its archive is `b59afbd6ac9522856d0515229d038aeccc93b773ea611e99b5fda7b269038c05`.
All 39 export rows are identical across the two packages. The native fixture
comparison, bounded reused and malformed records, unchanged scan fixture,
archive recovery, and dense 96-entry Release comparison all passed.

The allocation probe observes the scanner export and its callees. It counts
requested payload bytes and excludes consumer output, libc directory storage,
allocator metadata, and the probe's accounting array. Both public result
routes measured the same values. The first count is while the directory is
open. The second is after close and before the export returns.

| Directory | Baseline allocations | Candidate allocations | Baseline peak bytes | Candidate peak bytes |
| --- | ---: | ---: | ---: | ---: |
| Two 51-byte names and one 1-byte name | 3 + 12 | 4 + 0 | 379 | 176 |
| 32 names each of 8, 64 and 192 bytes | 7 + 94 | 71 + 0 | 23,169 | 11,304 |

Canonical name allocations move into the open-directory phase. The candidate
needs no allocation to sort or materialize the completed listing after close.
Each role passed four success allocation denials and six partial-read EIO
allocation denials under ASan and UBSan. Each denial observed one open, one
close, preservation of the prior destination, and zero accounted live bytes
and allocations. LeakSanitizer was disabled for the counted run.

The staged baseline and instrumented executables are under
`/tmp/scpp-r2-scan.RHEOZ0OZ`. Run the check with `--allocation-baseline`
pointing at an independently published baseline SDK to reproduce the counts.

| Counted consumer | Baseline executable SHA-256 | Candidate executable SHA-256 |
| --- | --- | --- |
| `fs_scan`, three entries | `4cf034500a5c7bdc82767e552687a28f09614ac6a37e41144ad30e45ba397391` | `2ddb496506f2cc6d3c3416429f4858aa2facf6bb1c7f2ce11a826ed1a029f63b` |
| `scandir`, three entries | `01e8e1973885ffe045fbde87f72bc3b7f8c3d2cb88cad33270badf781446a0e6` | `e8f0ae0cabcb9c134af2400b72308c34175c7fc9b98f9aa8dcd282104c1793f6` |
| `fs_scan`, 96 entries | `e893e33245ba7bb9df6977800db8abc2a4fb7acaa0bdb82df37718d3fd8c788f` | `90c9c578324d747892c83ee25e56eb272c760cafba4ae7f02630de0769b32a42` |
| `scandir`, 96 entries | `bcb1751338434ae1931ffe35dfdc3bdd289680c0c7db869a4615ab810b3d2339` | `e04570bc2ce4911a30d508e806b9fec9388108bfd7722c44de828ab26fe839f0` |
