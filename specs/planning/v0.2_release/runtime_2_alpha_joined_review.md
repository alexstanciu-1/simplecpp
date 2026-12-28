# Runtime 2 Alpha joined review

Doc Status: planning

This review branch starts at coordinator commit `e7f402860`. It brings the
committed worker code into one checkout before Alpha promotion review. The
default compiler and runtime selection on the production branch still requires
its own approval and qualification.

| Area | Joined code | Qualification boundary |
| --- | --- | --- |
| Results and generics | Fixed-prefix derived exceptions through existing result layouts and descriptor-driven Integer forwarding | Cross-unit result identity, cleanup order, final release and installed Integer forwarding have focused gates. All five preview Result dispatch modes now pass through the installed launcher in debug and release. A failed PHP scalar Result Elvis preserves the prior destination and skips the fallback. |
| Collection cursors | Producer-specific typed frames, dense vector snapshots, live vector fields and four-buffer integer hashes | The stable private vector may omit the current-extent check. A mutating or live receiver and every hash cursor keep checked reads and both extent checks. The trusted LP64 integer-pair sparse fixture passed copy, relocation, tombstone reuse and failed checked reads. General sparse admission and source-level sparse cursor iteration remain open. |
| Boxed tables | Private inline scalar and integer-keyed table profiles | Mixed detachment, shared dynamic growth, failed writes, iteration order and retry have focused coverage. The complete preview boxed surface and default publication remain open. |
| Cooperative async | Authored scheduler and direct LLVM 2 frames for words, staged unique results and ordinary failed integer results | All eight unchanged managed modes passed through the ordinary installed launcher in debug and release with explicit private profile selection. The canonical text unit and optional text archive keep independent pins. Public profile activation remains open. |
| R04 | Qualified POSIX host bridge, authored admission and partitioning, scalable worker frames, and authored result delivery | Installed fixed segment batches dispatch through the authored process pool. A three-job batch built by the installed launcher preserves the prior inputs and result on second-thread startup failure, reuses the already started worker on retry, and joins both workers once at shutdown. The injected-failure probe runs the same built executable with a host observer. Runtime-sized fixed-width vector grants now use ordered, checked snapshots with one stable allocation per nonempty repeated entry. Installed runs passed serial, sleep and active waits, zero jobs and snapshot overflow before dispatch. The isolated slab qualification matched 46 native cases and balanced 144 injected allocation failures. General segment providers and the full installed owned-error release proof remain open. |
| R05 launcher | Catalog-independent help and version, with normal compile diagnostics | The relocated launcher reported a missing type registry through the JSON diagnostic and resumed execution after restoring the same registry. Full Core and Wide parity remain open. |
| Text optimization | Opt-in canonical text archive with the IR fallback retained | The dev002 run with base `a6cc51e5f` and archive `76141a0e3` recorded 63 passes, one failed standalone gate and 16 dependent skips. The corrected base `2606b2041` with archive commit `7568c8947` completed 57 gates with status 0 and was still progressing through the sanitizer suite at the latest observation. |

Use the [staging instructions](../../../runtime_2/README.md) to create a fresh
installation. The cooperative and boxed qualification flags select separate
disposable catalogs. The combined branch carries both implementations.

On joined source commit `38b127fd8`, WSL passed the installed async, fixed and runtime-sized worker, scalar Result, and launcher recovery probes. On `1d05c572d`, the installed fixed and slab-based repeated worker batches and trusted sparse checks passed. The full Alpha remains a no-go for promotion.

The remaining review gates include the published core and wide support matrix,
the outstanding R01–R05 and RT1 rows, and dev002 qualification of a fully
composed candidate.
