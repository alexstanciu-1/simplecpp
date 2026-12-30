# Runtime 2 typed mysqli batch rows

Doc Status: planning

The opt-in mysqli publisher installs the ordinary row subset of the
[database contract](../../database_desktop_modules.md). PHP
`new mysqli_batch()`, `add_ints`, `add_floats`, `add_strings`,
`add_blobs`, `set_null`, `clear` and
`mysqli_stmt::execute_batch_row` have their published general aliases.

The batch is a shared opaque owner. It validates each column's positive
row count against the existing row count before allocating anything. An
authored column owner takes responsibility for the native payload
immediately. It publishes the fully populated column after copying
each typed cell. Text and blob payloads carry their exact length across
embedded NULs. A failed column copy releases its partial payload and
keeps the previous columns and row count. Column and row indices for
`set_null` are zero-based. Clearing a batch through any alias releases
its columns and permits a different row count on the next append.

Row execution checks statement viability, column count and row index
before touching a pending result. The staged Connector/C descriptors
borrow the selected row while the owner is live. A failed staging
allocation leaves the pending result available. Once staged, the
operation discards any pending response and uses the existing scalar
bind and execute path. It updates statement and connection status as
ordinary execution does. The caller can clear the batch immediately
after the synchronous call and then open a cursor or obtain detached
rows. Earlier retained `bind_param` slots remain available for the
next ordinary execution.

The installed ABI reuses the ordinary opaque archive marker and the
checked void convention for `db_batch_clear`. It admits a canonical
readonly `vector<float64>` only on `db_batch_add_floats`. The
typed-vector exports bind the existing collections generation
`15cc22dae34325b3da943ec2353a57093141d1b2a9ea95d121c995400aede5ac`.
Application links use the one exact mysqli archive, Connector/C and
libc.

## Focused WSL evidence

Base `8615810c204780c9c5c51229f26a36245fe0b903`. Library generation
`eedc5fcab0e8ffa306debfac353f04527564f2bc472f38173a515df58ffff30e`,
archive `df16e03e266f5a71732ef20d545692e0014fa9cfab66c894a91d56f7ce000e39`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses a relocated SDK and a disposable MariaDB Unix socket with
networking disabled. It compares native preview, installed Debug and
Release, and a detached ordinary general archive client. The row fixture
covers exact decimals and binary data, NULL versus empty text, column
snapshots, alias clear, invalid row and dimensions, pending-result
preservation, detached results, transaction rollback and retry, and
ordinary execute after a batch row. The Connector/C trace observes ten
binds and executions with zero array-mode changes.

Forced allocations in the column-copy path and the row descriptor
path leave the previous batch and pending result usable, respectively.
The column test counts release of the completed partial string copy.
The previous ID-slice archive still runs its original fixture and denies
batch construction. The [bulk follow-up](runtime_2_mysqli_batch_bulk.md)
qualifies Connector/C array sizing and reset. Packed boxed execution
remains separate.
