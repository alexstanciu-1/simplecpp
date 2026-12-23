# Grouped hash study, round 9

Measurements were collected in an isolated checkout. The reference LLVM object is byte-identical to round 8 combo. Dense order repair and the full cached hash prefilter stay enabled throughout the grouped variants. No monomorphization, edits to emitted IR or link-time optimization. The handwritten C++ arm has the same erased descriptor ABI. Swiss uses typed ordered Abseil, with a second key copy. The original authored controls are the earlier study snapshot.

## Evidence

[Full matched results](pooled.md). Two randomized runs on dev002, CPU 14, one warmup and eleven measured trials each. 27 builds at 256 and 4096 entries, plus nine density builds at 2560, 3072 and 3584 entries. Five profiles, nine workloads, omitting the dense N+1 boundary at non-power-of-two sizes. 77,220 measurements with matching checksums. Units are ns per operation, per growth insertion from empty, per traversal element or per removal and reinsertion pair. The boundary columns time individual insertions after independent setups. Traversal uses a common driver. Vector-shaped values own eight integers through a managed buffer. They cover nested lifetime costs without exercising nested source syntax.

See [the selected implementation](hash.phs), [matched C++](erased.cpp), sizes.csv and code.csv. Each grouped build has one shared position implementation and one shared internal probe across the five profiles.

## Decisions

* ref uses 7-bit fingerprints, packed candidate and empty masks, and a 24/32 growth threshold.
* masks delays testing the empty mask until candidate exhaustion. LLVM compares later but saves and reloads the 32-byte group on the stack. The outer frame increases from 136 to 152 bytes in the measured build. Integer hit/miss at 4096 rose from 9.90/7.29 to 10.29/7.93. Retain packed masks.
* tags uses all 255 nonzero byte values by mapping zero to one. The index size stays unchanged. The integer distribution model in distribution.py reproduces the benchmark key stream and hash. It predicts 266 instead of 506 false candidates across 4096 misses. The observed miss medians fell from 7.29 to 7.06 ns for integer keys and 18.74 to 17.78 ns for string keys with integer values.
* write exposes checked compact-buffer replacement to LLVM. A borrowed eight-byte representation with no copy callback uses a load before the store. Other cases retain the ordinary delivery helper. No hash or nominal type test. The C++ builds in this arm repeat their original algorithms. LLVM integer replacement improved in 18 of 22 trials. Managed replacements show little change.
* low, ref and high use 20, 24 and 28 occupied slots per 32 as growth thresholds. At 4096 all three are at 50% occupancy. At 3584 high uses 128 groups instead of 256. The integer model finds 43 full groups and 1.75 groups per miss. LLVM miss cost rose from 7.07 to 8.91 ns and removal plus reinsertion from 4.57 to 6.39 us. Building from empty fell from 34.68 to 28.37 ns per item. At 3072 low doubles index space for a 0.23 ns miss improvement over ref. Keep 24/32.
* both and dense combine separate masks, wider tags and the LLVM write change with 24/32 and 28/32 respectively. They isolate residual compiler differences from the matched handwritten implementation.

Local checks included overlapping probe chains, wraparound, ordered repair, randomized mutations, injected copy failures, released resources and recovery. See fault.cpp. C++ providers and driver use ASan and UBSan, emitted LLVM uses ASan. Prebuilt support archives are uninstrumented. No allocator fault injection.


## Confirmation and Abseil comparison

[Separate confirmation](confirmation/results.md) ran 13,860 samples on CPU 8. The host was much busier and the controls changed substantially. Do not pool these timings with the first two runs. llvm-pick-avx uses hash.phs with the LLVM write change and 24/32 threshold. The selected variant passed sanitizer checks. Profiles ii, si, is, iv and sv denote integer/integer, string/integer, integer/string, integer/vector-shaped and string/vector-shaped.

Abseil 20250127.1 in bench.cpp stores K and a dense position together, duplicating the key in dense storage. Its integer lookup in swiss/time at 0x14f50 uses an unaligned 16-byte control load, a direct key comparison in a 16-byte slot and a deferred empty test. The grouped erased path uses 32-byte fixed groups, then loads the dense position, full cached hash and key. Typed comparison and layout both differ. A matched erased slot-layout experiment is needed to attribute the performance difference.
