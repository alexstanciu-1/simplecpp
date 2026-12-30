# Runtime 2 implicit dynamic extraction and strict null observation

Doc Status: planning

The opt-in packed-history profile admits the implicit `dynamic` conversions
used by the published MySQLi streaming fixture. Typed destinations admit:

- `int` from integer, boolean, or checked truncation of floating point.
- `float` from floating point, integer, or boolean.
- `string` from string, including empty and counted binary bytes.

An assignment to an existing scalar destination requires the exact boxed kind.
Kind mismatch and missing entries raise `boxed_scalar_kind`. A reached
out-of-range float-to-int conversion raises `integer_cast_out_of_range`.
The compiler completes the checked extraction before publishing the
destination. Text uses the existing checked canonical string copy.

Strict comparison with the literal `null` works in both operand orders for
`mixed` and `dynamic`. A missing entry in a live table and a stored null
compare identically. Empty strings, empty tables, false, and zero keep their
own kinds. The compiler observes the boxed operand once and preserves the
surrounding short-circuit order. Other boxed comparisons and destinations
retain their existing admission.

The [focused qualifier](../../../runtime_2/qualification/boxed_implicit/check.py)
compares 12 cases in native preview, installed Debug and Release. It
observes prior destinations in a finalizer on mismatched, absent and
out-of-range values. A preceding compiler denies these implicit conversions.
The existing boxed representation, package generations, and production
selection are unchanged.

With the joined checked nominal cast change `8f0cef764`, the unchanged
`compiler/tests/fixtures/resource_modules/mysqli_cursor.phs` passed native
preview and installed Debug and Release against disposable private MariaDB
Unix sockets. The installed run selected the existing boxed-streaming
publication
`33873008336a0f11799f4fc23cbfb018b8fb11e3d8ae921cd8096cd8e0f4b4e6`.
