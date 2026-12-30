# Runtime 2 captured word and suspended local cleanup

Doc Status: planning

Product commit `3be55b2b629678f37e13263b2d0e02c63d575fee` qualifies
`local_cleanup(int)` from the unchanged H03 generator fixture. The
producer-keyed frame is 24 bytes aligned to 8. The active and resume
indexes keep their existing prefix. The captured limit is at byte 8
and the suspended mutable local is at byte 16. The inner finalizer
borrows both slots. Its own guard and nested finally stay inside the
ordinary synchronous helper. The outer finalizer reads the updated
word from the same frame and sees `L2` after the inner helper prints
`ND`.

The complete original `generator_finally` fixture passed installed
Debug and Release. Default output matched the preview oracle,
including repeat and re-entry `1DF12XDF23DF39O1DF1O` and the local
helper result `5NDL2`. Checked byte conversion exited 1 with stdout
`G` and stderr `integer_cast_out_of_range`. Ordinary fatal
abandonment exited 1 after stdout `TU` and with empty stderr. The
preview's custom `std::terminate` observer reports exit 86 while
observing the same two finalizers. The existing H03 default and
checked-byte oracles were reused as written.

The separate local controls cover unstarted disposal, caller
rebinding, resume and exhaustion at limits 0, 1, and 4, and consumer
exception unwinding. The instrumented word-only runs acquired no
storage blocks. The consumer exception path acquired and released
one 96-byte error allocation. The one-text and nested-text
regressions continued to pass. Ordinary products used an audited
LLVM inventory and dynamically linked only libc.

[Installed qualifier](/tmp/scpp-r2-h03-local-cleanup.h95OtdNv/final-control.log) ·
[Counted ownership checks](/tmp/scpp-r2-h03-local-cleanup.h95OtdNv/ownership.log) ·
[Preview cleanup contract](../compiler_capabilities/horizontal/generator_finally.md)
