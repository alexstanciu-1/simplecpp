# Runtime 2 R05 Core fields in source libraries

Doc Status: planning

This focused WSL replay starts from joined
`1d05c572d`. The [preview's base publication](../../../runtime/metadata/publication.json)
lists only `numeric` as a public module. The default CMake preset leaves the
[optional module switches](../../../cmake/RuntimePublication.cmake) off.
The [standard SDK publisher](../../../runtime_next/string/package.php)
also installs canonical text, collections and the implicit fields library
as SDK providers. The [R05 preview results](r05_results.md) record the
separate Core and twelve-module Wide generations. Private cooperative and
boxed catalogs are independent of those public module selections.

The Runtime 2 stage already publishes numeric declarations and stages
canonical text, vector and hash. Running `publish_fields.php` installs the
existing fields archive and selects its roles. At the joined pin this
selection was visible to applications, but an ordinary source library built
through the public launcher diagnosed `Unknown function: explode`. The
preview's standard collections loader supplies its selected fields package
to both application and library sessions.

Source-library preparation in the installed launcher now uses the same
verified fields archive and existing source role aliases as the main
application. Its published archive carries the exact required fields and
collection generations. The trusted SDK publishers retain their existing
dependency selection. Selecting fields in a source library does not grant
the application-only worker provider or optional public modules.

The [focused installed qualifier](../../../runtime_2/qualification/fields/library.py)
creates a fresh default catalog, relocates the installation and runs a
generic copy plus a fields-dependent source library. It publishes the same
library, removes its source from the original path and replays the client
from a detached archive in debug and release. It checks interface and
artifact hashes, source-only LLVM manifests, the expected library link
inputs, and libc-only linkage. A corrupt library artifact and a valid but
different selected fields generation both reject before running. Restoring
each exact selection recovers the existing client. Republishing fields
reproduces its original pin. An explicit numeric request passes and an
unselected filesystem request fails.

The unchanged R05 `library_clients.py` source program also matched its
expected output with a source dependency and with a detached archive
in the relocated stage. The selected fields pin was
`58196e776f79d04006f6496c683658e83ee1dd784600b76bbb4cc62878461bc3`.
The focused generic and fields library pinned it in generation
`d3c8579898f05f63bef9e85ef8a7d975309f402080e85b9f7148acc9dbce2a18`.

Wide remains a separate selection. In particular the R05 queue report
requires the explicit filesystem package as well as the implicit fields
roles it uses for parsing. The Core installation rejects that module
request. The full Core, Wide, and language-flavor qualification matrices
remain separate from this WSL slice.

## PHP hex decoding

The fields publisher can supply PHP `hex2bin(string)` through its
ordinary `decode_hex` export. The authored decoder handles both ASCII
hex cases and delivers the existing falseable string carrier. A
successful empty input produces an empty string. An odd count or
invalid byte produces ordinary false, even after a valid prefix.
A fields generation without this optional export still binds its
previous Core roles.

The [focused hex qualifier](../../../runtime_2/qualification/fields/hex2bin_check.py)
replays all 256 byte values, mixed-case input with embedded NUL in the
decoded result, and false cases that preserve the destination. Installed
Debug and Release match the native C++ and LLVM preview output, with
no native application sources or adapters. The Core fields interface
pin is `3b3692903ba720463f0c857789acc558c477b69f3052d1c76d5976eea13276a5`
and the packed-history pin is
`c6f153f945dbd10737754450a00160f852f9cb3345b976ad9eef6436ba335ad9`.
Both profiles use the existing target facts and ordinary result ABI.
