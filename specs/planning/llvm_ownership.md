# Fresh LLVM ownership and cleanup

Doc Status: planning

The language and default backend are unchanged. Select `SCPP_LLVM_BACKEND=fresh` explicitly. Unsupported paths produce diagnostics. [Scalar and record baseline](llvm_structure.md), local checkpoint b194652f4. This increment targets x86-64 Linux with the existing exception runtime.

## Decisions by step

The [Clang study](clang_quantity_study.md) and [Rust study](rust_quantity_study.md) link to pinned source and runnable IR/MIR cases. Use the [pattern index](quantity_lowering_synthesis.md) to compare them. The studies supply examples of lifetime boundaries. Simple C++ preparation determines the conversions and receiver selection.

| Step | Comparison and decision | Evidence |
|---|---|---|
| 0 | Compare scalar, small-record and indirect-result patterns. Keep the existing fresh ABI for trivial values. | Three baseline tests passed. |
| 1 | Clang branches through live cleanups. Rust MIR records initialized drops. C++ uses lexical destruction and try1 has frame marks. Register each live slot after initialization and plan reverse cleanup at scope, return and loop exits. | Loop trace, early return and staged temporary destruction. |
| 2 | Clang guard unwind and Rust panic cleanup preserve the original failure. C++ construction and try1 completion separate the object from its members. Stage arguments first, install empty member slots, then run the constructor. Mark completion only on success. | Pair success PD2D1, partial failure D1 with division_by_zero. |
| 3 | Clang's guard caller owns argument cleanup. Rust can move responsibility into the callee. Use caller-owned writable snapshots for nontrivial values, borrowed slots for references. A successful return transfers an owned result. No cleanup is registered for an unwritten indirect result. | Packet with a shared field, cross-file copy, replacement, return and throw. |
| 4 | Clang saves the selected owner, Rust clones before replacement. C++ retained places and try1 staging protect the same selection. Pin before later effects, check required conversions before later arguments, release the displaced value after publishing the replacement. | Receiver and argument reset, failure after reset, empty selection before effects. |
| 5 | Compare split and single-file optimization as in both studies. Use identical sources across C++, try1 and fresh. Keep allocation counts separate from timing. | Both 30,000-booking variants, seven seeds, body and layout edits, restart and no-op. |
| 6 | Apply the studies’ transfer and lifetime distinctions to the existing C++ and try1 integer/weak operations. Reuse thread-confined application_control. Move clears the original slot. Weak handles keep the control alive and cannot resurrect a destroyed payload. | Cross-file unique<int> transfer and weak<Tag> return, integer and record expiration, checked empty reads. |
| 7 | Compare layout containment in both studies with C++ include dependencies and try1 provider accessors. Embed layouts where allocation, field access or aggregate transport needs them. An opaque forwarding function has no payload offsets. | Leading-field edit preserves relay.o, destructor addition/removal, extended baseline, emit-through-link and default suite. |

## Implementation boundaries

[Lifetime](../../compiler/05_backend/llvm/lifetime.php) tracks normal actions and unwind snapshots. [Calls](../../compiler/05_backend/llvm/calls.php) stages arguments in source order. [Owners](../../compiler/05_backend/llvm/owners.php) and [handles](../../compiler/05_backend/llvm/handles.php) plan ownership operations. The writer shares landing pads for identical live actions. An empty cleanup stack needs no landing pad. [Private runtime](../../runtime/src/output/llvm_fresh.cpp) holds one control and adjacent payload per allocation. The provider callback runs the authored destructor only on completed objects, then releases initialized members in reverse order. The verifier checks private call transport and cleanup slots. The compiler fingerprint includes the selected backend and loaded recipes.

Supported here are direct class methods, int64 and shared-record fields, independent value structs with shared fields, explicit integer-owner moves, weak observation and lock. Inheritance, user destructors on value structs, other primitive widths, arbitrary nested aggregates, catch regions, suspension, cyclic ownership and throwing destructors remain outside this checkpoint. Allocation failure was not injected. The guard studies do not establish performance for larger programs.

## Reproduce on dev002

Use the configured default preset, prebuilt runtime, PHP and Clang 18. Use new output directories.

```sh
cmake --preset default
cmake --build --preset default --target scpp_runtime scpp_llvm_worker -j8
SCPP_BOOKING_MATRIX=1 ctest --preset default -R 'compiler_llvm_(fresh|plan_verifier)' --output-on-failure
ctest --preset default -j24
python3 -B tests/on_demand/llvm_patterns/02_bookings/run.py /tmp/bookings-review --owned
python3 -B tests/on_demand/llvm_patterns/structure/emit_link.py /tmp/emit-review.json 9 --owned
```

The [booking protocol](llvm_booking_patterns.md) describes the shuffled batches, warmup, allocation probe and independent oracle. [Evidence](../../tests/on_demand/llvm_patterns/02_bookings/owned/) includes raw observations and compressed before/after IR. The booking build matrix enables plan dumps. Its individual end-to-end times are diagnostic observations. The separate emission experiment disables dumps and verification.


## Results

Final dev002 medians at -O2 in milliseconds for all 30,000 bookings. All seven seeds matched. The eight fresh input modules were byte-identical between step 5 and the final run.

| Invoice | Units | Fresh | try1 | C++ via Clang |
|---|---|---:|---:|---:|
| Reuse | Split | 0.4568 | 36.2343 | 0.3813 |
| Per cycle | Split | 0.8761 | 37.7414 | 0.6623 |
| Reuse | Single | 0.1606 | 36.4114 | 0.0331 |
| Per cycle | Single | 0.5673 | 37.1938 | 0.0285 |

The split fresh and Clang builds allocate once or 30,000 times respectively by workload, requesting 40 versus 24 bytes per allocation. Try1 makes 1,426,071 or 1,486,069 requests. Single-file Clang eliminates per-cycle invoice allocation. In optimized fresh single-file cycle bookings, one allocation, one retain, three require sites, five drop sites and two landing pads survive. These are static sites on alternative paths. The split reuse caller contains one require and two pads. The opaque helper boundary is a plausible obstacle to optimization. Test visible access and retain operations separately before changing the runtime ABI.

Resident and restarted rate edits recompile rules only. Quote layout edits recompile booking and rules in fresh and Clang, rules only in try1. Each change links once. No-ops compile and link nothing.

Single prepared unit, warm LLVM worker, new Clang process, mold, nine rounds. Milliseconds, independently calculated medians. Other includes file writes, handoff and untraced driver work. LLVM for fresh includes worker dispatch and IR parsing. Clang frontend and backend are trace intervals. Untraced totals are separate runs. PHP peak during emission is about 15.1 MiB of live PHP allocations including prepared state, with both emitters loaded. This excludes native tool memory.

| Invoice | Path | Emit | Clang frontend | LLVM | Link | Other | Total | Untraced total |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| Reuse | Fresh | 0.75 | — | 10.99 | 28.47 | 0.16 | 41.14 | 41.14 |
| Reuse | Clang | 1.19 | 11.24 | 23.32 | 28.29 | 17.49 | 82.66 | 81.51 |
| Cycle | Fresh | 0.78 | — | 15.36 | 31.60 | 0.15 | 44.93 | 44.93 |
| Cycle | Clang | 1.23 | 14.24 | 23.64 | 29.43 | 22.42 | 90.16 | 83.48 |

Default suite passed 1,207 of 1,216. The same nine names failed at baseline — checked_conversion_generation, compiler_launcher_native, hash_provider_exports, runtime_provider_application_cache, runtime_submodule_providers, numeric_contract, generator_parity, runtime_family_contract and scalar_contract. After the final constructor sequencing adjustment all six focused tests passed with the extended matrix, and the complete owned benchmark was repeated. PHP style checks passed.
