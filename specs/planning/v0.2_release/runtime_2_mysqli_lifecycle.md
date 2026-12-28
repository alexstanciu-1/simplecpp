# Runtime 2 mysqli connection and query candidate

Doc Status: planning

The staged `mysqli` selection publishes PHP `new mysqli(...)` and the
general checked `db_connect(...)` at arities zero through six. It also
publishes query, character-set selection, shared close, connection and
command diagnostics, insert ID, affected rows and buffered result row
count. PHP member calls and readonly status properties resolve to the
same verified ordinary exports.

The [authored owner](../../../runtime_2/mysqli/lifecycle.phs) validates the
port and embedded NULs before opening a native handle. It keeps original
connection diagnostics independently of later command diagnostics. Aliases
retain the same owner, and explicit close ends that native connection once.
The [private C adapter](../../../runtime_2/mysqli/lifecycle.c) invokes
Connector/C using a counted SQL byte view. An owned `MYSQL_RES` keeps
buffered rows available independently of connection lifetime. The authored
query path stages that buffer until it has an owner and frees it if
publication fails.

The exact query carrier is `result_or_bool<mysqli_result>`. False indicates
a query failure. True indicates a successful command without a result set.
A SELECT with zero rows still returns an owned result. The ordinary archive
shares the existing tagged aggregate and opaque owner ABI. The loader
admits this carrier spelling only for the verified mysqli query signature.
Construction, methods and properties bind the selected nominal type. The
new fields are readonly archive reads.

MariaDB Connector/C 3.3.17 provides the local qualified Linux x86-64 ABI.
Publishing requires the Connector/C headers. The existing system companion
allowlist resolves the ELF SONAME `libmariadb.so.3` for the selected archive.
Application executables directly depend on libc and Connector/C. The
system Connector/C build also uses zlib, OpenSSL and libcrypto. The
publisher checks the native signatures and links and runs a connection
initialization and close probe.

[The follow-up candidate](runtime_2_mysqli_transactions.md) publishes
transaction operations and status. Remaining roles include prepare and
statement operations, batches, typed and dynamic cursors and boxed row
materialization. Buffered fetch and cursor-next need owned boxed
values. General execute accepts a boxed parameter list, and PHP bind_param
also needs the existing retained-slot confinement proof.

## Focused WSL evidence

Base `c11a3d149`. Staged library generation
`c6577a61d0c2c6e017ff2cc3bc86a0d3edcc07371738f9cd636c2b6ac0a1075b`,
archive `664a82260d3706a473e16077073e8148084233384022dcfca51a4ceb713a7feb`.
The [installed qualifier](../../../runtime_2/qualification/mysqli/check.py)
uses a private MariaDB 10.11.14 server with networking disabled. It compares
the preview and installed lifecycle, checks all connection arities with a
local Connector/C test double, and observes alias close, result lifetime,
empty SELECT, failed replacement and a staged buffer allocation denial.
A detached archive exercises true and false directly. Its generated
manifest contains the exact archive and qualified system companion with
empty native-source and helper lists. An unrelated Numeric app links libc.
