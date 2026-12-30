# R2-15 · Ordered map syntax and composition

Doc Status: planning

[Audit](runtime_2_r215_audit.md) · [Contract](../../hash_slice.md#runtime-2-source-operations) · [Provider](../../../runtime_2/collections/hash.phs) · [Grouped checks](../../../runtime_2/hash_checks.py)

## Decisions and checkpoints

1. Preparation resolves the private append operation from the installed provider, checks its origin and exact signature and watches its declaration. Lowering passes the selected key buffer through an ordinary call after the RHS succeeds. The authored scan starts at zero, reuses a removed maximum and rejects overflow before insertion. The reference SDK keeps its native call. Regenerate the private package after the target failure catalog changes.
2. **Checkpoint one passed on WSL.** The place group made 13 build requests including 10 executions and three expected rejections. Checked dense positions now fail with hash_missing_key. Covered lazy insertion, nested writes, RHS removal, overflow, duplicate literal effects and rejection of direct calls to the helper. Editing the provider without changing file size or timestamp exposed stale LLVM reuse. The input digest now includes source contents across loaded modules. Renaming the helper fails preparation. Restoring it produces byte-identical LLVM units to a clean build.
3. **Checkpoint two passed on WSL.** The traversal group made seven requests including four executions and three expected structural rejections. Verified break, continue, failure, a bounded read walk, mutable string entries and independent nested copies. Injecting allocation failure at positions 8 through 19 during vector append of a map with heap strings left destination count zero and source count one. The successful control produced two counts of one.
4. Immediate PHP coalescing for non-absent entries uses the existing prepared position and value_at operations. The missing edge evaluates the fallback lazily. The hit delivers into scalar, string or record storage. Tests include zero, false, empty text, float, side effects, a trivial record and replacing a managed vector followed by clearing both source owners. A mismatched fallback fails preparation.

The compiler selects the provider call and uses the ordinary checked slot operation.

```php
$ordered[0] = $this->emit_bound_call($scan, $this->published_direct_signature($scan), null, null, null, null, [$keys]);
'buffer_map' => 'hash_missing_key',
```

## Boundaries

The collections package remains opt-in. The append helper is a single ordinary function emitted with the provider even in units that never append. It is counted separately from generic implementations. Append scans the live keys and repeated append can be quadratic. Existing heap string snapshots and linear dense erase remain optimization work. Indexed unset, general exception construction, wider type publication and escaping optional representations remain outside this qualification.

## Integrated evidence

On dev002 an isolated R2-14 installation plus the scoped changes passed 319 builds, 264 runner executions, 42 expected rejections and the dependency audit of 624 object/archive paths. 183 distinct checked executables were produced. ASan instruments LLVM with leak detection. Linking the UBSan runtime does not provide complete undefined behavior instrumentation. The ordinary programs required only libc. The additional hit_copy case ran separately on dev002 with the same sanitizer runner before inclusion. Failing acquisition three during a heap-string hit reported allocation_failed, observed one live entry in finally and never printed the fallback marker.

| Fixture | Owned shared bodies | Optimizer copies | Concrete generic fallbacks |
|---|---:|---:|---:|
| Six combinations from R2-14 | 14 | 7 | 0 |
| Nested writes | 13 | 3 | 0 |
| Writable walk | 11 | 3 | 0 |
| Recursive forwarding | 12 | 3 | 0 |
| Nested rollback | 11 | 4 | 0 |
| Scalar coalescing | 9 | 1 | 0 |
| Managed coalescing | 14 | 6 | 0 |

Counts exclude the private ordinal function, application functions and physical helpers. The eight scalar and six storage coalesces emitted one position call site and one conditional value_at call site each. The key and fallback side effects check dynamic execution separately.

## Measurements

Used the [R2-14 protocol](runtime_2_r214_results.md#measurements) on dev002 CPU 11. Clang 18.1.3 at -O1, direct LLVM, one build at a time, system linker, no C++ frontend, PCH, debug, LTO or runtime archive. One warmup and eleven alternating rounds with output assertions. Medians include startup, table construction and teardown. Prior measurements are historical controls. Small timing differences do not establish an improvement.

| Operation | R2-14 ns/op | R2-15 ns/op | malloc per process |
|---|---:|---:|---:|
| Reserved insert | 91.38 | 91.47 | 4 |
| Growing insert | 151.53 | 141.91 | 52 |
| Integer hit | 28.78 | 27.69 | 4 |
| Integer miss | 20.76 | 19.40 | 4 |
| Replacement | 28.00 | 27.76 | 4 |
| Short text hit | 61.08 | 59.53 | 4 |
| Heap text hit | 103.43 | 103.14 | 300,008 |
| Erase and reinsert | 53,232.29 | 50,878.01 | 4 |

All eight allocation counts were unchanged. Raw IR increased by 5,248 bytes and binaries by 48–56 bytes on those controls. Warm builds reused all objects and skipped linking. In a separate paired run, replace the hit expression of [measure_hash.py](../../../runtime_2/measure_hash.py) with each expression below over the same 4,096 entries and 262,144 reads. Use key i & 4095 for hits and add 4096 for misses. Cold build phase times are milliseconds. Objects include LLVM optimization and code generation.

| Read | ns/op | IR / binary bytes | Qualification | Objects | Link + publish | Native | Overall cold / warm |
|---|---:|---:|---:|---:|---:|---:|---:|
| at(key) | 27.43 | 92517 / 21368 | 187.7 | 112.2 | 27.3 | 328.2 | 479.3 / 236.9 |
| [key] | 28.22 | 92517 / 21368 | 188.0 | 112.4 | 27.4 | 328.7 | 480.0 / 238.0 |
| [key] ?? 9 hit | 25.72 | 98432 / 21440 | 182.6 | 116.6 | 27.0 | 327.2 | 479.0 / 241.8 |
| [key] ?? 9 miss | 19.96 | 98464 / 21440 | 189.1 | 115.0 | 26.7 | 331.8 | 485.4 / 240.2 |
