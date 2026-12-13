# Compiler-port collection predicates

Doc Status: planning

## CP-H01 · Any matching value

Audited the compiler at `fb18bdfa0` on `v0.2/develop-php`. The branch
matched the remote. The baseline had 16 production `array_any` calls
across 12 files. Each used the value only. Two sites nested the scan and
one captured local state.

| Production use | Implication for the port |
| --- | --- |
| [Selector path guard](../../compiler/host/selector.php#L58) | Scan strings for a prefix. A membership helper tests equality. The direct typed `foreach` with an early break preserves the prefix condition. |
| [Project expression blocks](../../compiler/compiler/project.php#L47) and [pipe generation](../../compiler/01_prepare_inputs/pipe_provider.php#L352) | Scan objects for a subtype. Pipe generation scans a file inventory and then each file's blocks. Typed value traversal can retain both early exits without materializing either result set. |
| [Generic arguments in two scopes](../../compiler/03_parse/structures/functions.php#L968) | Scan type descriptors for the generic placeholder. Both checks can use the same predicate. |
| [Structural initialization](../../compiler/04_analyze/prepare/prepare.php#L3975) | Scan named fields for inaccessible visibility. A keyed receiver needs value traversal. |
| [Exception field layouts](../../compiler/05_backend/lowering/errors.php#L121) | Scan field kind strings for unsupported storage. The existing scalar membership helper can test a supported-kind set inside the predicate. The outer early exit needs a loop or predicate scan. |
| [Managed payload layout](../../compiler/05_backend/lowering/declarations.php#L743) | Nested scan over enum cases and their payloads. Both levels can short-circuit. |
| [Callback snapshots](../../compiler/05_backend/lowering/function.php#L179) | Scan callback signatures for an input mode. Only the inner equality check fits scalar membership. |
| [Optional table support](../../compiler/05_backend/emit_cpp/unit.php#L183) and [global owner support](../../compiler/05_backend/emit_cpp/unit.php#L527) | Scan values in keyed inventories for a flag and a stored kind. Keys can stay in the original collections. |
| [Suspending arguments](../../compiler/05_backend/lowering/calls.php#L57) | Scan construction arguments via a recursive method predicate. An explicit loop can call the current receiver directly. |
| [Decoder field support](../../compiler/05_backend/emit_cpp/record_decoder.php#L85) and [decoder readiness](../../compiler/05_backend/emit_cpp/program.php#L39) | Scan ordered fields for a missing reader or unpublished dependency. The readiness predicate captures the published-layout set. A loop can use that surrounding state directly. |

### Executed PHS controls

The direct PHP builtin spelling `array_any` failed name resolution
through both PHS backend entry points. The existing `sequence_filter`
visited `0`, `2`, and `-1` and propagated the final predicate's exception,
even though the middle element satisfied the predicate. `in_array`
found the full string `"--future"` and did not match its prefix `"--"`.
Both results were identical across IR → C++ and IR → LLVM.

This authored generic function runs on both backends for integer
vectors with named synchronous callbacks:

```php
function any<T>(const vector<T> &$items, callback<bool,T> $test): bool
    where T: Copyable {
    foreach ($items as $item) {
        if ($test($item)) return true;
    }
    return false;
}
```

With a predicate that echoes its input, returns whether it is positive
and throws on negative values, the exact trace is
`02Y|00N|N|0-1predicate failed|`. The four vectors exercise early
success, a complete scan with no match, empty input, and exception
propagation. A typed `hash<Entry,string>` using the same loop and
`callback<bool,Entry>` printed `02Y|N` with an insertion-order hit
followed by an empty table. The `vector<string>` specialization
fails when the compiler publishes `callback<bool,string>`.
An explicit loop over the same paths printed
`[model.phs][--future]Y|` through both backends.

### Implemented decision

The active compiler uses explicit loops at the audited sites. The
loops visit values in traversal order and stop at the first match.
Decoder readiness still selects each ordered batch before publishing
any of its members. Pipe detection uses the same scan for initial
discovery and resident reuse.

The first compiler port pass can use those same loops with the
published collection types. The executable
[PHS fixture](../../compiler/tests/fixtures/lowered_ir/typed_predicate_scans/main.phs)
checks a string prefix and a throwing predicate on IR → C++ and
IR → LLVM. Its exact trace confirms the first match skips later
values, missing and empty inputs return false, and a failure on a
visited value reaches the caller.
