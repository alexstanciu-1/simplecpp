# C4 — Checked range comparison for buffers

Doc Status: planning

Baseline `cbfad15fb`. Discussion proposal only. The [buffer contract](../../buffer_storage.md) currently supplies range transfer and checked single-slot reads. Element alone promises neither ordering nor comparison. [C3 results](string_c3_results.md) measured equal 4096-byte strings at 2258 / 2707 ns (C++ / LLVM providers) versus 38 ns for the native reference. A difference at the first byte cost 1.54 / 2.20 ns versus 2.86 ns. Measure that tradeoff independently.

## Existing evidence

A local PHS library probe with two const buffer<byte> parameters compared individual reads with spaceship. A second function copied from a const peer into a writable receiver. Both emitted in C++ and LLVM with SCPP_COMPACT_BUFFER=0 and 1. Both LLVM units passed opt-18 verification. C++ used uint8_t slots and LLVM zero-extended i8 in both layouts. The retained transfer called scpp_sequence_copy_from and the compact transfer emitted llvm.memmove. This establishes existing mechanisms only. No C4 implementation or timing is implied.

| Layer | Reuse | Missing or unsafe to reuse as-is |
|---|---|---|
| [Binding](../../../compiler/types/vector.php#L59) | Ordinary intrinsic method lookup, exact peer type, int conversions and reference masks | Both receiver and peer must be readonly (input bits 0 and 2). The default returning-method mask only covers the receiver. |
| [Preparation](../../../compiler/04_analyze/prepare/element_contract.php#L155) | Stable owners, projection and argument checks, [integer facts](../../../compiler/types/definition.php#L1512) | Generic admission currently recognizes transfers by name and otherwise can infer slot/replacement requirements. Classify a read-only range explicitly. Prove ordering separately from physical layout. |
| [Lowering](../../../compiler/05_backend/lowering/element_collections.php#L170) | Evaluate places and converted scalar arguments once in the existing order. Share range operand collection. | Current range instruction mutates a destination and returns void. A comparison needs a scalar result, two borrows and a throwing validation edge. Keep both places visible to use analysis and cleanup. Avoid demanding an unbound layout for a concrete byte buffer in an otherwise generic body. |
| [C++](../../../compiler/05_backend/emit_cpp/sequences.php#L10) | Compact data/live and retained const data()/size(). Existing [failure checks](../../../compiler/05_backend/native/buffer_range.hpp#L30). | No writable cast, private live-count update, ownership transfer or capacity test. Emit a const checked operation with std::memcmp. |
| [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php#L36) | sequence_header, vector_header, buffer_guard, existing unwind actions and signed result normalization | Read both live counts. Use the qualified target's libc memcmp declaration (i32 result and size_t count), no new SDK adapter. Guard zero before data access. Check linkage in isolated bootstrap and ordinary builds. |
| [String](../../../runtime_next/string/src/storage.phs#L79) | Existing logical lengths, comparison role and length tie-break | Replace the scalar prefix loop only. Keep the terminator outside the logical range. Production [view comparison](../../../tools/api_generator/templates/strings/string_compare_views.cpp.tpl) also handles ASCII folding and has a different result-magnitude contract. Leave it alone. |

## Proposed decisions

1. Add one readonly method, `compare_range(int at, const buffer<T>& other, int start, int count):int`. One shared count matches copy_from and compares equal-length regions. Independent lengths would absorb the tie-break but move a caller policy into storage.
2. Return exactly -1, 0 or 1 for lexicographic unsigned byte order. Normalize the sign of memcmp. Equality uses zero. Do not promise its raw difference.
3. Start with proven unsigned eight-bit integer semantics and a dense one-byte unsigned slot. Use existing resolved capabilities and physical evidence. Width alone, trivial relocation, Element, HashKey and generic Integer are insufficient. Signed -1 versus 0 and little-endian 256 versus 1 demonstrate two reversed orders. Managed values, bool, nominal enums and padded records need independent evidence. Reject unsupported calls in preparation even if a particular substitution might work.
4. Support both physical headers, const and writable owners, stable inline fields and same-owner overlapping ranges. No raw view, allocation, pinning, mutation or element copy. No new public generic constraint or descriptor callback.
5. Follow the range evaluation contract. Reobserve both headers after argument effects. Check at and start in [0, live], then count nonnegative and at most both remainders. Avoid offset + count overflow. Report buffer_index_out_of_range using the existing failure path. Do not short-circuit an invalid identical range.
6. Empty valid ranges return zero without pointer arithmetic or a library call. Invalid empty ranges still fail. Only form addresses after validation. Overlap is valid for two reads.
7. Keep this a bounded read with a result in common lowering. Share evaluation and guards with transfer where their semantics match. Do not model a readonly range as a write or let bounds failures be folded away.
8. Keep string logic in PHS. Compare the minimum logical length then use length spaceship on equality. Embedded zero is data. No change to SDK metadata, ABI, buffer headers or production defaults.
9. Defer separate equality-only, literal/span, case folding, SIMD and arbitrary Element comparators. Consider a tiny-prefix strategy only after measurements.
10. Require both backends and layouts, all four SDK pairs, normal and sanitizer runs, recovery, incremental equivalence, allocation and optimized-code evidence before deciding follow-ups.

## Suggested stages

- C4.1 Update contracts first. Qualify semantic and physical eligibility, ordinary binding, readonly aliasing, generic restrictions and negative preparation cases.
- C4.2 Share operand preparation and lowering. Verify invalid indices, negative and extreme counts, spare capacity, both empty cases, same-owner slices, late argument growth/replacement, cleanup and caught failures. Inspect IR for guarded calls and absence of per-element dispatch.
- C4.3 Switch only the private PHS comparison. Differential tests against unsigned scalar ordering for asymmetric lengths, prefixes, embedded zeros, 0x7f/0x80/0xff and a terminator adjacent to the compared range. Keep the effectful comparison snapshot.
- C4.4 Extend [range checks](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/range_check.sh) and [prefix measurements](../../../runtime_next/string/tests/prefix.py). Rotate C3, C4 and native on dev002. Include short sizes, early mismatches, long equal prefixes and unequal lengths. Report distributions, allocations, calls, IR/assembly, compile cost and size. No production switch.
