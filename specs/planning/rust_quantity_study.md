# Rust study · invoice quantity changes

Doc Status: planning

## What we measured

The [Clang study](clang_quantity_study.md) supplies the pattern names and [byte oracle](../../tests/on_demand/clang_lowering/expected.txt). Rust implements the seven invoice cases with a Vec of owned items and an explicit clone. The separate owner tests exercise selection and empty-owner handling. The invoice parameter itself is an exclusive borrow, a stronger guarantee than a Simple C++ by-value invoice owner. This is a port of the cases. The real Simple C++ source check remains in [stage.py](../../tests/on_demand/clang_lowering/stage.py). See the [joint findings](quantity_lowering_synthesis.md) for proposed experiments.

On dev002, Rust 1.80.1, commit 3f5fd8dd41153bc5fdca9427e9e05be2c767ba23, LLVM 18.1.7, target x86_64-unknown-linux-gnu. Clang used Ubuntu LLVM 18.1.3. Both use optimization level 2 without LTO. The Rust study uses one codegen unit per crate, edition 2021, panic=unwind, and the standard library. The release compiler and standard library component archives came from static.rust-lang.org, verified against the published SHA-256 files in an isolated SDK.

| Component archive for 1.80.1, x86_64-unknown-linux-gnu | SHA-256 |
| --- | --- |
| rustc | 0367f069b49560af5c61810530d4721ad13eecfcb48952e67a2c32be903d5043 |
| rust-std | b793405538d8b6ec1632779efa8835b07b8987db2008c5c9c809bc4b17dcb121 |

Run from the checkout with Python 3, cc, opt-18 and that rustc. Use a new output directory. The inspector can also read the archived evidence offline.

```sh
study=tests/on_demand/rust_lowering
python3 -B "$study/inspect_ir.py"
python3 -B "$study/run.py" /tmp/quantity-rust --rustc /path/to/sdk/bin/rustc
python3 -B "$study/inspect_ir.py" /tmp/quantity-rust
gzip -dc "$study/evidence/imported.before.mir.gz" | less
gzip -dc "$study/evidence/imported.passes.txt.gz" | less
```

[Runner](../../tests/on_demand/rust_lowering/run.py) · [Sources and hashes, linker inputs, allocation counts and body edits](../../tests/on_demand/rust_lowering/evidence/report.json)

Before adds `-Cno-prepopulate-passes` to the same optimized rustc configuration. This suppresses the usual LLVM pipeline while retaining optimized MIR and codegen decisions. The --emit=mir output is the compiler's textual MIR for the crate, not a chronological dump of every MIR pass. All six pairs of MIR files were byte-identical. A second object-only invocation records LLVM pass changes for dynamic_path. Standard library dependencies remain prebuilt. The counts exclude LLVM intrinsics and indirect sites. [rustc option](https://doc.rust-lang.org/rustc/codegen-options/index.html#no-prepopulate-passes) · [Backend forwarding](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_llvm/src/back/write.rs#L576) · [Pipeline gate](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_llvm/llvm-wrapper/PassWrapper.cpp#L939)

**Verification.** The 12 full IR modules passed opt-18. All eight executions matched the shared oracle with empty stderr and exit 0. The four arrangements were one crate, separate provider crate, separate with a private layout edit, and separate with three published inline bodies, each before and after the default LLVM passes. Additional assertions cover C-compatible transport, in-place edits, unwind cleanup, Arc, and borrow counts. An independent negative test produced E0502. Eight further incremental executions and IR verifications checked one body edit, repeat and fresh equivalence in two modes.

## Scalar promotion and visibility · scalar, dynamic

The first two arrangements use exported non-generic Rust functions. In the third arrangement only pair_step, change_step and checked_quantity exchange their external symbol marker for an inline hint. The observed MIR of dynamic_path contains three calls in the ordinary one-crate and split builds. In the imported case its scopes already identify both swaps as inlined. The remaining checked_quantity call reaches LLVM, which inlines it.

| Arrangement | Before LLVM, slots / calls | After LLVM, slots / calls |
| --- | ---: | ---: |
| One crate | 4 / 3 | 0 / 0 |
| Separate, declarations only | 4 / 3 | 3 / 3 |
| Separate, three bodies published | 3 / 1 | 0 / 0 |

The pass trace for the imported case goes from 3 / 1 to 2 / 1 after SROA, 2 / 0 after inlining and 0 / 0 after the next SROA. The surviving dynamic test is a signed comparison and select. The one-crate and split Clang controls initially had eight slots and reached the same final counts as their Rust counterparts. Counting frontend slots alone would misrank the two.

rustc analyzes which locals need an address and which definitions dominate their uses. Layout permits immediates and scalar pairs. Separately it decides whether a body is available to other crates and whether a particular call should inline. For Simple C++, preserve addresses for aliasable storage and treat publishing an imported body as a dependency decision.

[Local analysis](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/analyze.rs#L16) · [Dominance](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/analyze.rs#L207) · [Codegen uses the classification](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/mod.rs#L222) · [External symbol boundary](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/cross_crate_inline.rs#L18) · [Inline hint](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/cross_crate_inline.rs#L50) · [MIR call-site decision](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/inline.rs#L172)

## Aggregate transport and destination construction · scalar, note, guard

Pair and InvoiceQuantityChange use repr(C) for a fixed field order. We vary the calling convention independently. The native pair arrives as two i64 operands. The C-compatible pair arrives as one LLVM aggregate of two i64 values. Both return a two-value aggregate. The native 24-byte change arrives indirectly without byval and uses a result pointer. The C-compatible change adds byval to the input. These are IR signatures for this target and revision. Machine calling convention compatibility cannot be decided by comparing IR spelling alone.

The one-field Guard with an observable Drop arrives as i64 in the native Rust function. Clang's guard with a nontrivial destructor arrives by invisible reference. Rust moves ownership of the parameter to the callee. make_note receives a 48-byte return destination. The test explicitly clones a note before consuming it and checks that mutation leaves the original first character intact. A Simple C++ lifetime or copy obligation still applies regardless of transport.

[Scalar pairs](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_target/src/abi/call/mod.rs#L588) · [Native argument adjustments and incremental attributes](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_ty_utils/src/abi.rs#L730) · [Small aggregate rule](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_ty_utils/src/abi.rs#L785) · [SysV assignment](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_target/src/abi/call/x86_64.rs#L173) · [sret](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_llvm/src/abi.rs#L424) · [byval](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_llvm/src/abi.rs#L452) · [Return destination](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/block.rs#L1788)

## Checked field access and value copies · invoice, empty

The row checks preserve the index and replacement rules, expected quantity, price and 80-byte description. The optimized clone version has a String clone site and two deallocation sites on alternative paths. The in-place control has zero named non-intrinsic calls. It borrows the element after checking the row. Both agree for negative and past-end indices, invalid replacement, stale expected quantity, success, repeated stale request and empty vector.

A separate [allocator probe](../../tests/on_demand/rust_lowering/allocations.rs) counts global allocator requests during one call through an opaque function pointer. Setup and printing are outside the count.

| Path | Clone then write back | Borrow and mutate |
| --- | ---: | ---: |
| Negative row | 0 | 0 |
| Stale expected quantity | 1 | 0 |
| Successful update | 1 | 0 |

The stale check happens after cloning. Exclusive access, absence of custom copy/drop effects and stable backing storage make this an informative control. The default Simple C++ checked read produces an independent value. Aliases, intervening calls, allocation failure or observable cleanup may distinguish a rewrite. The Rust counts cannot be transferred to scpp::string.

[Field projection](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/place.rs#L145) · [Checked slice indexing](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/core/src/slice/index.rs#L246) · [String clone](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/alloc/src/string.rs#L2097)

## Statically known cleanup · guard

The Result path writes the local guard ID 2, then by-value parameter 1, then the caller's guard 3. The same order holds on successful return and Err. A separate panic_any/catch_unwind case checks actual unwinding against the same result and trace. The test temporarily silences the default panic hook. MIR for unwind_guard includes normal and cleanup blocks dropping both values. Optimized consume_guard has zero named calls and no landing pad. unwind_guard has a panic invocation and a landing pad. Result propagation and exceptions can agree on output while using different control flow.

For Simple C++, retain the specified point of destruction. Use explicit normal and unwind edges for statically known owners. Partial initialization or a conditional move can require a drop flag. A zero-cost scalar needs neither a destructor nor a frame entry.

[Drop elaboration](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/elaborate_drops.rs#L330) · [Drop terminator](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/block.rs#L499) · [Call terminator](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/block.rs#L819)

## Owner selection before effects · owner

An Option<Rc<Guard>> is cloned before a second operation takes and clears the original. The test checks a successful call, a failure after reset, and an empty owner. Outcomes match Clang's 9, -9, -8 and drop traces 5, 5, 0. The owner failure uses Result here. Actual panic cleanup is exercised separately by guard. The independent borrow control observes one strong owner before and after the call. Replacing that same slot while the borrow is live produces [E0502](../../tests/on_demand/rust_lowering/evidence/invalid_borrow.txt).

In optimized IR, inspect owner_path in caller and arc_path and borrow_owner in provider. Rc uses ordinary count updates. Arc has atomic increments and decrements. These controls establish count mechanisms and lifetime, without a timing comparison. The borrow path is a read without a retain. Our compiler must prove the allocation survives any aliasing write before exploiting this pattern. Rust enforces a stronger source-level constraint.

[Conflict checks](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_borrowck/src/lib.rs#L1031) · [Option::take](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/core/src/option.rs#L1697) · [Rc clone](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/alloc/src/rc.rs#L2227) · [Rc drop](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/alloc/src/rc.rs#L2190) · [Arc clone](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/alloc/src/sync.rs#L2109) · [Arc drop](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/library/alloc/src/sync.rs#L2463)

## Layout containment · opaque

The split caller exchanges an opaque pointer at an extern C boundary. The pointer comes from a static object owned by the matching provider. A test-only linker adapter links twice while rustc's temporary inputs still exist, substituting only the opaque provider object. It verifies the hashes of the other object inputs. Inserting a leading field shifts quantity from offset zero to eight bytes. Both executables read 6, including the version using the original caller object. This demonstrates physical reuse independent of Rust crate metadata. It makes no claim about automatic rustc cache decisions.

The separate [body-edit experiment](../../tests/on_demand/rust_lowering/body_edit.py) enables -Cincremental with one codegen unit. Only checked_quantity changes, rejecting replacements below 9 instead of 1. Each revision invokes rustc for provider and caller, then verifies the caller IR and runs the result. Both scalar calls now reject their replacements. The invoice cases stay valid.

| Caller SHA-256 prefix | Initial | Edit | Repeat | Fresh edit |
| --- | --- | --- | --- | --- |
| External | 31d8553d5d90 | 31d8553d5d90 | 31d8553d5d90 | 31d8553d5d90 |
| Imported | b10507f3cd9e | 64b3a59156b3 | 64b3a59156b3 | 64b3a59156b3 |

Object identity measures output equivalence. It does not establish that rustc skipped compilation. The imported caller embeds the new threshold. This is the dependency our own resident and restarted compiler would need to track when importing a body.

[Field projection](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/place.rs#L145) · [Cross-crate eligibility](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/cross_crate_inline.rs#L18) · [MIR body checks](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_mir_transform/src/inline.rs#L194)
