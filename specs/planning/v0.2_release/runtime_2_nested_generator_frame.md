# Nested Runtime 2 generator frame and cleanup

Doc Status: planning

The qualified H03 slice extends the existing producer-keyed frame with
one int64 capture, one canonical text capture, and at most one suspended
local of each kind. It keeps unkeyed int64 yield delivery and the
[existing protected suspension contract](../../generators_v0_2.md#protected-suspension).
The unchanged `nested(int,string)` fixture uses 72 bytes aligned to 8.

| Byte offset | Prepared slot |
| --- | --- |
| 0, 4 | Existing i32 resume and active-cleanup indexes |
| 8 | i64 capture `mode` |
| 16 | Canonical 24-byte text capture `suffix` |
| 40 | Persistent i64 local `a` |
| 48 | Persistent canonical 24-byte text local `label` |

Common lowering maps captures, word locals and text locals to typed
fields, and publishes cleanup arguments in prepared order. The inner
finalizer writes the same `a` field that the outer finalizer reads.
The active chain at the first yield drains inner guard, inner finally,
outer finally, local text, and outer guard, followed by terminal
capture retirement. Normal drain can stop before the outer region and
continue through `R`. The guards use the existing receiver-free
authored destructor route. The text-local cleanup entry activates
after construction succeeds on first resume.

Ordinary argument staging acquires the named text before opening the
frame. The opener consumes the acquired stage. The previous private
proof copied the staged text a second time. This candidate acquires
four allocations and releases four in the named heap witness, including
two error owners, compared with five acquisitions and releases in
that proof. A failed stage preserves the caller's original suffix and
never enters the producer. A failed heap-local initialization after
open runs the outer guard and caller cleanup. Both finalizers remain
inactive. With both heap values live, finalizer replacement acquires
and releases five allocations, and the caller observes `new`.

Installed Debug and Release match the unchanged nested five-mode
reducer and cover unstarted disposal, once-only cleanup and consuming
moves over a counted-NUL suffix. The original one-capture checker
passes both modes. The instrumented checks include ASan on the
verified LLVM units and counted allocation denial. The ordinary
applications use pinned LLVM link inputs and libc-only dynamic
linkage. The unchanged H03 `generator_finally` now proceeds through
`nested` and `repeat_regions` to `provider.phs:66`, the distinct
`local_cleanup(int)` word-capture plus word-local gate.

[Initial reductions](/tmp/scpp-r2-h03-nested-design.DP8buDFl/reductions.jsonl) ·
[Prior compiled layout proof](/tmp/scpp-r2-nested-cursor.lqjwEft2/evidence.md) ·
[Counted ownership results](/tmp/scpp-r2-h03-nested-design.DP8buDFl/ownership.log) ·
[Installed regression results](/tmp/scpp-r2-h03-nested-design.DP8buDFl/final-control.log)
