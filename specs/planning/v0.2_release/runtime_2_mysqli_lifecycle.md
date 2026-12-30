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

## Hosted R05 replay at `25f016463`

A private Wide SDK copy verified all 342 compiler inputs at
`25f016463b5b342443a12756f85503520b0f69da`, with compiler input digest
`e8caec29da9816103cc84f9e9bf2eb6e5323b67a487d8ab18b657c392fd00b8d`
and catalog digest
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The selected MySQLi publication was
`7ea8fd60bbc8826b3c57f0defe6e3466eb5c09af53c4da60945d19bf4af17a01`,
with archive
`27d488928d7bad53cbc815de07339073752cf804668627af27a6a154422e3b59`.
Ubuntu 24.04 provided MariaDB 10.11.14 and `libmariadb.so.3` with SHA-256
`e49b3fd1d0a50ecf857ec2929e96cbcab0a7e50688ff1e4bddf45575efe0929a`.

The ordinary launcher built the unchanged [public lifecycle](../../../runtime_2/qualification/mysqli/main.phs),
[typed stream](../../../runtime_2/qualification/mysqli/typed_cursor.phs),
[boxed execution](../../../runtime_2/qualification/mysqli/boxed_execute/main.phs),
and [retained boxed parameters](../../../runtime_2/qualification/mysqli/boxed_retained/main.phs)
witnesses in Debug and Release with the provider authoring directory
detached. All eight executions matched their expected traces. Both modes
emitted LLVM IR, selected the pinned MySQLi and fields archives, and linked
`libmariadb.so.3` and libc. The manifests had no application C++ input,
support source, or adapters.

A separate connection probe exercised PHP `new mysqli` and general
`db_connect` against the same socket before startup, after shutdown, and
after restart. With the service absent, the PHP object reported connection
error 2002 and the general carrier reported a failed connection with an
error message. Once the service was available, the same built programs
connected, fetched two rows, closed the connections and still read the
buffered result. The application executable and LLVM manifest digests
stayed fixed in each build mode.

The disposable server used a private data directory and Unix socket. A
SQL query verified `@@skip_networking` was enabled. Both stops exited
cleanly and removed their socket and PID file. The restarted server used
the same data directory and still held a marker inserted before shutdown.
This replay used WSL. The final frozen archive still needs
its fresh receiving-OS replay.

[SDK attestation](/tmp/scpp-r2-mysqli-25f.lwx51UP7/sdk-attestation.json) ·
[Hosted driver](/tmp/scpp-r2-mysqli-25f.lwx51UP7/hosted.py) ·
[Hosted and recovery trace](/tmp/scpp-r2-mysqli-25f.lwx51UP7/hosted.log) ·
[Initial server log](/tmp/scpp-r2-mysqli-25f.lwx51UP7/db/initial-server.log) ·
[Restart server log](/tmp/scpp-r2-mysqli-25f.lwx51UP7/db/restart-server.log)

## Hosted Wide recovery refresh at `48ccf3c48`

The existing service-recovery witness passed in Debug and Release on a
private Wide copy at exact `48ccf3c489b279e5936241cfec5e9b180c25b47c`.
The supplied and relocated stages verified all 342 compiler inputs at
`836e56ab18a5194c4fe7583d261db74297b5afd25411920e583af64ad6b8ba91`
before and after the replay. The ordinary launcher selected LLVM 2 and
used MySQLi publication
`fcc51d7851814ad8f9886cba9a2dec40f99dd3426800eb4af4bf8cae7b04ea91`
with archive
`e387c770d07da91176ff1b701c921fd7e1ce006a27157ed3c03541f7a09ef2f8`,
plus the pinned Fields archive. The MySQLi authoring sources were parked
in the private SDK while building. Both application manifests contained
only LLVM sources and pinned archives, with no application C++, support
sources, bindings, helper calls, or fallback. Both executables directly
needed libc and `libmariadb.so.3`. The Connector/C digest matched the
previous WSL replay.

The same built programs reported PHP connection error 2002 and a failed
checked result before startup, between shutdown and restart, and after the
final shutdown. Both reported `recovered|2|closed` while the service was
available, including after restart. A marker written in the disposable
data directory survived the restart. Both MariaDB 10.11.14 processes
verified `@@skip_networking`, exited cleanly and removed their socket and
PID file. The two executable and LLVM manifest digests were stable.

This replay ran only the previous driver's service-recovery probe. It
used existing local MariaDB server, initializer, admin and client tools.
The sandbox denied a private Unix socket bind, and the authorized local
replay succeeded. The fresh receiving-OS replay remains a separate gate.

[Attested Wide stage](/tmp/scpp-r2-mysqli-48c.SqYc4cxE/sdk-attestation.json) ·
[Disposable driver](/tmp/scpp-r2-mysqli-48c.SqYc4cxE/hosted.py) ·
[Recovery and warm artifact trace](/tmp/scpp-r2-mysqli-48c.SqYc4cxE/hosted.log) ·
[Initial service log](/tmp/scpp-r2-mysqli-48c.SqYc4cxE/db/initial-server.log) ·
[Restart service log](/tmp/scpp-r2-mysqli-48c.SqYc4cxE/db/restart-server.log)
