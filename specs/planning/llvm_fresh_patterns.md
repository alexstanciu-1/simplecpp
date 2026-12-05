# Fresh LLVM lowering

Doc Status: planning

Date: 2026-12-05

## Selection and ownership

The existing LLVM commands default to llvm_try1. Set SCPP_LLVM_BACKEND=fresh before starting a session to select the new emitter. Set SCPP_LLVM_DUMP_PLAN=1 to print one JSON plan per emitted function to stderr. Cache hits do not create plans. Unknown selectors and unsupported operations fail the build. There is no retry through the other emitter.

[Selection](../../compiler/05_backend/llvm_shared/backend.php) loads the new implementation only when requested, before computing compiler identity. The two backends share prepared source facts, incremental inventory, publication, native workers and the linker. Publication identity includes the backend. Reusing the same output directory across switches requires revalidation. The last good executable survives a rejected build.

## Pattern 1 · scalar promotion and visibility

[Planning](../../compiler/05_backend/llvm/plan.php) distinguishes signed i64 values, comparison predicates and integer addresses. It snapshots a value when the operand is evaluated, keeps reference arguments as addresses and puts lazy operands on separate control-flow edges. Mutable value parameters and locals get entry-block slots with initialization at the original program point. [Emission](../../compiler/05_backend/llvm/module.php) renders the plan without looking at syntax or any foreign body. LLVM promotes eligible slots. Reference inputs make no no-alias promise. The entry wrapper uses the existing checked native exit and exception boundary. There is no runtime value frame.

The first slice covers integer literals, local initialization and assignment, increment and decrement statements, addition, subtraction, multiplication, signed comparisons, lazy conditions, if arms, while, break, continue, integer return and direct synchronous integer calls. Parameters may be by value or writable reference. It does not cover scalar conversions, all numeric types, division, reference returns, records or ownership. The plan has typed operands and named instructions. It is temporary and local to one function.

### Evidence on dev002

[Runnable fixture](../../compiler/tests/llvm_fresh_scalar.py) · [plans, before/after IR and rebuild reports](../../tests/on_demand/llvm_patterns/01_scalars/)

The dynamic fold reads x before bump mutates it, with skipped and terminating iterations and short-circuit calls. Both variants return 12. Counts are static sites within fold, excluding the entry wrapper and callees. Clang 18 at -O2 optimized the saved LLVM IR for inspection. The resident native worker built the programs.

| Definitions visible to fold | Initial allocas | Initial helper calls | Optimized allocas | Optimized helper calls |
|---|---:|---:|---:|---:|
| Same module | 4 | 4 | 0 | 0 |
| Separate modules | 4 | 4 | 1 | 4 |

The remaining slot holds x across foreign reference calls. Loop values become SSA merge values. No foreign implementation is imported. Changing the addition body changes the result to 15 and rebuilds the provider alone. Changing bump from reference to value changes the result to 88 and rebuilds both objects. Restoring identical source after deletion reuses the last successful publication. A no-op does not link.

The extended matrix checks unknown backend rejection, default echo success followed by fresh rejection in the same directory, switching back, overflow outside native int range, aliased writable arguments, recovery and equality with cold IR. PHP exercises the full fold. C++, JavaScript and Python syntax flavors exercise a smaller cross-file edit, deletion and restarted recovery.

```sh
ctest --preset default -R '^compiler_llvm_fresh_scalar$'
SCPP_PATTERN_EVIDENCE=/tmp/fresh-pattern1 ctest --preset default -R '^compiler_llvm_fresh_scalar$' --output-on-failure
```

The extended matrix passed 31 build requests in 7.22 s. The default scalar regression passed in 1.37 s. The dev002 default preset passed 1,203 of 1,212 tests in 96.42 s. The nine failing names match the previous baseline. PHP lint, compiler writing checks and git diff --check passed.

### Source trail

[Joint study](quantity_lowering_synthesis.md) · [Clang notes](clang_quantity_study.md) · [Rust notes](rust_quantity_study.md)

- [Clang function arguments](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/clang/lib/CodeGen/CGCall.cpp#L2628) and [LLVM scalar replacement](https://github.com/llvm/llvm-project/blob/c13b7485b87909fcf739f62cfa382b55407433c0/llvm/lib/Transforms/Scalar/SROA.cpp#L5302)
- [rustc local storage analysis](https://github.com/rust-lang/rust/blob/3f5fd8dd41153bc5fdca9427e9e05be2c767ba23/compiler/rustc_codegen_ssa/src/mir/analyze.rs#L16)

## Pattern 2 and remaining work

2. [Implemented plain integer records and the permanent booking comparison](llvm_booking_patterns.md).
3. Track initialized values and cleanup on normal and exceptional exits.
4. Select and preserve owners before later effects.
5. Check field access and independent value copies.
6. Verify layout containment and rebuilds across restarts.

Each pattern gets standalone tests and inspectable evidence. No application-specific names participate in lowering.
