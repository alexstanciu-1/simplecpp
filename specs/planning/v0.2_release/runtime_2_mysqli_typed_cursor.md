# Runtime 2 prepared typed mysqli cursors

Doc Status: planning

The opt-in mysqli generation extends the ordinary opaque archive with
`mysqli_layout` and `mysqli_cursor`. The layout validates its nonempty
`i`, `d`, `s` description once. Prepared cursor open binds stable
Connector/C destinations without storing the full result. The authored
cursor retains the statement and connection. The connection holds a weak
handle for command admission and explicit invalidation. End of input,
close, and final release relinquish that reservation and drain any
subsequent statement result sets.

The checked open returns a cursor or false. Projection width and bind
errors preserve the statement diagnostic. Advance returns 1 for a
complete row, 0 at clean end, and −1 on failure. Long columns are recovered
before row delivery. A counted string returned by a getter owns its bytes
across further reads and close. A double is passed as its existing scalar
word representation in the one qualified ordinary archive row. The loader
verifies the exact nominal receiver, index type, passing modes, labels, and
existing opaque marker. The generic floating result export remains denied.

Invalid layout and getter inputs use existing guarded failure with the
native preview's exact diagnostic text. They bypass source
`catch (Exception)` and run `finally`. A controlled overflow allocation denial in both executables leaves the
caller's prior string intact. Source cleanup closes the cursor and retries
on the same connection. The trace has one bind, one drain, zero stores and
one allocation denial. Native reports `std::bad_alloc` and Runtime 2 reports
`allocation_failed`.

## Cursor inventory

| Preview surface | Shared state and separate prerequisites |
| --- | --- |
| Prepared `open_typed_cursor`, typed advance/getters, close and diagnostics | Stable Connector/C bind destinations, full long-cell recovery and the same counted bytes as buffered prepared results. Prepared streaming owns just the current row. |
| Direct `mysqli::open_typed_cursor` and `db_open_typed_cursor` | Shares typed getters and single connection reservation. Needs `mysql_use_result`, counted text-protocol conversion, unsigned big-endian BIT decoding with signed range checks, finite C-locale floating conversion, direct multi-result drain and connection diagnostic propagation. |
| Prepared `open_cursor` and `next` | Shares reservation, statement drain and checked complete-row delivery. Requires canonical boxed row creation, unchanged previous destination on failed next, and public boxed activation. |
| Buffered `fetch_row`, `fetch_assoc` and related result operations | Shares detached typed cells. Requires the published packed and keyed boxed carrier and SQL NULL conversion rules. |

## Retained parameters

The [database contract](../../database_desktop_modules.md) requires
`bind_param` to retain named slots and read their current values at each
execute. The [existing proof](../../../compiler/04_analyze/prepare/bound_slots.php)
tracks the fresh prepare initializer and a checked extraction into the
exact statement type. `Bound_Slots::bind` checks supported named local
or parameter storage and its scope at the bind site. `Bound_Slots::verify`
checks uses throughout the function, before and after bind, including
the result guard, exact extraction and non-retaining receiver operations.

The native preview's prepared runtime call becomes a
`borrowed_slot_function`; [call lowering](../../../compiler/05_backend/lowering/runtime_calls.php)
passes the address of the integer, floating, string or mixed slot.
The native statement reads each address on every execution. The installed
follow-up needs the equivalent fresh-owner and receiver observations for
the verified library roles, and the same scoped address delivery. Parameter
proof, packed execute and public boxed selection remain separate.

## WSL qualification

Base `6a88c3cddf19af919e24c45c73b0e2da9c21d707`. Prepared typed cursor
generation `b751787a2e7225916f2d06a40f2375cfc188c4101180ea20754f7fab7a0fd165`,
archive `ecc4c7b7388d2c2278c9bc65a410129b7e55376fc2254bdf7ac2c5ab00aad2da`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses a disposable MariaDB Unix socket with networking disabled. It compares
the same prepared typed cursor and diagnostic sources with native preview,
tests debug and release, and audits exact normal and detached archive
inputs. The published prior prepared-results pin retains its original
surface. The package remains an explicit installation.
