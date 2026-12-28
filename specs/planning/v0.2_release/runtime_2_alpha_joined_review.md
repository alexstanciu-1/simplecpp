# Runtime 2 Alpha joined review

Doc Status: planning

This review branch starts at coordinator commit `e7f402860`. It brings the
committed worker code into one checkout before Alpha promotion review. The
default compiler and runtime selection on the production branch still requires
its own approval and qualification.

| Area | Joined code | Qualification boundary |
| --- | --- | --- |
| Results and generics | Fixed-prefix derived exceptions through existing result layouts and descriptor-driven Integer forwarding | Cross-unit result identity, cleanup order, final release and installed Integer forwarding have focused gates. |
| Collection cursors | Producer-specific typed frames, dense vector snapshots, live vector fields and four-buffer integer hashes | The stable private vector may omit the current-extent check. A mutating or live receiver and every hash cursor keep checked reads and both extent checks. Sparse physical storage remains open. |
| Boxed tables | Private inline scalar and integer-keyed table profiles | Mixed detachment, shared dynamic growth, failed writes, iteration order and retry have focused coverage. The complete preview boxed surface and default publication remain open. |
| Cooperative async | Authored scheduler and direct LLVM 2 frames for words, staged unique results and ordinary failed integer results | The private profile passes all eight native-matched modes of the unchanged managed fixture and 108 counted acquisition denials. Ordinary launcher activation is a separate checkpoint. |
| R04 | Qualified POSIX host bridge, authored admission and partitioning, scalable worker frames, and authored result delivery | The installed worker probe runs with its pinned archive after source removal. Ordinary parallel lowering and integrated segment handoff remain open. |
| Text optimization | Opt-in canonical text archive with the IR fallback retained | The dev002 run with base `a6cc51e5f` and archive `76141a0e3` recorded 63 passes, one failed standalone gate and 16 dependent skips. The corrected base `2606b2041` is running with archive commit `7568c8947`. |

Use the [staging instructions](../../../runtime_2/README.md) to create a fresh
installation. The cooperative and boxed qualification flags select separate
disposable catalogs. The combined branch carries both implementations.

The remaining review gates include the published core and wide support matrix,
the outstanding R01–R05 and RT1 rows, and dev002 qualification of a fully
composed candidate.
