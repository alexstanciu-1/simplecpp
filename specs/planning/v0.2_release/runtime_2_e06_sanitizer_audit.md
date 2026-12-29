# E06 detached physical lifetime instrumentation

Doc Status: planning

## Exact installed control

On `2c0e9cd28fd8773b95a6c31a2234a356714246cd`, the ordinary Core SDK
built and ran the unchanged [physical_large](../../../compiler/tests/compiler_capabilities/release/physical_large.phs)
source in Debug and Release. The verifier attested 342 staged compiler
inputs at `620d28f5cd76f732ca977f0554f9ba680f5b630e5416f3026fc08cd7eabcfc55`
before and after the replay. The publisher was the original five-export
library from the [physical driver](../../../compiler/tests/compiler_capabilities/release/physical.py).
Its detached package had no source files and selected interface
`cc30b8921190a0a07c289d6d23d137f3fb773fd890435dc32a369da29ce3bd7b`
and primary archive
`99e8b2ccbb779e0cf7e980e422fd9ed813f5fe923b1f69a75aad06962e916845`.
The ordinary launcher receipts link that archive at its verified digest,
with one linked definition each of `keep` and `deep_copy`. The caller IR
contains two calls to `keep`, one to `deep_copy`, and the 4,120-byte
descriptor at alignment 8. Both executables matched the original
stdout after clearing the source and exited zero with empty stderr.

## Matching instrumentation method

1. Publish and qualify the ordinary archive before making an
   instrumented copy. Check the interface and archive hashes, the
   actual consumer link inputs, and the imported symbol definitions.
2. Enumerate the primary archive members with `ar t`. Match their
   names to the publisher's retained `library-llvm` IR and compare
   `ar p` against the corresponding ordinary objects. The local
   replay also recompiled all three retained IR units with the original
   publisher's Clang command and reproduced every archive member
   byte for byte.
3. Add `sanitize_address` to definitions in the exact publisher and
   caller IR. Use the consumer receipt's unit list, including its
   emitted canonical text and collection units. Keep declaration-only
   units in their original positions. Compile the publisher copies
   and archive them in the original order. Relink the caller at
   `-O1` with that private archive in the primary provider's position.
   Retain the verified, uninstrumented SDK archives from the ordinary
   manifest. The relink has its own identity.
4. Check the actual instrumented executable's imported definitions and
   run the same source oracle. Both modes matched. Disassembly found
   ASan report calls in the caller's `main` and `relay` and in the
   detached `keep` and `deep_copy` definitions.

The private instrumented archive digest was
`d02046e9f42bc56ccb62c32e0e4e67d7e3e89412983b57b2d0c93ee3d9a41551`.
The linker used ASan and UBSan flags. The already-emitted LLVM above
has explicit AddressSanitizer instrumentation. Preview additionally
gets Clang's UBSan instrumentation for its native C++ units. The
existing published SDK archives remain uninstrumented in both methods.

LeakSanitizer was attempted in Debug and Release. The WSL command
sandbox reported that LeakSanitizer cannot work under ptrace. The
address-instrumented executions passed with its leak phase disabled.
The earlier [4,120-byte managed scratch probe](../../../runtime_2/qualification/installed_generic_heap/check.py)
and its [leak-enabled run](/tmp/scpp-r2-alpha-generic-refresh.6Vy5nlLi/heap-leak-sanitized.log)
cover a separate source fixture and allocation-denial oracle at an
earlier pin. The reviewed replay below covers the original
`physical_large` client on a later staged SDK.

## Frozen Preview gate and remaining E06 work

The existing [dev002 Core release procedure](../../../compiler/tests/compiler_capabilities/release/README.md#core)
runs the following from the qualified Preview checkout root with its
standard SDK selected under `build/clang/standard-sdk` and a fresh
scratch directory:

```sh
python3 -B compiler/tests/compiler_capabilities/release/physical.py "$WORK" --sanitize
```

The [native harness](../../../compiler/tests/compiler_capabilities/standard_collections/run.py)
already supplies `ASAN_OPTIONS=detect_leaks=1`. Its physical gate
instruments the publisher LLVM and the consumer for both Preview
backends. [Core release reliability](../../../compiler/tests/compiler_capabilities/release/reliability.py)
invokes the same command. The documented `--libcxxabi-workaround`
applies only to a matching native `physical_checked` exception
destructor retry. The Runtime 2 relink uses the ordinary tagged
failure path and does not need that retry. No dev002 commands ran
during this audit.

The unchanged `physical` caller still requires the separate
`keep<?Wide>` layout repair. The installed sanitizer helper still needs an ordinary replay for
that caller. The reviewed runs below cover the other original
clients.

[Exact installed and instrumented report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/proof3/report.json)
· [Disposable replay script](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/check_large.py)
· [LeakSanitizer diagnostic](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/proof3/caller-instrument-debug/leak-enabled.stderr)

## Reusable installed relink

The [E06 sanitizer helper](../../../runtime_2/qualification/e06_sanitizer.py)
reads a finalized ordinary E06 replay and its `report.sha256`. Keep the
SDK, detached package, ordinary executable and LLVM manifest, and
retired publisher output tree at their recorded paths. Run with the
same Clang used by the ordinary Debug publisher. The helper verifies
these inputs and reproduces all ordinary publisher objects before
instrumenting any LLVM. It writes the new archive, executables, captured
streams and report into a separate directory.

```sh
python3 -B runtime_2/qualification/e06_sanitizer.py "$REPLAY/report.json" "$WORK/physical-large"
```

By default the helper enables LeakSanitizer and runs both observed
build modes of `physical_large`. Choose another original client with
`--case` or one build mode with `--mode`. When the host reports the
LeakSanitizer ptrace limit, the result records
`leak-check-unavailable` and exits nonzero. An explicit
`--no-leak-check` runs the address checks alone. The helper refuses
unmatched ordinary clients and records the original replay's gaps in
its own report.

On the existing exact installed E06 replay, both `physical_large`
modes passed the address checks alone. The default correctly reported
the host leak-check limit in both modes. The address-only
`physical_checked` Debug run preserved its overflow diagnostic,
stdout, and nonzero exit status. A modified caller IR was rejected
before a work directory was created. The original `physical` caller
was likewise rejected at preflight with the recorded
`Unsupported composed storage ir_optional_record_Wide` reason.

## Reviewed default leak replay

On WSL, helper revision `8046a4f53` read the ordinary E06 replay for
`1ea676951a7d2b7bad3077c1f1d02ae310abff6b`. The replay report SHA-256
was `0597cf59133ee3102dbf3cff2277a84e1cee390607354737723038e72566785b`.
The verified detached publication and primary archive were
`e458e83f43636dfa782e164be848c9ab377ce39e5a0e337a175955e1e343f931`
and `99e8b2ccbb779e0cf7e980e422fd9ed813f5fe923b1f69a75aad06962e916845`.
The instrumented copy had archive digest
`d02046e9f42bc56ccb62c32e0e4e67d7e3e89412983b57b2d0c93ee3d9a41551`.
The staged SDK and ordinary package passed the before-and-after checks.

The default command in the standard local sandbox reported
`leak-check-unavailable` for both modes because LeakSanitizer could
not attach under ptrace. Running the same command under reviewed
escalation, with a fresh work directory and no system setting changes,
passed AddressSanitizer and the default LeakSanitizer phase in Debug
and Release. Each execution exited zero, matched the 134-byte stdout
oracle, and produced empty stderr. Each relink recorded 57 entry,
20 `deep_copy`, and one `keep` instrumentation checks.

The ordinary replay still rejects the original `physical` caller in
both modes with `Unsupported composed storage ir_optional_record_Wide`.
The reviewed result covers `physical_large` only. No dev002 commands
ran for this replay.

[Ordinary replay](/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/e01-e06/report.json)
· [Standard sandbox report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/h02-current-default/report.json)
· [Reviewed default report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/h02-current-reviewed/report.json)

The same reviewed default command passed the other three ordinary
clients on this exact replay in Debug and Release. Run it from the
helper checkout with a new work directory for each client:

```sh
REPLAY=/tmp/scpp-r2-h02-capabilities-joined.VNDxJnN0/e01-e06/report.json
for case in physical_checked physical_replace physical_budget; do
    python3 -B runtime_2/qualification/e06_sanitizer.py "$REPLAY" "$WORK/$case" --case "$case" || exit
done
```

| Client | Application oracle in each mode | Provider symbols with address checks |
| --- | --- | --- |
| `physical_checked` | Status 1, 49-byte stdout, `integer_cast_out_of_range` followed by a newline on stderr | `copy_ref`, `plus_ten`, `select_middle` |
| `physical_replace` | Status 0, 100-byte stdout, empty stderr | `keep` |
| `physical_budget` | Status 0, 39-byte stdout, empty stderr | `deep_copy`, `keep` |

All six runs used the pinned primary archive and instrumented copy
recorded above. The helper verified each client's ordinary link inputs
and replaced the primary archive only in the instrumented relink.
The SDK and ordinary package passed the before-and-after checks.
No dev002 commands ran.

[Checked report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/h02-reviewed-physical_checked/report.json)
· [Replacement report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/h02-reviewed-physical_replace/report.json)
· [Budget report](/tmp/scpp-r2-e06-sanitizer-audit.IY1gLFkn/h02-reviewed-physical_budget/report.json)
