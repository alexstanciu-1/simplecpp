# Runtime 2 FastCGI implementation

Doc Status: planning

The published contract is [Optional Linux FastCGI host](../../fastcgi_module.md).
The implementation splits the single-threaded listener and exchange policy
from the Linux socket and libfcgi calls. The authored provider will own the
listener's busy state, exchange lifetime, request snapshot and response staging.
The host adapter owns the C request object and exposes parameter and stream
access while that object is live. LLVM lowering will use the existing shared
owner and readonly managed record layouts for the public handles and snapshot.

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

The isolated staging throws `Exception` with the preview's messages. The native
preview throws `ValueError` for validation. A direct `new ValueError` test in
the installed Runtime 2 profile hit a PHP type error in constructor preparation.
Typed diagnostic parity needs to be resolved before claiming the FastCGI error
surface. The installed FastCGI provider and application-facing publication still
need to be wired and qualified.
