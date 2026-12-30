# Runtime 2 Release text build regression

Doc Status: planning

The qualified Alpha product `555d1f4a6` compiled the sealed canonical text
provider as a separate LLVM object in each application that used it. In the
earlier matched R2-15 comparison, the heap-vector and long-map regressions
were concentrated in LLVM object compilation. Toolchain qualification and
linking were similar between the two revisions.

Commit `232c17e5f` publishes that provider once at `-O2` when installing a
Core or Wide SDK. Ordinary Release builds verify the provider generation,
target ABI and archive digest, then link the sectioned object from the
archive. The LLVM bundle retains the exact provider IR for instrumented
rebuilds. Debug and SDKs without a Release archive index continue compiling
the provider IR. The existing explicit `-O1` archive selection also remains
available.

## Focused evidence

The dev002 run used two isolated copies of the qualified Core SDK and applied
the compiler changes and archive publication to one copy. Both arms used the
ordinary Release launcher under PHP 8.5 on CPU 8. Each case had one warm-up pair
and nine measured pairs in mixed order, with fresh application directories
and verified output on every build. The percentages are median paired changes.

| Application | Cold build before and after | Paired change | Executable before and after |
| --- | ---: | ---: | ---: |
| Heap-text vector | 1,366.81 ms → 572.70 ms | −57.98% | 103,784 B → 25,240 B |
| Long-text map | 1,430.82 ms → 642.12 ms | −55.28% | 112,736 B → 38,616 B |

Both native link plans went from four compiled objects to three. Local checks
covered Core and Wide installation, ordinary Debug and Release, warm executable
reuse, explicit `-O1` delivery, and rejection of a damaged archive while the
previous executable stayed runnable. The owned text startup witness passed
its sanitizer, failed-entry and allocation-denial cases. Wide selection passed
the original and boxed smoke cases in both profiles. The full Alpha support
matrix and runtime throughput comparison remain to be run for this branch.
