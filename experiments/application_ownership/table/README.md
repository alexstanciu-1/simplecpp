# Application ownership control block qualification

Run `python3 -B experiments/application_ownership/table/run_table.py /path/to/previous-checkout` from the production checkout on dev002. Both checkouts need their generated compiler and runtime headers. The previous checkout must use the two-callback block (for example 3b04bd902). The three binaries use that implementation, the production lifecycle table, and libc++ make_shared respectively.

The qualification includes ASan and UBSan for a nested owner, retained weak observers, matching table addresses by model, distinct tables for different types and a user-defined constructor. A second native fixture adds extended alignment to the emitted leaf payload to exercise the generated aligned allocation and deallocation pair.

The heap probe preallocates handle arrays, creates 131,072 models, counts requested bytes and reads glibc mallinfo2 before releasing any handles, after dropping the last strong handles, and after dropping the last weak handles. It checks every allocation is freed at the last weak release. Values are deltas above the handle-array baseline. The static per-model table uses two native pointers. Timing uses a separate executable without allocation instrumentation. Clang 18, libc++, -O2 and mold were used on dev002, pinned to CPU 6.

| Payload | Request per previous / production / libc++ object | Live heap previous / production / libc++ |
|---|---|---|
| 8 bytes | 32 / 24 / 32 bytes | 6 / 4 / 6 MiB |
| 16 bytes | 40 / 32 / 40 bytes | 6 / 6 / 6 MiB |
| 64 bytes | 88 / 80 / 88 bytes | 12 / 12 / 12 MiB |

For the 8-byte payload, previous / production / libc++ took 1.30 / 1.15 / 15.17 ns for last strong release with an observer, 6.16 / 6.13 / 8.88 ns for the last weak release, and 7.05 / 7.05 / 9.29 ns for last strong release without observers. C++ library handles support concurrent ownership through distinct handles. Simple C++ application ownership is thread-confined.

[Raw dev002 samples](production.jsonl) include total requested bytes, live/expired/released heap deltas and 11 interleaved timing samples after a warmup. Timing columns in ns/object are construction, last strong with an observer, last weak, last strong alone, copy/release, live lock, expired lock and dereference. The first four include sequential array traversal. Payload fields are integers. The teardown costs of an application's own destructors are additional.
