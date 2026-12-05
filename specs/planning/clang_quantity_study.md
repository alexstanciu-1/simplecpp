# Clang study · invoice quantity changes

Doc Status: planning

## Finding

Our direct emitter already uses LLVM. The difference here is what reaches the optimizer. Clang exposes the three quantity fields as ordinary memory with known offsets. Our emitter exposes a call for each field address and frame operations for intermediate results. In the real provider LLVM inlines our locally defined field accessors, then stops at the external runtime helpers. Removing a C++ lambda or an IR stack slot in isolation is a poor cost metric.

The most promising next experiment is **a trivial record in provider-local storage with scalar reads and conditions that stay in SSA**. Compare this with the opaque baseline and with a concrete cross-unit argument. Keep the frame for owning values and difficult unwinding paths. Measure cycles, heap requests, code size and layout-edit rebuilds separately. This study establishes code shapes and semantics. It does not measure a speedup or assign the entire Stage 4 execution gap to this function.

## Setup and reproduction

Ubuntu Clang 18.1.3 (1ubuntu1), x86_64-pc-linux-gnu, libc++ 180100, C++23, -O2, no LTO, dev002. The pinned source below is upstream llvmorg-18.1.3, commit c13b7485b87909fcf739f62cfa382b55407433c0. Ubuntu may carry patches. The installed libc++ shared_ptr.h and vector files matched the upstream bytes by SHA-256. The Stage 4 owner and vector are Simple C++ runtime types. The smaller controls use libc++ to isolate similar decisions without assuming identical representations.

Run from the dev/llvm checkout on dev002 with the configured PHP and libc++ SDK environment. Use new directories for the capture and optional Stage 4 build.

```sh
study=tests/on_demand/clang_lowering
python3 -B "$study/inspect_ir.py"
python3 -B "$study/run.py" /tmp/quantity-control
python3 -B "$study/inspect_ir.py" /tmp/quantity-control
python3 -B "$study/stage.py"
```

To regenerate the full capture, point the runner at an existing Stage 4 execution build or create one.

```sh
python3 -B samples/llvm-package-reservations-3200k/tests/execution.py /tmp/quantity-stage --php php --jobs 8
python3 -B "$study/run.py" /tmp/quantity-full --stage-cpp /tmp/quantity-stage/cpp --stage-ir /tmp/quantity-stage/llvm --public runtime/generated/public
python3 -B "$study/inspect_ir.py" /tmp/quantity-full
gzip -dc "$study/evidence/stage-provider.after.ll.gz" | less
```

The [saved evidence](../../tests/on_demand/clang_lowering/evidence/report.json) includes input hashes, target, signatures, selected static direct call sites and the reused caller hash. Sibling gzip files contain full IR modules, the two generated Stage 4 C++ units and selected pass dumps. Before uses -O2 -Xclang -disable-llvm-passes -S -emit-llvm. After uses -O2 -S -emit-llvm. A separate invocation records changed IR with -mllvm -print-changed=quiet and a function filter, keeping filtered output out of the complete modules. For direct LLVM, before is the emitted module and after is Clang 18 optimizing that IR at -O2. This comparison controls the optimizer and excludes linking-time optimization. [Clang pass gate](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/BackendUtil.cpp#L917) · [Module pipeline](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/BackendUtil.cpp#L1021)

All 14 modules passed opt-18 verification. Nine control executables matched [expected.txt](../../tests/on_demand/clang_lowering/expected.txt) byte for byte with exit 0 and empty stderr. The matrix is unity, split and split with an inserted private field, each compiled normally and from the two IR stages. IR replay uses -O0 for machine-code generation to avoid another -O2 middle-end run. Structural checks are target-specific. The output oracle is portable.

The [Stage 4 check](../../tests/on_demand/clang_lowering/stage.py) reads the real invoice_model.phs and invoice_write.phs and supplies a small third caller. Both backends passed the invoice and empty rows in the same oracle. Inserting a leading scalar before row after an LLVM restart rebuilt only invoice_write and linked once. The following no-op reused all objects and skipped linking. C++ was checked against fresh generation and execution at each revision. Both existing complete Stage 4 booking binaries also printed `1290390000 1 1` followed by a newline.

## Real provider

[Source](../../samples/llvm-package-reservations-3200k/app/invoice_write.phs) · [Model](../../samples/llvm-package-reservations-3200k/app/invoice_model.phs) · [Generated C++](../../tests/on_demand/clang_lowering/evidence/stage-provider.cpp.gz)

The change contains **three** signed 64-bit fields. The invoice owns a vector of items containing a description, quantity and unit price. The provider checks the row and replacement, takes a value copy of the item, tests the expected quantity, then writes back the changed value.

| Function body | IR stack slots before → after | Named non-intrinsic call/invoke sites before → after | Invokes before → after |
| --- | ---: | ---: | ---: |
| Clang, generated provider | 10 → 3 | 14 → 11 | 4 → 3 |
| Direct LLVM, provider body | 0 → 0 | 47 → 47 | 0 → 0 |
| Direct LLVM, outer wrapper | 1 → 1 | 1 → 1 | 0 → 0 |

These are static sites in each definition, including mutually exclusive failure paths. An invoke counts as one site. Indirect calls and the bodies of callees are outside the counts. Equal totals can hide inlining. In particular, the seven local quantity-field getter sites become seven calls to scpp_llvm_record_int. The optimized direct body also has nine marks, eleven releases and three class-owner copies. Its wrapper calls scpp_llvm_call_int, whose C++ frame handles unwind cleanup. Zero IR allocas in that body says little about heap use. [Frame bridge](../../runtime/src/output/string_frame.cpp) · [Record access](../../runtime/src/output/llvm_record.cpp)

Clang's optimized provider takes the owner indirectly and the change byval, aligned to eight bytes. Its caller writes 0, 1 and 2 into argument storage and invokes the provider. In the provider, row comes from the first slot, expected and replacement from constant-index GEPs. Both generated comparison lambdas disappear. Two empty-owner failure sites, an index-failure site and two string-copy sites survive. The write-back pins the receiver and contains reference-count updates. The string destructors appear on normal and exceptional edges. The control using Invoice& and std::vector is deliberately simpler than the generated owner boundary.

## Pattern index for the Rust study

Keep these names and the oracle rows across implementations. Compare observable effects before comparing native instructions. Record Rust compiler revision, target, panic strategy, codegen units, MIR and LLVM stages. Check symbol visibility and cross-unit inlining explicitly. Rust module boundaries alone need not reproduce a C++ translation-unit boundary.

### Scalar promotion and visibility · scalar, dynamic

The caller swaps two fields twice and applies a checked change to a single row. The constant control returns 7. The dynamic control accepts an unknown replacement and exercises both a valid and an invalid value. The saved pass trace gives the following counts for dynamic_path.

| Last pass changing counts | Unity slots / calls | Split caller slots / calls |
| --- | ---: | ---: |
| Clang frontend | 8 / 3 | 8 / 3 |
| First SROA | 4 / 3 | 4 / 3 |
| Inliner | 6 / 0 | — |
| Next SROA | 1 / 0 | — |
| InstCombine | 0 / 0 | — |
| Dead store elimination | — | 3 / 3 |

The inliner temporarily adds slots. Scalar replacement and simplification remove them. Final unity IR for dynamic_path is the following.

```llvm
%3 = icmp slt i64 %1, 1
%4 = select i1 %3, i64 -1, i64 %1
ret i64 %4
```

The split caller retains all three calls, but the three leaf providers have no calls or invokes. Neither optimized scalar path needs a heap allocator. This follows from the visible call graph for this target. For our compiler, start with nonescaping scalar storage with no destructor. Keep an address when another operation can observe or replace the slot. For Rust, compare native functions across a real crate boundary with exported non-generic functions and inspect whether calls remain.

[LLVM early SROA](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/llvm/lib/Passes/PassBuilderPipelines.cpp#L1040) · [SROA promotion](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/llvm/lib/Transforms/Scalar/SROA.cpp#L5302) · [Inliner decision and transformation](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/llvm/lib/Transforms/IPO/Inliner.cpp#L379)

### Aggregate transport and destination construction · scalar, note, guard

The frontend already chooses these signatures before the LLVM passes. Attributes abbreviated below.

```llvm
{ i64, i64 } @pair_step(i64, i64)
void @change_step(ptr sret(%struct.InvoiceQuantityChange), ptr byval(%struct.InvoiceQuantityChange))
i64 @consume_guard(ptr, i1)
```

The 16-byte pair fits two integer classes. The 24-byte triple uses memory on this ABI. The 8-byte Guard has an observable destructor and arrives through an invisible reference. Size alone is insufficient. make_note constructs its 80-byte string into the result destination. Passing the note lvalue to consume_note preserves the caller's first character while the callee edits its own string. A return destination and a by-value copy solve different problems. For our compiler, require exact layout and proven value semantics before using direct transport. Across units, changing an embedded ABI requires invalidation. For Rust, test both native and explicitly C-compatible trivial records, then an owned String with an explicit clone. Keep nontrivial Rust types out of the C ABI.

[Clang X86 aggregate classification](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/Targets/X86.cpp#L2096) · [Post-merge rule](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/Targets/X86.cpp#L1731) · [Return classification](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/Targets/X86.cpp#L2562) · [Indirect argument selection](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/Targets/X86.cpp#L2724) · [Itanium nontrivial records](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/ItaniumCXXABI.cpp#L72) · [sret](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCall.cpp#L2628) · [byval](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCall.cpp#L2733) · [Return emission](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGStmt.cpp#L1305) · [Aggregate destination](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGExprAgg.cpp#L2039)

### Checked field access and value copies · invoice, empty

The seven rows check a negative index, past-end index, invalid replacement, stale expected quantity, success, a repeated stale update and an empty vector. Every populated row checks the quantity, price and 80-byte description. In checked_quantity the optimized IR retains the range and value tests but needs no helper calls. Compare the full provider where copying a string and writing a vector entry may have effects. A proof that a bounds test dominates an access also needs stable storage and size across intervening calls. Removing an item snapshot requires proof that aliasing, destructors and failure paths remain equivalent. For Rust, use an explicit cloned row and write-back first. Treat in-place mutation as a distinct experiment.

[Clang field lvalue](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGExpr.cpp#L4749) · [Aggregate copy](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGExprAgg.cpp#L2102) · [libc++ checked vector access](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/libcxx/include/vector#L1405)

### Statically known cleanup · guard

Guard IDs are 1 for the by-value parameter, 2 for the callee local and 3 for the caller local. Both success and a thrown integer produce 213. The split caller has an invoke and cleanup for the parameter. In the provider the local destructor can reduce to a trace update. Inspect the unwind edges as well as the normal return. Clang records pending cleanup during compilation and emits the corresponding control flow. A runtime implementation of the exception machinery still participates on the throwing path.

For our compiler, first select a scope whose initialized values and exits are statically known. Partial initialization, suspension and a failure during construction require separate evidence. For Rust, use Drop and a Result branch for the baseline. Add a distinct unwind run with panic=unwind and an outer catcher. Record where a by-value parameter is dropped. A returned error and unwinding have different mechanisms.

[Branch through cleanup](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCleanup.cpp#L1098) · [Destructor emission](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGClass.cpp#L2501) · [Invoke creation](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCall.cpp#L5623) · [Landing pad](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGException.cpp#L825)

### Owner selection before effects · owner

The caller explicitly saves an owner before resetting the original slot. The saved owner must survive that reset. A second case throws immediately after reset. A third starts empty. The results are 9, -9 and -8, with destruction traces 5, 5 and 0. The original slot ends empty. The split optimized caller contains a conditional atomic increment before replace_owner, two invokes and decrements on cleanup paths. The move transfers the saved owner to the by-value argument. These atomic operations come from libc++ shared_ptr. The real Simple C++ owner uses its own count operations.

A borrow is eligible only when the selected allocation is independently pinned until the last use. A mutable alias, later argument or callback can invalidate the original slot. For Rust, use Option and an explicit Rc clone, then an Arc clone for the atomic control. Model replacement with take. Compare explicit move and borrow separately.

[Clang argument materialization](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCall.cpp#L4629) · [libc++ copy](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/libcxx/include/__memory/shared_ptr.h#L565) · [Move](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/libcxx/include/__memory/shared_ptr.h#L576) · [Release](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/libcxx/include/__memory/shared_ptr.h#L646)

### Layout containment · opaque

In the split control only the provider sees the complete Hidden layout. Inserting revision before quantity moves the field from offset 0 to 8. The same caller object links against the edited provider and still reads 6. The unity build folds the accessor into the consumer. This is the cost of an opaque boundary in miniature. The stage.py revision shows the corresponding provider-only rebuild on the current direct LLVM backend. A concrete byval consumer embeds the argument size even when it never reads a field.

For our compiler, compare a coarse provider operation with multiple cross-unit getters. A layout edit can reuse a caller if it embeds neither the layout nor a changed calling convention. For Rust, hide the representation behind a pointer in a separately compiled provider, check the old caller hash and compare with a same-unit implementation.

[Clang field address calculation](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGExpr.cpp#L4749) · [X86 argument assignment](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/Targets/X86.cpp#L2887) · [LLVM inlining](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/llvm/lib/Transforms/IPO/Inliner.cpp#L379)
