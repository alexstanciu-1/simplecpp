# Joint Clang and Rust study · what to expose to LLVM

Doc Status: planning

## Decision for discussion

**Keep the external call boundary stable. Give the provider a concrete internal representation of the values it uses.** Begin with the three integers in InvoiceQuantityChange. Both compilers can optimize ordinary field loads and scalar control flow without whole-program optimization. Our current provider repeatedly asks an external runtime for field addresses and registers temporary results. LLVM cannot simplify those opaque operations as readily.

Keep three separate questions in the compiler's dependency model.

1. Does the object use only a callable symbol and its ABI? A body-only edit can leave the object reusable.
2. Does it embed a layout, an offset or a by-value size? Changes to the embedded facts can invalidate the object.
3. Did it import a body or an inferred property such as freedom from side effects? Revalidate that fact when its provider changes, even if the public signature is identical.

A pointer alone gives no isolation if the caller knows what lives at an offset. Equally, a provider-local concrete structure does not require publishing that layout. When the caller initializes an opaque value, it needs an interface for initialization or a representation-independent construction operation. Converting the current tagged field vector into a private native triple once per call still has a cost. Measure that cost explicitly.

## Evidence and limits

Both studies used dev002, x86-64, optimization level 2 and LTO off. Clang 18.1.3 and Rust 1.80.1 with LLVM 18.1.7 used different language and library contracts. Each study links to exact compiler revisions and points to the function, pass or library operation for each decision. The Clang study also captures the actual Stage 4 caller, provider and direct LLVM IR. Rust is a behavioral port with an exclusive invoice borrow. The shared oracle checks behavior in seven cases. It does not establish interchangeability of the ownership contracts.

[Clang source trails and IR](clang_quantity_study.md) · [Rust source trails and MIR/IR](rust_quantity_study.md) · [Shared oracle](../../tests/on_demand/clang_lowering/expected.txt)

| Dynamic scalar path | Frontend slots / calls | Optimized slots / calls | What the consumer knows |
| --- | ---: | ---: | --- |
| Clang one unit | 8 / 3 | 0 / 0 | All three bodies |
| Rust one crate | 4 / 3 | 0 / 0 | All three bodies |
| Clang separate units | 8 / 3 | 3 / 3 | Signatures |
| Rust separate crates | 4 / 3 | 3 / 3 | Signatures |
| Rust separate with selected inline bodies | 3 / 1 | 0 / 0 | Two swaps inlined in MIR, third helper visible to LLVM |

The final zero-call paths reduce to a compare and select. Counts are IR allocas and static named non-intrinsic sites. Rust's incremental body-edit experiment changed the importing caller's object bytes and preserved the ordinary caller's bytes. For opaque layout edits both studies linked the same caller object against a provider with a field inserted. The real Simple C++ LLVM fixture rebuilt only invoice_write after restart. These are different forms of evidence. Only the last one directly reports our compiler's rebuild decision.

## Six patterns and transfer conditions

| Pattern | Clang | Rust | What Simple C++ needs to prove |
| --- | --- | --- | --- |
| Scalar promotion and visibility | LLVM promotes storage after inlining | rustc also classifies SSA candidates and can publish MIR bodies | A value needs no stable address, observable cleanup or mutable alias. Imported facts become dependencies. |
| Aggregate transport and construction | Two integers split, three use byval and a return destination, nontrivial guard indirect | Native triple indirect without byval, return destination, guard passed as an integer | Separate copy obligations from physical transport. Verify the target ABI at external boundaries. |
| Checked field access and value copies | Actual provider retains string copies and failure checks | Explicit row clone allocates even on stale input. Exclusive in-place control allocates zero. | Preserve checked reads, stale values, intervening effects, allocation failure and write-back semantics. |
| Statically known cleanup | Normal edges and exception landing pads | MIR drops, Result branches and separate unwind edges | Track only initialized values. Destroy each at the correct boundary on every exit. |
| Owner selection before effects | Saved owner survives a later reset and throw | Rc/Arc clone survives reset. A conflicting borrow fails to compile. | Prove a stable pin through the last use. Otherwise retain before the invalidating operation. |
| Layout containment | Opaque provider survives leading-field edit with reused caller | Same reuse, plus a separate body-import invalidation experiment | Track the exact layout, calling convention and body facts embedded in each asset. |

## Ranked experiments

1. **Remove trivial temporary registration inside the quantity provider.** Keep the existing ABI and persistent record representation. Emit integer loads and boolean control flow directly where available. Check the real provider's optimized nine frame marks, eleven releases and seven integer field calls separately. Look for eliminated sites and measure actual allocator requests. Add a reference mutation between reads as a counterexample to hoisting.
2. **Compare three representations of the change.** Measure today's tagged record, provider-private concrete storage and an exposed by-value triple. For the private variant include construction and teardown costs on both sides of the boundary. Insert a leading field, then edit just the provider body. Compare generated IR hashes, rebuilt objects, link count and output resident and after restart. Require fresh-build equivalence.
3. **Test static cleanup for a bounded scope.** Use Guard success, failure and partial construction. Keep the existing fallback for dynamic lifetimes. Measure a separate inline cleanup-list control so storage savings are distinguishable from entirely eliminated registrations.
4. **Test selective body import only where a call is still hot.** Start with a small pure accessor. Persist the imported body and layout fingerprints. Repeat the minimum-quantity edit and verify only actual importing consumers are invalidated. Include a consumer that calls the same public symbol without importing its body.
5. **Treat in-place item updates and unchecked borrows as separate semantic experiments.** Include a saved independent item, owner reset, an effectful callback, failing copy and an observable destructor. Require equivalence before treating either control as a lowering rule.

At each step run the shared cases, then the Stage 4 booking and audit byte checks. Measure optimized code size, allocator requests, startup and repeated work separately. Track cold build, body edit, layout edit and no-op latency. The existing execution gap is workload-wide. The studies establish mechanisms and counterexamples, without predicting a percentage speedup.

[Stage 4 execution harness](../../samples/llvm-package-reservations-3200k/tests/execution.py) · [Full LLVM verification and timing history](llvm_emission_coverage.md)
