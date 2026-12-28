# Runtime 2 ordinary integer enum results

Doc Status: planning

This slice starts at coordinator pin
`4adbcf96df7d56797f5d99edc99320531732e046`. It isolates the two integer enum
producers from [the frozen generalized results fixture](../../compiler/tests/compiler_capabilities/generalized_results.phs).
The base staged compiler rejects both return types during preparation.

## Existing representation

The result protocol retains the exact prepared `enum_type_definition` or
`nullable_enum_type_definition` as its success type. An ordinary result is
interned by that payload identity. Enum preparation still resolves backing and
compact case storage before the callable signature is ready. Equal backing words
in different enum declarations remain distinct values. Returning a bare integer
or another enum, or taking into a destination of the other enum, fails in
preparation. [Source result use](../carrier_slice.md#source-result-use) and
[enum lowering](../../compiler/docs/enums.md) own those decisions.

The new staged service admits the existing checked aggregate form for
`result<E>` and `result<nullable<E>>` when `E` is a prepared enum whose backing
fits the normalized signed word. Plain payloads occupy an `i64` field.
Nullable payloads use the existing `ir_nullable_int64` pair of presence and
payload words. The outer aggregate still holds success presence, the payload
slot and an exact-root error pointer. A successful null sets the outer success
flag and clears inner presence.

Both signatures reuse the checked aggregate indirect return. The caller owns
the result slot, and the separate `i64` delivery result requests propagation
only on an exceptional edge. An ordinary failed result is inspected through
the active error field. The LLVM renderer, carrier copy/cleanup operations,
exception transport and native ABI representation are existing implementations.
The compact `result<int>` return path retains its existing representation.

This staged qualification covers ordinary synchronous in-program calls.
String-backed enums, sentinel counterparts and foreign package publication
have separate admission and validation. Nullable bool/float and record result
policies were outside the slice.

## Focused WSL evidence

- The unchanged `color()` and `maybe_color()` definitions return through
  their original source contracts. A second source unit takes the values and
  prints `20|12`.
- The extended two-unit witness prints
  `F4N420|12|20|-9223372036854775808|0|9223372036854775807`.
  It distinguishes ordinary errors, success with a present zero and success
  with absence. A failed take preserves the old destination, and the ordinary
  failure stays available through `error()`. Forwarding works for temporary
  and named results. Superseding finalizer failures print `F12` and `N20`,
  with exit status 1 and stderr `division_by_zero\n`.
- The defining and calling LLVM units agree on the indirect signature and the
  nominal result layout name. The plain payload is `i64`. The nullable payload
  is `{ i64, i64 }` under the common nullable word layout.
- A resident compiler retained the caller AST through a case-value edit,
  removal and recovery. Each of the four producer syntax flavors matched
  fresh compiler diagnostics and emitted LLVM bytes. The recovered programs
  print `22`.

## Reproduce

Run from the branch based on the pinned checkout.

```sh
stage=$(mktemp -d)/stage
bash runtime_2/stage.sh "$stage"
(
  cd "$stage"
  XDEBUG_MODE=off php compiler/metadata/publish.php "$PWD/compiler/generated"
  XDEBUG_MODE=off php publish_text.php
)
python3 -B runtime_2/qualification/enum_results.py "$stage"
```

Pass `--control` with a separate stage published from the base revision to
also assert its preparation denials. All checks ran locally on WSL with
PHP 8.5.7 and Clang 18.1.3.
