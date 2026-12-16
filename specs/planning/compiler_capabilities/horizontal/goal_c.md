# Goal C — writable destinations and static lifetime

Doc Status: planning

Compared with [Goal B](goal_b.md) at `ed796a6db` on dev002.
[Case ledger](goal_c_writes.tsv) · [Sweep source](writes.py)

## Decisions and implementation

- [Conditional assignment](../../../compiler_frontends.md) uses the existing
  writable-binding checks for both scalar parameter modes. Presence skips the
  fallback even for zero, false or empty text. A value parameter writes its
  copy. A reference writes the caller's slot. Result protocols do not gain
  implicit extraction for this operation.
- [Static properties](../../../static_members_v0_2.md) and
  [namespace globals](../../../namespaces_v0_2.md#program-lifetime-nullable-scalars)
  use one program-lifetime decision for published nullable scalars. It
  requires ordinary presence, payload global eligibility and evidence of
  nonthrowing destruction. Instance-field permission is independent.
- Static declarations can omit an initializer for these optionals. Globals
  still require an initializer. The payload owns literal conversion. Static
  and instance writes share destination selection, eager operations, steps
  and conditional stores. Global mutation and reference escape remain excluded.
- Both emitters preserve the existing split representation for numeric and
  boolean slots. C++ owns nullable text through its normal object lifetime.
  LLVM constructs it in the defining unit, wraps any literal using the existing
  string ABI, releases the temporary and drops slots in reverse order at shutdown.

## Measurements

| Destination | Goal B native | Goal C native | Preparation rejects | Late failures |
|---|---:|---:|---:|---:|
| Local | 73 | 73 | 5 | 0 |
| Writable reference | 69 | 73 | 5 | 0 |
| Inline struct | 73 | 73 | 5 | 0 |
| Inline class | 73 | 73 | 5 | 0 |
| Class | 73 | 73 | 5 | 0 |
| Shared struct | 73 | 73 | 5 | 0 |
| Unique struct | 73 | 73 | 5 | 0 |
| Static property | 27 | 73 | 5 | 0 |
| Total | 534 | 584 | 40 | 0 |

All 534 previous native results were identical. All 584 emitted programs
returned zero with expected output and empty stderr on both backends. Of 53
changed rows, 50 gained execution and three now reject the operator after
accepting the static declaration. Each destination rejects nullable byte
power assignment and both remainder and power assignment for plain and
nullable floats. These five probes repeat eight times. The sweep measures
statement writes and does not establish parity for arbitrary expression uses.

The unchanged evidence sets include 1,679 main rows, 35 main runtime checks,
12 owner probes, 146 cross-family probes, 46 standalone applications and
four I/O probes. Five LLVM emission failures remain in the cross-family set.
The sets overlap.

Across 13 changed compiler PHP files, if/elseif tokens went from 1,998 to
2,008 and instanceof from 1,448 to 1,453. Match remained at 49. Handwritten
compiler code grew by 45 lines net, including both emitters. No generator
implementation or generated dispatch changed. All 39 artifacts verified.

## Regression checks

The [grouped caller](../../../../compiler/tests/compiler_capabilities/scalar_field_writes.phs)
and [provider](../../../../compiler/tests/compiler_capabilities/scalar_field_writes_provider.phs)
exercise cross-unit storage, lazy effects, qualifier evaluation and exact
string bytes. The LLVM test checks four separate initializers and their
matching shutdown calls. Incremental tests compare fresh output after
literal edits, failure, declaration removal and recovery in PHP, C++ and JS.

Default CTest passed 948 of 973 with the same 25 failing names as Goal B.
All 22 capability tests passed separately. The field group took 2.24 seconds
in isolation. The new storage cases passed local AddressSanitizer and
LeakSanitizer checks for both backend builds. The wider sanitizer run stopped
on a pre-existing ownership exception path. A standalone Clang 18 libc++
program throwing and catching std::range_error reproduced the same operator
new/free mismatch in the local standard library. The ordinary exception
oracles passed on both backends.
