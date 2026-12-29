# Runtime 2 boxed mysqli streaming cursor

Doc Status: planning

The opt-in packed-history SDK publishes PHP `mysqli_stmt::open_cursor()`
and `mysqli_cursor::next(dynamic&)` and the General spellings
`db_statement_open_cursor` and `db_cursor_next`. The loader accepts the
writable canonical dynamic slot only in the exact verified mysqli cursor
signature. It uses the existing 24-byte box and pointer argument.

The cursor shares the existing statement owner, connection reservation
and drain path. The Connector/C bridge shares the prepared column bindings,
and streaming omits `mysql_stmt_store_result`. A successful advance stages
one complete packed dynamic row using the buffered reader's established
cell conversions before publishing it to the caller. EOF, host read
failure and allocation failure preserve the output. The new mode uses
`next` for boxed output. An active boxed cursor reports `wrong cursor
advance operation` on typed advance and `expected typed cursor` on typed
getters. An active typed cursor reports `wrong cursor advance operation`
on boxed `next`.

The [qualifier](../../../runtime_2/qualification/mysqli/boxed_stream/check.py)
compares the unchanged native streaming fixture with relocated installed
Debug and Release using the same SQL and cursor flow. The installed
variant uses typed extraction, explicit permitted observations, and
`is_null`. It covers a reserved connection, EOF, successful early close,
last-alias retirement before another statement, all-NULL and counted
binary rows, saved row lifetime, server-interrupted rows, and draining
later result sets. Prior-generation typed cursor selection and recovery
are checked in the same SDK.

Native and installed active-mode diagnostics and finalizer traces match.
Allocation ordinals 1, 3, 5, 6, 7, 8, and 9 in each of native, installed
Debug, and installed Release preserved the caller row, closed the cursor
and allowed a subsequent query. Each probe released every allocation
before the denial and its one prepared result metadata handle. Zero
`mysql_stmt_store_result` calls were observed in each focused stream.
Native reports `std::bad_alloc` and Runtime 2 reports `allocation_failed`.

The original installed fixture first reaches the existing nominal cast
parse error at `(mysqli_cursor)`, reproduced with the prior typed cursor.
After adapting its nominal casts, implicit boxed-to-scalar conversions and
raw box/null comparisons still require separate compiler work. The
original fixture is preserved for the joined qualification.

The qualified SDK publication is
`33873008336a0f11799f4fc23cbfb018b8fb11e3d8ae921cd8096cd8e0f4b4e6`, with
archive `989d5e182185c7de5a6a35ce389fa8d9970b84daf3138e3ce91f84924c570b4b`.
The previous direct-parameter package
`b36d982df7db47445d5ede5e2f2519054c445b94500135b0dfbcea03ab3b6bd9`
still ran installed typed cursor checks and denied the boxed cursor route.
