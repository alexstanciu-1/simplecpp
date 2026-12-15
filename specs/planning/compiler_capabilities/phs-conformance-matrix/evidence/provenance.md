# Comparison provenance

- Git compiler/contract snapshot `1c5df5b6188d508f56d8810b26c5db89fdff7fb6`.
- Isolated temporary snapshot produced with `git archive`. The available qualified runtime build was copied as an input. PHP artifacts regenerated inside that snapshot, and a later `emit-compiler --check` verified all 39 generated artifacts.
- PHP 8.5.7 with `XDEBUG_MODE=off`, Clang 18 and LLVM `opt-18`. Native witnesses use `-O0` and libc++.
- SHA-256 of copied runtime archive `493ad3a3db24e30e1260736fdeb72e27fcfc80df3a27c1ee82a8d48f37d2dc02`.
- SHA-256 of configured runtime publication `043ea85e6c3568cc6b6116a10d043993d4ad64c33976f0481f0f9c2b7925cd8a`.
- SHA-256 of regenerated compiler inventory `8b5db1ba86730bcf4ab3bdb6860e048c819a3210a9cdc09e9e8d3f5b0ff294af`.
- Compiler implementation declaration inventory established at `16f2acb55`. The observed snapshot changes lowering and tests, with no added or removed PHP interface/trait declarations between the two revisions. The crosswalk was generated from the observed snapshot.
- The full local execution matrix was left unrun under the repository's dev002 rule. A read-only SSH probe ended at name resolution with `Could not resolve hostname dev002`. The focused PHP comparisons and grouped native regressions were run locally.
- The focused probe calls the declaration diagnostics checkpoint before body preparation. Stage logs distinguish parsing, symbol publication, preparation, lowering and emission. Emission observations record artifact generation only. The native fixtures additionally execute both backends and verify LLVM IR where their drivers do so.
- The seven native fixture logs are available in this folder. The void/never fixture took 3.30 seconds, then 3.12 seconds on its isolated rerun. No CTest registration or default-suite policy was changed.
