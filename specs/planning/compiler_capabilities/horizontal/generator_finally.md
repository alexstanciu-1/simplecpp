# Generator cleanup across yield

Doc Status: planning

Baseline `12d897628`. [Source contract](../../../generators_v0_2.md#protected-suspension) · [Cleanup implementation](../../../../compiler/docs/yield.md#native-storage-and-cleanup) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/generator_finally.phs)

## Behavior

| Witness | Observed on C++ and LLVM |
| --- | --- |
| Break over a temporary after the first yield | `1F` |
| Break, transfer the named cursor, break at the last yield, then advance to completion | `1A2BF` |
| Nested fallthrough | `1A2DIS5RO5!E` |
| Bare return or abandonment with both regions active | `1ADIS5O5!E` |
| Inner finalizer replaces the producer exception | `1ADIS5O5!ECnew` |
| Inner finalizer succeeds during unwinding | `1ADIS5O5!ECkept` |
| Checked byte output conversion fails | `G` then `integer_cast_out_of_range`, exit 1 |
| Both finalizers throw on producer return | `7TUouter` with the outer exception caught by the consumer |
| Both finalizers throw on abandonment | Both call the installed termination handler, exit 86 |

The [provider](../../../../compiler/tests/compiler_capabilities/generator_finally_provider.phs)
uses D and E for protected and enclosing destructor effects, I and O for
the finalizers. It also checks loop transfers and a finalizer with a local
destructor, nested cleanup and an internal break. The [incremental test](../../../../compiler/tests/compiler_capabilities/generator_finally_incremental.php)
compares retained and fresh C++ output or diagnostics across nine revisions,
including removal, prohibited transfers, catch arms, suspension and recovery.

## Measurements

The shared frame retains its original layout. A local comparison used the
two-yield temporary cursor in [the sweep](cross.py), with and without the
protected region and its one-byte echo. The emitted C++ unit grew from 9,030
to 9,733 bytes and LLVM text from 6,063 to 7,324 bytes. These are source and
IR sizes. No runtime speed claim follows from them. Only protected generators
reference the new LLVM support function `scpp_cursor_finish`.

The dev002 fixture took 3.57 s initially. Grouping the invalid cases in one
incremental process brought the isolated run to 3.38 s. Parallel C++ compilation
still took 3.04 s. The two deliberate aborts each spent over a second in the
OS failure path. A test-only terminate handler avoids core dumps, checks the
exact boundary and allows serial compilation again. The isolated test took
1.63 s. The original executables also produced SIGABRT on both backends.

Optimized Clang builds passed with libc++ and UBSan. AddressSanitizer reported
an allocation mismatch in the dev002 libc++ exception implementation, reproduced
with a standalone C++ invalid_argument throw and catch. Both backends passed
with a separate libstdc++ runtime build using ASan, UBSan and leak detection.
LLVM verification also passed after the O2 pipeline.

The cross-family sweep retained all 112 prior native outcomes and added
`8.generator-cleanup`. Both backends passed 113 cases. Preparation rejected
34 intended negatives, leaving zero exploratory stops out of 147. All 26
capability fixtures passed. On dev002 the default suite passed 952/977 after
the change and 951/976 before, with the same 25 failing test names. The PHP
style check retained 303 findings after normalizing line numbers.
