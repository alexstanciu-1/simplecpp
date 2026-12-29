# Runtime 2 FastCGI implementation

Doc Status: planning

The published contract is [Optional Linux FastCGI host](../../fastcgi_module.md).
The implementation splits the single-threaded listener and exchange policy
from the Linux socket and libfcgi calls. The authored provider owns the
listener's busy state, exchange lifetime, request snapshot and response staging.
The host adapter owns the C request object and the current transport chunk and
exposes views while that object is live. Publication will use the existing
lowered shared owner and readonly managed record layouts for the public handles
and snapshot.

## Isolated WSL evidence

The adapter compiled with Clang C17 and `-Wall -Wextra -Werror` against
Ubuntu's libfcgi development headers version `2.4.2-2.1ubuntu0.24.04.1`,
extracted to a disposable directory. Its ELF dependencies are `libfcgi.so.0`
and `libc.so.6`. The local `cgi-fcgi` fixture exercised an idle poll, an
already bound pathname, two successive exchanges, environment enumeration,
an embedded NUL in the body and response, and both removal of the bound socket
and preservation of a replacement file at its pathname.

The authored response header staging passed an isolated Launcher fixture in
debug and release. It preserved duplicate `Set-Cookie` lines and header order,
rejected invalid names and values and case-insensitive reserved names,
preserved the previous headers on rejection, and added the default content
type and byte length. It also checked the status range and a duplicate Content-Type.

The session layer passed debug and release with a deterministic authored host
substitute through the staged LLVM 2 launcher. The fixture covered idle and
oversized absence, binary metadata and body delivery, snapshot survival after
reply, a busy close through an alias, rejection of a retired exchange through
an alias and a failed reply followed by successful listener close. The fixture
observed three finishes and three listener closes. It observed no managed
chunk copy for the oversized body. A separate real libfcgi adapter replay passed
following the split between reading and copying the body chunk.

The isolated staging throws `Exception` with the preview's messages. The native
preview throws `ValueError` for validation. The Runtime 2 configuration used
here has no `ValueError` constructor. The constructor lookup now reports an
ordinary source diagnostic on that input. Typed diagnostic parity still needs
qualification.

## Installed publication

`publish_fcgi.php --activate` verifies, builds and installs the FastCGI archive.
The ordinary general API selects the `fcgi` module. Exact record metadata
qualifies the request snapshot and its collection dependency. The nullable
exchange reuses lowering's nullable record layout and the two public handles
reuse the opaque shared owner layout. Host pointer and byte conversion is
private to the producer. The application manifest selects the verified archive
and `libfcgi.so.0` with no application C++ or fallback.

Publication `57c915ec72868acaecf51f93f8cca01a83aac6bf64afba463313ad462a5acd57`
uses archive `412e44d0f7f81fab27abc257a469b8539d650d66c9a897ac2ac4813378442916`
and collections `15cc22dae34325b3da943ec2353a57093141d1b2a9ea95d121c995400aede5ac`.
The [installed gate](../../../runtime_2/qualification/fcgi/check.py) runs
cross-source debug and release applications with the provider sources detached.
It checks binary bodies, mounted paths, query and header projection, duplicate
Cookie headers, rollback on a read through a retired alias, oversized-body drain,
explicit abandon, last-owner fallback, listener alias closure and path removal.
It also denies a missing general API grant and tampered snapshot field order,
and verifies recovery after restoring the generation.

## Native failure parity

The preview's validation errors use its private native `ValueError` class,
and transport errors use native exceptions. The installed provider now
uses Runtime 2's noncatchable diagnostic path for these fixed messages.
It runs source `finally`, unwinds retained listener and exchange owners,
and reports the diagnostic at entry. A normal exception raised by the
application still reaches its source catch.

Publication `af3b7dea2879db3d5041665b9734090a743e2dfda4c8f231603267e13c4c49ca`
uses archive `61c963723daf5859b770acc924a723288e5a94713056295f83eba279faf9cacd`.
The detached Debug and Release replay matches native for a relative socket
path, a retired exchange through an alias, a busy listener, an invalid
response status, and an injected write failure. The captured replies and
listener path removal also match. The previous publication still links.
The follow-up carries the syscall stage and errno out of the private Linux
adapter and formats the diagnostic in Simple C++. It uses the existing
noncatchable owned error transport and retains the public layout and signature.

Publication `05c9ba4c536f298858f0cce7c249fe298e88d066b411e6bb6efac0aa79275702`
uses archive `d17520177c507f754dc20bbba45767d4c2ec31bc15e292bbae4ceb78fc5c252b`.
Native and detached installed Debug and Release match for occupied bind,
an injected listen denial and socket cleanup, a poll failure followed by
successful use of the listener in `finally`, and interrupted poll with
ordinary absence and retry. The occupied file keeps its original bytes.
The exact fixed-message predecessor still links under the new launcher.

## Hosted R05 replay at `25f016463`

A private Wide SDK copy verified all 342 compiler inputs byte-for-byte at
`25f016463b5b342443a12756f85503520b0f69da`, with compiler input digest
`e8caec29da9816103cc84f9e9bf2eb6e5323b67a487d8ab18b657c392fd00b8d`
and catalog digest
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
The selected FastCGI publication was
`302ea46e2fbf9063438ea294784ae0b18523e5718df85632fb26ff449c135e5c`,
with the same native archive `d17520177c507f754dc20bbba45767d4c2ec31bc15e292bbae4ceb78fc5c252b`
and the installed fields archive.

The unchanged qualifier passed under the ordinary installed launcher in
Debug and Release with provider sources detached. Both modes emitted LLVM
IR and linked the verified FastCGI and fields archives with `libfcgi.so.0`
and `libc.so.6`. The application manifests had no native or support
sources and no adapters. Both modes passed binary request and response,
oversize, abandon, fault and cleanup cases. The installed selection also
rejected a tampered interface and built after restoring the generation.

A follow-up used the same executable for the missing and recovered service
cases. The `cgi-fcgi` client returned status 2 while the private socket was
absent. After starting the application, the same path served all four
expected replies. The listener removed the socket at shutdown, and the
next client attempt again failed with status 2. Both the executable and
its LLVM manifest kept their original hashes in each mode.

```bash
SCPP_FCGI_INCLUDE="$LOCAL_PACKAGE_PAYLOAD/usr/include" XDEBUG_MODE=off \
  python3 -B runtime_2/qualification/fcgi/check.py "$PRIVATE_WIDE_SDK" "$NEW_WORK"
```

The initial sandboxed run could build but received `Operation not permitted`
when binding the disposable Unix socket. A run with permission to bind
that local socket passed. The host supplied `libfcgi-bin` and `libfcgi0t64`
version `2.4.2-2.1ubuntu0.24.04.1`. The qualifier used the header from a
private extracted package only to build its C fault injector. The normal
launcher and service recovery run required no FastCGI development package.
The fresh receiving-OS replay of the release archive remains open.

[SDK attestation](/tmp/scpp-r2-fastcgi-25f.Me8RLodJ/sdk-attestation.json) ·
[Hosted qualifier](/tmp/scpp-r2-fastcgi-25f.Me8RLodJ/hosted.log) ·
[Recovery driver](/tmp/scpp-r2-fastcgi-25f.Me8RLodJ/recovery.py) ·
[Recovery log](/tmp/scpp-r2-fastcgi-25f.Me8RLodJ/recovery.log)
