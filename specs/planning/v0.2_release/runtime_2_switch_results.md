# Runtime 2 switch rehearsal

Doc Status: planning

[Plan](runtime_2_switch_preparation.md) · [Qualification tools](../../../runtime_2/qualification/README.md) · [R2-15](runtime_2_r215_results.md)

## R2-16 · frozen baseline

The isolated implementation branch starts at e0cb73aca, with the same compiler and runtime as 0e5033cc9. Existing checkout edits are outside the comparison. The [inventory scanner](../../../runtime_2/qualification/inventory.py) finds all 519 previous rows and five additions, including three binary64 arithmetic instructions, string truth and a text drop selector. The 524 rows include 406 enum members, 69 lowered operation declarations and 49 historical dispatch markers. Explicit references in LLVM 2 include 30 of 150 scalar opcodes and 34 of 69 operation names. References can be negative guards. Indirect routing also exists. The target advertises 26 services.

The frozen input has 127 cases including the 29 existing capability programs in their original manifests, the release arity client and 97 focused cases. The matrix SHA-256 is `03c0e158bd120cf4b24614f39d175d2f9e5ee33a897a27696089af0546569ca2`. Two intentional diagnostics have separate outcomes. Full runs are reserved for dev002. Small local controls passed for all four source flavors calling across units, disabled width rejection and a protected cleanup. A byte field exposed a missing layout. A release fixture requiring the numeric module stopped at dependency discovery. Wider width fixtures request that module explicitly. Do not silently enable it for other callers.
