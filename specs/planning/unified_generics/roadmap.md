# Four goals

Doc Status: planning

| Goal | Status | Completion test |
|---|---|---|
| 1. Unified function compilation | Verified, pending review | Ordinary lowering handles the programs below across scalar and managed bindings, with one body per eligible declaration. |
| 2. Type-family composition | Pending | Qualified records, enums, carriers, imported values, generic records and methods, multiple binders and nested applications use common physical providers. Every remaining fallback has a reason. |
| 3. Collection algorithms | Pending | Realistic vector and hash programs combine traversal, mutation, multiple calls, failure, workers and cross-module use through ordinary lowering. |
| 4. Consolidation and default policy | Pending | Remove remaining redundant machinery, verify scaling and incremental behavior, and decide the default from measured evidence. |

## Goal 1 scope

Start with synchronous authored free functions, one type parameter and ordinary fixed parameters. Use the existing language. Exercise all three layers together in split source files.

```php
function identity<T>(T $value): T {
    return $value;
}

function add_ten<T>(T $value): T where T: Integer {
    return $value + 10;
}

function twice<T>(T $value): T where T: Integer {
    return add_ten<T>(add_ten<T>($value));
}

function select_value<T>(bool $condition, const T &$a, const T &$b): T {
    if ($condition) { return $a; }
    return $b;
}
```

Add a loop with a managed local, an independent copy, live replacement and early return. Include failure during acquisition and after a successful acquisition. Exercise Integer forwarding to Element, a Copyable-only declaration and a declaration without callers. A successful leaf alone cannot prove that its caller shared.

### Work within this goal

1. Capture the reference results and review the private descriptor convention against the contract. Establish immutable physical providers for basic scalars and owned string. Keep the existing specialized default during evaluation.
2. Connect symbolic signatures, places, arguments and fresh results to ordinary lowering. Exercise checked Integer calculations, nested calls, branches, loops and cleanup together. Use the ordinary preparation and lowering paths for both emitters.
3. Replace overlapping legacy paths where coverage is equivalent. Verify the [matrix](coverage.md) and [measurements](measurements.md). Report unsupported shapes and any parallel implementation still required.

**Exit test.** Compile an eligible body without consulting a concrete caller, then bind several concrete types without rebuilding the algorithm. Inspect actual lowering and both emitted targets. Check execution, failure order, cleanup and stable cross-unit signatures. Reject a result obtained solely through specialization, the legacy stream or mandatory inlining.

## Subsequent goals

**Goal 2.** Derive providers for inline and managed records, value classes, enums, ownership handles, nullable and eligible imported values. Preserve unique and result restrictions. Resolve composed vector and hash providers, HashKey, ordered child arguments, generic records, methods and repeated or reordered binders. Measure implementation growth as bindings multiply.

**Goal 3.** Combine reads, writable receivers, aliasing, growth, indexed replacement, traversal, key equality, exceptions and nested calls. Exercise published shapes including vectors of vectors and hashes with vector values. Separate missing publications from compiler limitations. Include transitive worker validation and recursion boundaries. Keep the native collection implementation available.

**Goal 4.** Remove remaining duplicate recognizers and lifetime traversal, optimize descriptor visibility and measure cold and incremental costs. Compare all routes before changing the default. Keep the specialized reference available for comparison and legitimate unsupported cases.
