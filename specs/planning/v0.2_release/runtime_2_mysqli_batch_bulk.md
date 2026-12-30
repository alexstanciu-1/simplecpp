# Runtime 2 typed mysqli bulk execution

Doc Status: planning

The opt-in mysqli publisher adds PHP `mysqli_stmt::execute_batch` and
the general `db_execute_batch` alias to the existing shared typed
batch. It verifies the same ordinary opaque receiver and batch
signatures as row execution. Column admission, owned snapshots,
statement and connection status, and cleanup remain authored in
Simple C++.

The Connector/C adapter stages a contiguous typed array and indicator
array for each column. String and blob value pointers and counted
length arrays borrow the batch's existing payloads for the synchronous
call. The authored statement validates the batch and completes all
staging before discarding a previous result. It sets
`STMT_ATTR_ARRAY_SIZE` only after successful staging and result
discard. Once array mode is enabled, an authored `finally` attempts
to restore zero before freeing the staged arrays, including when
diagnostic construction fails. Failed bind or execute diagnostics are
captured before reset can alter them. A reported reset failure takes
precedence, matching the native preview. A rejected enable leaves the
statement in scalar mode.

## Qualified host behavior

The local target used Linux x86-64, Connector/C 3.3.17, and MariaDB
Server 10.11.14 on a Unix socket with networking disabled. A C17
readback checked array sizes 0, 1, 3, 4294967295 and 0. Every
`mysql_stmt_attr_set` and `mysql_stmt_attr_get` returned success and
every read matched. The fault probe reads back zero after every
accepted enable's reset. Its injected reset error physically clears
the mode before reporting failure, so it establishes diagnostic
precedence. A setter that reports failure while leaving active array
mode is outside this host qualification.

Base `9e0447e441e6aabef88f6c94f7eb07acd1c3c8e2`. Library generation
`5682a4bbf7ff359847a4c08426b78bdc004dbe2bf0db47f2c2a7d0bd5a381379`,
archive `26938fa9ee83606116532b582cbbd97fc829a276afe97dea38e8d8554066ea70`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
compares native preview and installed Debug and Release. It covers
empty and mismatched batches, binary and empty text, NULL indicators,
duplicate-key rollback and retry, and scalar row and ordinary
retained-slot execution on the same statements afterward.
`INSERT … RETURNING` delivers both rows through the detached
prepared-result path after the batch is cleared. The injected
bind and execute failures, rejected enable, reset-report
failure, and diagnostic allocation failure all have bounded traces.
The previous row-only archive runs its original fixture and denies
bulk execution. Packed boxed `db_execute` remains separate.
