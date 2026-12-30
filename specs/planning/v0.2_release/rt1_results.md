# RT1 — Authored runtime publication

Doc Status: planning

The [audit](rt1_audit.md) describes the baseline. Compare `256f2c19e` with
`5dc04f659` on dev002. The last commit updates two test drivers only.

## What changed

1. **RT1.1.** Built boot, integer errors, owners and owner access in isolation.
   The four objects used 14 physical headers and linked without authored
   archives or unresolved project imports. The test exercised supplied
   callbacks, release, unwind and failure. This proves the dependency
   direction for those objects only.
2. **RT1.2.** Ordinary libraries and SDK packages share the managed-v1
   signature contract. Preparation supplies names, order, modes and types.
   Validated lowering supplies the transport for synchronous integer inputs,
   borrowed strings and vectors of strings and fresh managed results.
   Checkpoint `c6c8d3d53` passed 24 declaration probes and 20 client runs,
   including source and relocated clients, changes to bodies, labels, types
   and pins, and recovery after failed publication.
3. **RT1.3.** Seven language mappings select eleven authored fixed-arity
   exports. Removed the native join, CSV and three split entry points and
   the handwritten fields publisher. Schema 3 requires the pinned
   runtime-fields package. Schema 2 retains its compatibility path.
   Checkpoint `16e5939c2` passed 452 field cases and their sanitizer replay.
   The four producer/consumer pairs each ran 57 PHP, 28 C++ and 28 JS
   cases. They cover control defaults, byte semantics, limits, effects,
   edited clients and failures. The sanitizer replay uses the documented
   libc++abi allocator mismatch exception for expected error processes.
4. **RT1.4.** Adding an explicit export for `fields\label_at` in join.phs
   alone worked for all four pairs. No compiler edits, private grants or
   alias registrations were needed. Private lookup and unauthorized byte
   access failed. Both producers passed 35 re-pinned package checks each.
   Reproducibility, rotation, partial profiles, failed publication recovery,
   legacy field clients and ordinary managed library delivery were exercised.
   An isolated string publication failure exposed a header dependency.
   The value-error declaration is now scoped to its consumer.

## Integrated gates

Clean dev002 builds passed the default suite at -j24 in both profiles.
Core passed 988/988 in 90.00 s and wide passed 1,058/1,058 in 121.18 s.
R01 provider selection, retained versus fresh IR and restoration passed.
R02 installed applications, projects and libraries passed without C++
emission. Both relocated public workflows passed. Composition and lifetime
coverage includes the managed client, field, query and partial profile
matrices. PHP style passed across 543 files.

The original query replay failed on independent LLVM. Reproduction on the
pre-RT1 SDK confirmed missing boxed http_build_query arities 1–4 and
parse_str(string, mixed_ref). The revised sanitizer replay passed typed
queries and both joins independently and the full boxed comparison with
explicit companion compilation. All four SDK/client pairs passed. Both
module census probes passed. Keep the missing boxed services open.

Three workers owned publication, delivery and runtime migration. The
coordinator reviewed and integrated their changes, resolved interactions
and repeated verification in isolation. Elapsed time was about 25 minutes.
Parallel development let the three parts overlap. No serial control run
was made, so a numerical speedup cannot be inferred.

## Runtime 2 form query follow-up

The packed SDK at `10c8cca8c` rejected ordinary PHP calls to
`parse_str` and `http_build_query`. Its URL primitives already matched
native for a form round trip with spaces, tilde, plus and NUL.

`229b103dc` publishes [the authored form parser](../../../runtime_2/form/parser.phs)
with the existing ordinary archive ABI. In the packed installed SDK, the
PHP alias accepts a writable mixed destination across source units. Debug
and Release match all 21 cases from the existing PHP comparison for key
kind, order, nesting and counted values. Both input-limit witnesses emit
the exact warning and publish the expected prefix. Three invalid integer
key or append cases leave the prior table intact. ASan/UBSan and allocator
counting each covered 67 injected failures per mode with zero outstanding
allocations. The prior table was observed in the caller's `finally` on
63 of those paths per mode. LeakSanitizer was disabled in the sandbox.

`aec090467` publishes the separately pinned query builder. The detached
stock installation passes all 36 typed overload cases. Packed Debug and
Release pass the unchanged 40-case fixture and the additional native
comparison for traversal, argument snapshots, exact precision-14 floats,
warning bytes and failure behavior. The worker's exact-pin warm transition
and missing formatter test retained the prior runnable generation and
recovered after restoring the formatter. The application's manifest
includes each form archive when a prepared call uses it. No C++ source,
native support input, adapter or fallback is needed.

`75d3d83fd` carries both providers through a relocated ordinary library.
The Debug and Release clients reproduce the PHP form round trip after the
authoring source is moved away. Unused providers add no dependency
archives or generation requirements, including transitive pins.

[Form parser qualifier](../../../runtime_2/qualification/form_query/check.py) ·
[Query builder qualifier](../../../runtime_2/qualification/query/check.py)

## Native inventory

Using the tracked-file query in the audit gives 64 cpp, 103 hpp and 47 inc
files. Only runtime_next/string changed, losing fields_bridge.cpp and gaining
sdk_value_error.hpp. The 189 generator templates are tracked separately.

For each installed profile, deduplicate archives by content, count members
with ar and global text definitions by distinct symbol with nm. Intersect
those names with the linked debug executable's definitions. This measures
linked code, including unused functions in selected objects. It does not
count executed calls. The client split "a,b", parsed "c,d" and joined
both with "|" to produce `a|b:c|d`. Both installed LLVM traces had one
IR compilation and zero C++ compilations.

| Metric | Core before | Core after | Wide before | Wide after |
|---|---:|---:|---:|---:|
| SDK pin prefix | 667d9063d7 | d5a9b2adfc | e3a81297b6 | ba35f0c8ac |
| Unique archives | 5 | 6 | 16 | 17 |
| Members | 51 | 56 | 91 | 96 |
| Distinct global text definitions | 2,835 | 2,847 | 5,075 | 5,087 |
| Also defined in client | 1,877 | 2,410 | 1,941 | 2,494 |
| Shared generic symbols | 26 | 26 | 26 | 26 |
| Objects referencing sdk_text functions | 24 | 23 | 38 | 37 |
| Debug executable bytes | 798,448 | 957,616 | 819,744 | 977,384 |

The 23 public collection methods remain shared. Debug executable size rose
19.9% in core and 19.2% in wide. The authored fields objects reference
one service from private_core.o, the generated string_byte_slice wrapper.
That archive member brings hundreds of definitions into the link. Investigate
service granularity and measure release builds before drawing performance
conclusions. The two hash join overloads still use scpp_join_hash. A narrow
native ValueError operation remains. Other SDK facades still consume authored
string services. Platform integration, unwinding, physical primitives and
the [remaining native responsibilities](rt1_audit.md) stay separately tracked.

## Where to run checks

Median wall seconds over three samples, excluding permission review.
WSL reported 12 CPUs and PHP 8.5.7, dev002 32 CPUs and PHP 8.5.12. Both
used Clang 18.1.3. These short probes measure turnaround, not runtime speed.

| Probe | WSL | dev002 within session | dev002 with fresh SSH |
|---|---:|---:|---:|
| PHP entry_binding.php | 0.272 | 0.157 | 0.816 |
| Compile owners.cpp at -O2 to /dev/null | 1.379 | 0.741 | — |

A fresh SSH no-op took 0.655 s. One full sync excluding Git and build
outputs took 3.497 s for 5,009 files and 84,601,911 bytes. A no-change tree
scan took 1.117 s. Sending three changed PHP files took 0.844 s for 8,949
wire bytes. With that sync and a new connection, the PHP check cost about
1.66 s end to end. At the observed speed ratios, batch roughly 3–4 seconds
of local work before paying both costs. Keep focused checks local and run
full suites, matrices and sustained measurements on dev002.
