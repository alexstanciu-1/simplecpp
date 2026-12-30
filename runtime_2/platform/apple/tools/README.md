# Private macOS package qualification

Use a native Apple Silicon macOS 15 producer with Xcode 16.4 selected,
Python 3.12 and Homebrew PHP 8.5, llvm@18, ninja, coreutils, pcre2,
fcgi and mariadb-connector-c. The hosted check uses the PHP setup action
and records the installed package and interpreter version. A separate
checkout can provide the exact joined revision being tested.

```sh
bash runtime_2/platform/apple/tools/qualify.sh "$checkout" "$fresh_directory"
```

The script uses the ordinary boxed Wide installer with cooperative async
and threaded workers. To add the tool payload to a different fresh
disposable native Core or Wide stage, run the following command once.

```sh
python3 -B runtime_2/platform/apple/tools/bundle.py "$sdk"
(cd "$sdk" && /usr/bin/shasum -a 256 -c SHA256SUMS)
env -i PATH= HOME="$HOME" "$sdk/scpp" doctor
```

The producer preserves the original compiler and SDK generation. It
installs shell entry points for `scpp` and `scpp-selector` and puts PHP,
Clang, llvm-ar, Ninja, compiler-rt and their private library closure under
`host-tools`. PHP starts with `-n`. The launcher selects its private tool
directory for the compiler. Xcode's developer SDK and linker, Apple
frameworks and system utilities remain external.

Wide adds a separate `host-tools/runtime` directory. Its manifest records
each native service's direct dylib followed by its transitive dependencies.
A deployed Wide executable can carry that directory as `lib` beside the
actual executable. Copy the executable bytes, resolving the development
build symlink. The host SDK need not accompany the deployed app.

The producer rewrites private load paths and applies ad-hoc signatures.
Tool and runtime manifests identify package versions, hashes, system
dependencies and notices. Keep the archive and all generated binaries
local during qualification. Checksums cover accidental changes within a
trusted transfer. Signatures here confer no distribution identity.
Redistribution review, source obligations, Developer ID signing,
notarization and independent clean-host testing remain open.

The [SQLite dedication](https://sqlite.org/copyright.html) is recorded
from the installed public header when the keg lacks a separate notice.
For Tidy 5.8.0 the producer can set `SCPP_TIDY_NOTICE` to a local copy of
[the matching upstream text](https://github.com/htacg/tidy-html5/blob/5.8.0/README/LICENSE.md).
The hosted producer supplies this file and the bundler verifies its pinned
SHA-256 before copying. The consumer never needs to retrieve notices.
Review `review.missing_notices` in the host manifest before using any new
input versions.
