# Runtime 2 mysqli transaction candidate

Doc Status: planning

The opt-in mysqli publisher adds `db_begin_transaction`, `db_commit`,
`db_rollback` and `db_transaction_status`, with the existing PHP receiver
spellings. The previously staged connection and buffered-query generation
remains selectable for its published rows.

The authored owner maintains whether a command produced a usable server
status. Connector/C supplies one cached status word when the connection is
ready, the getter succeeds, and there are no subsequent result sets.
The readonly result exposes `autocommit`, `available` and `in_transaction`
in that order. Both transaction flags can be true during an explicit
transaction. The call preserves connection diagnostics and sends no
command. Client-side charset argument rejection retains the preceding
status while updating diagnostics. A failed server command makes the state
unavailable until a later successful command. Closed and failed connections
produce an unavailable snapshot.

The exact `inline<mysqli_transaction_state>` spelling uses the existing
ordinary opaque receiver marker and ordered readonly descriptor. The LLVM
return carries three canonical Boolean words. The loader admits this
spelling at the verified mysqli transaction status endpoint.

## Focused WSL evidence

Base `4297f43d4f4c99308f0da71d8f94b5e264d084db`. Library generation
`f46a75a72117609cf19e09ab74f9002effe3ffe320d3a37fa9b0bd3db5539cef`,
archive `a15848a69aeb7e76e90d05cc7e9a756b5d35bd965df5cebb4b1868437ae52826`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
runs the same typed fixture in native preview and installed debug and
release. A second connection observes committed rows, and rollback removes
uncommitted rows. The probe checks alias status, preserved snapshots,
autocommit and explicit transaction transitions, a server error, and an
unconsumed stored-procedure response. The private MariaDB general log records
no intervening connection command across sixteen status reads.
The detached ordinary client, wrong member order and type, wrong return
carrier, readonly write denial and the exact older lifecycle pin are covered.

## Prepared statement boundary

Prepare, zero-parameter execute, statement close and scalar diagnostic reads
fit the opaque owner and falseable record conventions. Connection close must
invalidate all live statement aliases without creating an ownership cycle.
An executed row response keeps connection status unavailable until collected
or released. Connector/C's statement buffer belongs to the statement, so a
detached prepared result needs explicit row materialization before
re-execution or close.

PHP `bind_param` also needs the existing `Bound_Slots` confinement proof,
with an installed bridge for the retained named slots. General `db_execute`
accepts packed dynamic values. Dynamic row fetches and cursor `next` require
owned boxed transport. The typed ID-slice operation has its own vector borrow,
bounded range and ordered scalar argument contract.
