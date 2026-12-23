# G4.0 — Can Simple C++ implement its runtime algorithms?

Doc Status: planning

Baseline `9877e9743`. [Runner](../../../experiments/runtime_feasibility/README.md) · [PHS](../../../experiments/runtime_feasibility/algorithms.phs) · [Native code](../../../experiments/runtime_feasibility/native.cpp) · [All measured rows](runtime_g40_measurements.csv) · [G4 integration audit](collections_g4_audit.md).

## Scope

Clang 18.1.3, libc++, dev002 CPU 6, -O2 without LTO. Six binaries ran sequentially in rotating order with a warmup round and 12 measured rounds, 3,552 timings. Each timing adapts the loop count to at least 2 ms or the iteration ceiling. A separate binary counts ordinary operator new requests and requested bytes inside one invocation. Input creation is outside timing. Output creation, checksum and cleanup are inside. Checksums matched across all shared rows including alternate scans and splits. They sample results and cannot prove full library semantics.

Production calls the distributed helpers including the native collection types. Manual C++ shares their string owner, uses contiguous std::vector and an unordered frequency table. That table lacks the order guarantee. The authored arms use actual C++ and LLVM application emission paired with the corresponding installed string and collection SDK. Algorithms are ordinary functions in the application unit called from a separate C++ harness. Only the SDK dependencies are installed. The current [ordinary library importer](../../../compiler/types/library.php#L91) requires int64 by-value non-generic signatures. Publishing a real managed split function remains G4 work.

Visible arms expose just the existing checked length and indexed-read definitions and their transitive dependencies to the application optimizer using LLVM tools. This experiment requires the SDK build artifacts. It changes neither production flags nor source permissions. The six programs use different libraries and algorithms. Compare visibility within a backend to isolate that effect.

## Results

Median ns per invocation. Lengths are bytes. A counts commas. B splits on a single comma. C constructs 16 fields and joins them. D parses one valid CSV row with embedded commas and doubled quotes. E parses nonnegative decimal up to INT64_MAX. F builds byte frequencies and sums squared counts. The larger scan corpus has a comma every 32 bytes. Other rows cover empty input, embedded NUL, repeated and trailing delimiters and the 22/23 byte boundary where applicable.

| Kind | Bytes | Production | Manual | C++ | LLVM | Visible C++ | Visible LLVM |
|---|---:|---:|---:|---:|---:|---:|---:|
| 1 A | 4096 | 757 | 1121 | 10840 | 17058 | 2719 | 3023 |
| 2 B byte build | 4096 | 6902 | 6606 | 54721 | 63616 | 45079 | 49441 |
| 8 B range | 4096 | same | same | 34073 | 33499 | 29584 | 27326 |
| 3 C | 16 | 681 | 766 | 1246 | 1150 | 1287 | 1093 |
| 3 C | 4096 | 108140 | 78122 | 82170 | 82656 | 82873 | 82558 |
| 4 D | 2303 | 23639 | 20345 | 54380 | 53881 | 49501 | 46340 |
| 5 E | 19 | 21.67 | 15.82 | 37.97 | 51.27 | 18.62 | 20.78 |
| 6 F | 4096 | 47200 | 17290 | 163315 | 182850 | 161772 | 179113 |
| 7 length incl. dispatch | 4096 | 2.43 | 2.42 | 2.64 | 3.97 | 2.43 | 2.63 |
| 9 A cached length | 4096 | same | same | 7184 | 7230 | 2724 | 2720 |

The 4096-byte join was competitive despite more copies. Short joins remain slower. Treat each size separately. C and F include construction costs. B and D use a placeholder followed by byte replacement to grow one byte at a time. The alternate B uses an experiment-only bridge implementing valid checked string_byte_slice ranges. These benchmark bodies do not implement every PHP limit, CSV option, error category or numeric spelling.

| Operation | Production requests / bytes | Manual | Both authored backends |
|---|---:|---:|---:|
| Scan, decimal and length | 0 / 0 | 0 / 0 | 0 / 0 |
| Split 4096 | 135 / 16288 | 137 / 16360 | 520 / 30224 |
| Range split 4096 | same | same | 521 / 552849 |
| Join 4096 | 25 / 259000 | 26 / 193303 | 58 / 325031 |
| CSV 2303 | 9 / 49056 | 11 / 49128 | 10 / 48864 |
| Frequency 4096 | 13 / 1160 | 29 / 1472 | 20 / 2280 |

## Optimized code and next decisions

[Optimized IR and disassembly for the four scan builds](runtime_g40_code.md)

* Both application loops retain calls in optimized IR and assembly. LLVM calls scpp_string_at then scpp_string_size on the back edge. C++ calls sdk_text_read and sdk_text_size. Saving the length helps in this immutable loop. An arbitrary call or alias can change the input, so general hoisting requires an effect proof.
* Visible definitions eliminate both hot calls. The resulting loops still test storage or bounds. The LLVM assembly reads the tag at offset 23, tests its sign and selects the length and bytes. A scalar cmpb/sete remains, while manual C++ uses pcmpeqb/paddq. Prefer a scoped, immutable contiguous byte range with one checked extent and a guaranteed owner lifetime. Keep raw pointers private. Investigate reuse of memchr for searching that range.
* Range split emits a full subject copy before each slice, visible as string construction from p0 in C++ and scpp_string_copy in LLVM. With 129 fields this alone requests 129 × 4097 bytes. Fix argument preparation and delivery before adding another slice primitive. The checksum also uses by-value traversal. Check borrowed reads and fresh slot delivery independently. A safe push-byte operation would remove the placeholder plus indexed write in CSV.
* Frequency counting retains separate position, value_at and put calls. Test the same algorithm with provider visibility and a scoped single-lookup update before proposing a new primitive. Its ordered map and the manual unordered table have different costs.
* The visible text sections grew by 880 bytes for C++ and 1216 for LLVM (GNU size, entire harness). The production archive and SDK pull different dependencies. Whole executable size across them does not isolate code quality.

## Lifetime and emitter policy

Both emitted clients ran the workload corpus under sanitizer builds and each caught 100 injected failures during a second slice with a live first heap field. The next invocation reused the input successfully. The direct IR was explicitly marked for ASan and verified to have report sites. LLVM unwind blocks clean live temporaries and drop the buffer before resume. The first injection using std::runtime_error triggered an allocation/deallocation mismatch in the local libc++ exception string path. A payload-free test exception isolated application unwinding with mismatch reporting still enabled. The native exception mismatch remains unresolved. This check covers neither all native errors nor suspension and aliasing across callbacks.

Prioritize LLVM for new performance work. Keep C++ compiling as the independent lifetime and ABI reference with smoke, exceptional cleanup and cross-provider gates. The LLVM build still links native support and uses C++ exception machinery. No evidence here requires a public inline keyword or a new runtime-specific compiler path.
