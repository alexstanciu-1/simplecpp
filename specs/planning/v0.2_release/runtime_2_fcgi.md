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
qualification. Provider publication and tests against the composed stack through
the installed launcher are pending.
