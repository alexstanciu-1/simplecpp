# Runtime 2 mysqli scalar retained-slot publication

Doc Status: planning

The opt-in mysqli publisher installs PHP `mysqli_stmt::bind_param` with named
int, float, and string locals. The string role also accepts the existing
`b` binding code. Each successful bind stages an independent table of
proven caller addresses before replacing the statement's previous table.
An execute snapshots the scalar words and borrows canonical counted text
through a compiler-generated synchronous view. The C adapter does not read
the string owner's layout. It captures the current values before discarding
a previous result and uses Connector/C for parameter binding and execution.

Preparation uses the existing
[`Bound_Slots` proof](../../../compiler/04_analyze/prepare/bound_slots.php).
The installed alias supplies the original freshness claim for the
verified prepare result. An exact payload extraction, a result guard,
ordinary non-retaining statement calls, and readonly diagnostic reads are
valid observations. Publishing either handle, using an alias as the
retaining receiver, using a temporary, or binding a slot with shorter
scope still fails. The compiler builds the transient slot table in the
call frame and restores the stack after the table is copied. The archive's
raw pointer bridge is denied through direct catalog lookup and detached
archive lookup.

The authored connection registry keeps a weak reference alongside each
Connector/C statement token. Explicit statement close and connection close
can both clear the slot table at native statement invalidation. The
registry remains non-owning. Final release of a statement also clears
its table. The C adapter borrows string data for the duration of a
synchronous execute only.

## Focused WSL evidence

The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses the normal `publish_mysqli.php --activate` in a relocated SDK and
a disposable MariaDB Unix socket with networking disabled. The standard
profile remains opt-in.

The ordinary publisher reproduces the private proof's generation
`dc1b29c5948e43220bae72216421356b8e8f0b0bc8fe5334699e638c0be79186`
and archive `178be90acc70525d8582997eec7c2ae6701fc617b0363b129cc477c19e6026a2`.
The native and installed debug and release executions matched on current
integer, float, binary and empty text values, invalid-rebind rollback,
valid rebind, duplicate-key failure and retry, and explicit and
connection close. The application links the exact archive with
Connector/C and libc. Its manifest contains no native application
sources, support sources, wrappers or fallback.

Two Runtime 2 allocation-denial probes fail during retained-table
replacement and execute capture. Source `finally` observes the previous
pending result and successfully retries with the old slots' updated
values. Each probe reports one released retained table before connection
close, two acquired and freed captures, and one allocation denial.
A previous ordinary generation denies `bind_param` and the private
address bridge remains uncallable from source.

The activated archive also passes the existing installed lifecycle,
prepared result, prepared and direct cursor, rollback and historical-pin
checks. The preceding direct-cursor pin still builds its original client
and denies `bind_param`.

Mixed boxed bindings and packed `db_execute` remain separate. The
retained-slot table and archive bridge stay compiler-owned.
