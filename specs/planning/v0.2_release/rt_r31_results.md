# RT-R3.1 — Canonical strings in the isolated SDK

Doc Status: planning

Baseline `b13e7b354`. [Audit and scope](rt_r3_audit.md) · [Contract](../../authored_libraries.md#string-services-in-a-reduced-sdk) · [Timing and allocation data](rt_r31_bench.csv)

## Publication checkpoint

The bootstrap compiler prepares the unchanged private StringStorage with the existing bind_storage verifier. The record owns one buffer<byte,23,64> and occupies 24 bytes aligned to 8, including room for 22 inline content bytes plus a live terminator. Each installed archive defined exactly 20 sdk_text symbols. Both passed the ten authored operations and ten bridges through the installed client before selection. The scalar SDK remains separately selectable. No change to production defaults.

On dev002 an isolated republish of each backend reproduced its pin. Changing the source index error broke the ABI smoke check and changing metadata size to 25 failed binding. Neither failure replaced the selected pin. Restoring inputs recovered both original pins.

## Installed acceptance on dev002

Build the default preset with SCPP_BOOTSTRAP_ONLY=ON and target scpp_bootstrap_strings. Run runtime_next/bootstrap/tests/verify_strings.py with build/clang/bootstrap-sdk and --sanitize. On dev002 set SCPP_TEST_STATIC_LIBCXX=1 for sanitizer relinks. The scpp_bootstrap_strings_verify target runs the ordinary acceptance matrix.

| Provider | Client | Initial ms | No-op ms | Recovery ms | Clean ms | Executable bytes | Linked SDK members |
|---|---|---:|---:|---:|---:|---:|---:|
| C++ | C++ | 932.1 | 101.2 | 486.7 | 920.4 | 50,200 | 3 |
| C++ | LLVM | 378.7 | 237.7 | 323.9 | 395.9 | 50,392 | 5 |
| LLVM | C++ | 917.2 | 95.6 | 483.2 | 936.7 | 84,160 | 6 |
| LLVM | LLVM | 398.4 | 247.3 | 321.0 | 386.0 | 84,376 | 8 |

Single wall-clock observations include compiler startup and client build, excluding SDK publication and sanitizer relinks. Every relocated pairing passed initial output, no-op reuse, failed edits, recovery identical byte for byte to a clean build, tamper rejection for both headers and the archive, and rejection of collections and scalar-only reuse. Link maps included only selected SDK archive members. LLVM clients generated zero application C++ objects. The separate scalar and ownership suite also passed with sanitizers.

The grouped client covers local and field lifetime, assignment, move and reuse, arguments and returns, self append, RHS mutation, concatenation, binary output, byte ordering, narrowing and bounds failures with destructor output. Sanitizer relinks instrumented the emitted clients, generated provider and physical support, using ASan on IR and ASan/UBSan on C++ with leak detection. Both providers passed the existing storage allocation failure and rollback cases.

## Performance and limits

The existing inline_bench.py compared the standalone string publisher and reduced SDK with the same C++ ABI driver on dev002. Nine measured runs per arm after warm-up, median ns per operation. All 80 operation/size allocation counts matched per backend. Constructing 22 bytes took 12.59 ns C++ and 12.96 ns LLVM with zero allocations. At 23 bytes it took 20.89 and 20.61 ns with one allocation. These are isolated provider measurements, not end-to-end application timings.

The C++ benchmark image remained 43,584 bytes. The LLVM image grew from 43,248 to 73,472 bytes despite a smaller archive. It links 33 global scpp_buffer functions versus two in the reference. Review object granularity before optimizing. Native bridges, output, checked conversion, allocation, physical buffer support and unwinding remain. RT-R3.2 should cover descriptor composition, borrowing and fresh ranges before RT-R3.3 builders and scalar text. No broader collection or carrier qualification is implied.
