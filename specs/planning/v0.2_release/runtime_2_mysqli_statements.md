# Runtime 2 mysqli prepared-statement lifecycle

Doc Status: planning

The opt-in mysqli generation adds `db_prepare`, `db_statement_execute`,
`db_statement_close` and the four scalar `db_stmt_*` diagnostics. PHP
members use `prepare`, `execute`, `close` and the existing readonly status
fields. A prepared result carries the existing false alternative and an
opaque `mysqli_stmt` owner. Earlier connection and transaction archives
are selectable on their exact pins.

The authored connection keeps a private list of Connector/C statement
tokens. A statement retains the connection and closes its token once
through that list. Connection close releases each statement before closing
Connector/C. All statement aliases then observe the closed state before
entering the host. A failed prepare or statement registration releases
its unpublished native handle. The list stores only tokens and creates no
cycle with the retained connection. Closing or dropping a statement
releases unread rows so the connection can run another command.

Zero-argument execution releases an earlier result before checking the
placeholder count or executing again. A statement with placeholders and
no binds fails with the existing count diagnostic. Success publishes
statement metrics to the connection. A row response makes transaction
status unavailable until a later usable command. Connector/C failures
set the statement diagnostics and make the connection's cached transaction
state unavailable. The adapter passes the original SQL bytes and their
count to Connector/C.

## Focused WSL evidence

Base `a8c21eaaa909b6e27a15f527e2e8e4c30d398ad2`. Library generation
`614f79747f1c3c6a3386b26cc3aa60a015d3d84aa4eedc0cf6f128acc60e5d02`,
archive `ddf1c7c94441fa07e8c9f15352e6bfb08e294ee212747babbb0d39b125ff7b4a`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
runs the same fixture in native preview and installed debug and release on a
private MariaDB Unix socket. It compares prepare failures, retries after a
server error, unread-row re-execution, statement metrics, alias invalidation,
last-release cleanup and repeated close. The Connector/C probe observes
eight acquired and closed statements and three closed connections, with
each statement closed before its owning connection.

An isolated failure after the second native prepare and during the authored
registry growth preserves the prior statement in the caller's `finally`
block. The earlier statement executes successfully, both tokens close once,
and the connection closes after them. The detached archive uses the ordinary
opaque marker and qualified Connector/C companion.

## Remaining prepared operations

Prepared result materialization needs a separate lifetime proof. Connector/C
stores prepared rows on `MYSQL_STMT`, and the detached result must own its rows
before re-execution or close. Typed cursors need their independently owned
Connector/C output slots, and dynamic fetches need boxed values. PHP
`bind_param` needs the existing `Bound_Slots` proof plus an installed
bridge for the retained named slots, including preservation of the fresh
prepare fact across archive alias binding. `db_execute` needs the packed
boxed input transport. A typed ID slice can qualify independently with its
range, borrow and scalar evaluation-order rules.
