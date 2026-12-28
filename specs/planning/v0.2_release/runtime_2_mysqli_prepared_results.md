# Runtime 2 mysqli prepared-result candidate

Doc Status: planning

The opt-in mysqli generation adds `db_statement_get_result` and PHP
`get_result` with the existing `result_or_false<mysqli_result>` return.
Each call consumes one pending prepared result through the shared statement.
A later execution can replace the pending response. A materialized result
keeps its row count after re-execution and after the statement and connection
close. An empty row set yields a result with zero rows.

[The authored materializer](../../../runtime_2/mysqli/prepared_rows.phs) owns
a vector of column names and Connector/C type codes and a vector of cells in
row and projection order. Each cell has a distinct NULL marker and owns
counted text bytes or the binary64 bits supplied by Connector/C. The
[private C adapter](../../../runtime_2/mysqli/lifecycle.c) uses
`mysql_stmt_result_metadata`, `mysql_stmt_store_result` and native bind
slots. FLOAT and DOUBLE bind to binary64. Other cells bind to a counted
128-byte buffer and recover overlong data with `mysql_stmt_fetch_column`.
Only a complete authored row set can enter the returned result. The ordinary
archive keeps `ordinary-opaque-record-v1`; its private cells use the existing
composed-element storage.

Successful collection releases the statement buffer and restores the
connection's status-reporting eligibility. Failed reservation or copying
leaves the caller's prior result in place. Runtime 2 releases the failed
capture before the caller resumes. The preview retains that buffer until
the statement's next execution or close. Both eventually release it and
preserve the prior caller result. Their allocation diagnostics are
`allocation_failed` and `std::bad_alloc` respectively.

## Focused WSL evidence

Base `6c23f8a4fff84a968ac373540195ed25d4aa07cd`. Library selection
`fb47812b91ed64df9dcf62e6a5d070ad4fc682e7359f104f569998dba732cb69`,
archive `eb7e38b186bf3c0239e3a1f8f105f043aad0f044fbdcffd66f80773c0c516576`.
[The installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
runs the ordinary and private detached consumers against a local MariaDB
Unix socket. Tests cover a retained result, a later result, empty and
already-consumed responses, alias close, and status before and after
materialization.

The private inspection archive adds one test endpoint to observe the
authored cells. Its output matches the preview boxed oracle after
re-execution and close. The observation includes a 260-byte cell with
embedded NUL and final 0xff, NULL, the binary64 bits for 1.25, and the
signed text and type metadata used to reconstruct −12. The next execution
uses 25 for that same column. The two one-shot allocation faults deny
reader reservation and owned copy after a long-column read. Both preserve
the earlier two-row result while the replacement has one row, recover on
the next execution and observe three metadata and three native result releases.

Ordinary publication includes the detached result and row count. Dynamic
`fetch_row` and `fetch_assoc` need a boxed transport and source-specific
numeric conversion over these preserved typed cells. The private
inspection endpoint is available only in the disposable test archive.
