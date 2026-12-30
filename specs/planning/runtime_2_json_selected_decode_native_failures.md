# Native selected JSON decode failure channels

Doc Status: planning

The stock generated C++ catalog returns a failed `std::expected<projection, scpp::exception>` for checked syntax and schema errors. Allocation failure escapes as `std::bad_alloc` even when it occurs while building a diagnostic. This is native evidence for the [selected-decode bridge proposal](runtime_2_json_selected_decode_bridge.md) at joined `8aec860e41d25e127831fbdcba6e220f2453936c`.

## Observed behavior

The caller runs `catalog::decode<catalog::selection::use_explicit>(input)`. It moves a completed successful projection into a destination that already holds owned text and a nonempty integer vector. Each checked failure and exception preserved the prior destination, including both counted text values and the integer. Projection and parser allocations were gone by the `std::bad_alloc` catch. Each ordinary checked result retained its message and error owner until retirement, then had zero tracked live allocations. The ordinary checked errors all had empty file and line zero.

| Case | Native observation without injection | Reached allocations denied individually |
| --- | --- | ---: |
| Successful projection with heap text, binary text and growing vectors | Completed projection | 12 |
| Early malformed JSON | `: byte 1 at $: unexpected end of input` | 7 |
| Malformed JSON after projected fields | `: byte 285 at $: unexpected end of input` | 18 |
| Wrong declared type after projected fields | `: byte 280 at $["featured"]["label"]: expected string` | 17 |
| Missing required selected member | `: byte 274 at $: missing required field: later` | 19 |
| Duplicate key in a skipped subtree | `: byte 301 at $["later"][0]["id"]["repeat"]: duplicate object key "repeat"` | 21 |

At Clang 18 `-O1` and `-O2` with libc++, all 94 injected denials per build reached the native caller as `std::bad_alloc`. The success input covers allocations while decoding text and growing projected vectors. Symbolized stacks on the late parse input locate allocation 16 in temporary `read_error` construction, allocation 17 in counted diagnostic text construction, and allocation 18 in `scpp::exception` owner construction. Failure at each of those sites leaves no diagnostic result to publish. The native entry catches only its internal `read_error` and converts it to the returned error owner.

This supports returning bridge status 1 only when a fully owned diagnostic exists and mapping bridge allocation-denial status 2 to native `std::bad_alloc`. The façade must also let its own copy allocation failures propagate as `std::bad_alloc`, releasing any received projection or diagnostic handle first. The proposed bridge and the native copy of a bridge outcome each need their own denial sweeps. This experiment covers the stock `operator new` allocation sites and their retirement. It does not inject C++ exception-runtime emergency storage or arbitrary libc allocations.

## Reproduction pins

The local scratch directory `/tmp/scpp-r2-selector-native-failure.0RCJqnaB` has the copied stock artifacts, `faults.cpp`, `check.py`, and the two symbolized logs `observations.log` and `observations-opt.log`. The archives and generated headers were unmodified. The probe replaces the native C++ allocation functions and observes both C++ delete and libc free, which is used by a libc++ diagnostic allocation. The destination and input are created before arming injection. A warm checked parse runs before counting. The probe disarms on denial before taking a diagnostic backtrace.

| Native artifact | SHA-256 |
| --- | --- |
| Stock generated `catalog.hpp` | `2398b7ee7d17816d838ab53c79d68bb19a98fcd87f7a84b67f9dbd24e5aecc1c` |
| Native `native_models.hpp` | `e082d572ab8b1a2413830e5ef0e5728cdf002f2522daa86d0fa12bf10aa7b809` |
| `libscpp_json.a` | `d8b48ba8f4cc419a7bff98f171827621ee29834b5fbe3da1d1fe54c2de5247b5` |
| `libscpp_runtime.a` | `5097b2a3c73cde12b9dd27b667d74a1f2b9ab81a86260936a5f2522d4b2f7642` |

With `preview` set to the stock preview root and the current directory set to the scratch directory, build and run each probe with the same archives.

```bash
for opt in 1 2; do
    clang++-18 -stdlib=libc++ -std=gnu++23 -O"$opt" -g -no-pie \
        -I"$preview/runtime/generated/public" faults.cpp \
        "$preview/build/clang/libscpp_json.a" \
        "$preview/build/clang/libscpp_runtime.a" -o "faults-O$opt"
    PROBE="$PWD/faults-O$opt" python3 check.py > "observations-O$opt.log"
done
```
