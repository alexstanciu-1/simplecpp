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
