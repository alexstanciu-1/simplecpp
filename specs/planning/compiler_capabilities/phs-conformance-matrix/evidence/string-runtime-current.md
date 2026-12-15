# Current string replay

Doc Status: planning

The [source replay](string-replay-current.tsv) records all 799 executable
string-related cases on dev002 against compiler revision `593dde069`. The selection
uses the original string capability IDs and string-related search terms. The
[runtime comparison](string-runtime-current.tsv) records the exact stdout bytes,
stderr bytes, and process exit status on C++ and LLVM for each native witness.

| Outcome | Cases |
| --- | ---: |
| Rejected at the expected stage | 545 |
| Matched admission and C++/LLVM emission expectations | 234 |
| Matched native runtime expectations on C++ and LLVM | 20 |
| **Total** | **799** |

The [expected results](../string-runtime-expected.tsv) use the current language
contracts. `K13.echo-null` prints `AnullB` under the
[canonical scalar text contract](../../../../compiler_scalars_v0_2.md#canonical-scalar-text-in-v02).
`O06.identity-effects` prints `LR` under the
[eager operand order contract](../../../../expression_evaluation.md#eager-binary-operations).
`CONV.cast.null.string` uses the archived source `$v null = null; echo (string) $v;`
with the current expectation that preparation admits the cast as a string, both
backends emit it, and both executables print `null` and exit successfully.
The archived row retains its pinned preparation rejection.

The runner groups the archived witness bodies into one app per backend and
selects each case in a fresh process. Case-local namespaces isolate helper
names. `B08.entry-early` executes at the application entry to check the process
exit status. The runner verifies every emitted LLVM module before linking.
The full witness run took 3.80 seconds in isolation on dev002. The six-witness
default check took 0.71 seconds, and the 799-case source replay took 0.38 seconds.
