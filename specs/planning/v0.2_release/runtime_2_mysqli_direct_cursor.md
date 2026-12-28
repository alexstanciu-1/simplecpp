# Runtime 2 direct typed mysqli cursors

Doc Status: planning

The opt-in mysqli generation adds `mysqli::open_typed_cursor(sql, layout)`
and `db_open_typed_cursor` to the verified opaque archive. It retains the
installed prepared typed-cursor symbols and carrier. The authored shared
cursor owns the connection reservation and controls when a row becomes
visible, when to drain the current and subsequent result sets, and how
cursor diagnostics update the connection. Closing the connection
interrupts all aliases with the native streaming diagnostic.

The Connector/C adapter uses the original counted SQL and
`mysql_use_result`. A row borrows its counted Connector/C cells until the
next advance or close. The string getter copies the authoritative byte
length into a normal owned string. Before a row is published, the adapter
decodes signed integers with whole-cell and range checks, including BIT
values in unsigned big-endian byte order. Floating conversion checks
finite `strtod_l` output, errno, and the complete server byte length with
the C numeric locale. The adapter reserves its private reader before
sending SQL and acquires the numeric locale on the first non-null floating
value for that cursor. It releases the locale with the reader. Preview
caches the locale for its process lifetime. The source-level locale
failure uses existing guarded cleanup and the preview diagnostic.

The installed and native fixture compares binary and NULL slots, signed
limits, rejected plus signs, whitespace, NUL and trailing numeric bytes,
BIT overflow, finite and overflowing or underflowing floats, query and open
errors, midstream server failure, early-close error, multi-result drain,
and alias invalidation. The native run uses the frozen direct reader.
Runtime 2 uses the same operations with typed extraction locals, because
the installed PHP parser currently rejects the frozen nominal cast
syntax. Both produce the identical trace with 31 acquired and freed direct
results, zero buffered calls and zero statement stores.

Base `71765208a5ed2c96faab3011dd7ea429c282b4e3`. Library generation
`5131bb88d2ec3aa2e7cc1081152825a924dd2ee2d576eccf3666df8cc27afa5d`,
archive `6cd14f327da28a563b594e395a86701def1cb77404574e29408339820b505ea9`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses a local MariaDB Unix socket with networking disabled. It checks
normal debug and release execution, exact archive loading, and a forced
locale failure with the native diagnostic and a successful retry after
drain. A detached consumer uses the general archive signatures.
The linked client needs only `libmariadb.so.3` and libc. The locale calls
are available at `GLIBC_2.3`. Dynamic rows, cursor
`next` and retained input slots are separate work.
