# Linux source and notice evidence

Doc Status: planning

## Local Core package

A fresh host tools bundle built against an earlier Ubuntu x86-64 Core stage
passed 51 checks in `host-tools/SHA256SUMS`. Two independent offline scans
of that same tree produced byte-identical source inventories. The receipt
digest was `f45604a454e7be9a785a2c9b1afd32af54edcda3daa60e295230aa1246c769e5`.
The [offline checker](../../../../runtime_2/platform/linux/tools/README.md#reconcile-a-local-source-and-notice-inventory)
covered 19 copied or adapted files, ten bundled binary packages, ten package
copyright files, ten Ubuntu common license texts and two runtime source
notices. The common texts came from base-files. The libgcc-13-dev notice
came from gcc-13-base and the PHP CLI notice came from php8.5-common.

| Source package | Observed version |
| --- | --- |
| base-files | 13ubuntu10.3 |
| gcc-13 | 13.3.0-6ubuntu2~24.04.2 |
| glibc | 2.39-0ubuntu8.14 |
| llvm-toolchain-18 | 1:18.1.3-1ubuntu1 |
| ninja-build | 1.11.1-2 |
| php8.5 | 8.5.7-1+ubuntu24.04.1+deb.sury.org+1 |

The check rejected a missing bundled Clang record, a changed Clang input
digest, a missing Apache license text and missing or altered test source
members. The source descriptor fixture exercised a version with an epoch.

## Hosted verification

At 6ccd1d80 the [host tools replay](https://github.com/alexstanciu-1/simplecpp/actions/runs/52784161739)
passed on Ubuntu 24.04 x86-64 and ARM64 for both Core and Wide. Each
producer enabled source indexes, derived exact source names and versions
from the relocated package, and used APT to download those versions.
The offline checker matched each descriptor, member size and SHA-256.
Core fetched 283 MB and Wide fetched 285 MB on each architecture.
The job retains the inventory and receipt as text. It never uploads the
source archives or SDK.

The earlier local machine lacked matching PHP indexes. The hosted check
establishes availability for those four specific builds only. Archive
retention, independent signature review and the redistribution review of
the project and vendor inputs remain open. The detached targets have
separate inventories and require their own evidence.

## Frozen eb2d46ed source retention

The [joined workflow](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594)
produced four host source receipts and a separate [ARM64 target receipt](https://github.com/alexstanciu-1/simplecpp/actions/runs/52793520594/job/163412608800).
The hosted archives contain text evidence only. A second download using
isolated Noble, Noble updates, Noble security and Ondřej Surý PHP source
indexes matched every recorded member. No source was unpacked or executed.

| Scope | Source versions | Members | SHA-256 of sorted checksum list |
| --- | ---: | ---: | --- |
| Host tools, both architectures and profiles | 7 | 21 | `94d8d27bdafab4d81273b71d18c35ff927abce8acb151f4905f996f40fae297e` |
| Detached ARM64 Core and Wide | 15 | 44 | `6107b0eac5e0046d0e95581be120a5226d26b5f0c12a5a55385ac243c0588cec` |
| [Combined unique files](linux_sources_eb2d46ed.sha256) | 19 | 55 | `c492da0ac53629fb47ff496faa20a68373aa5ed519bb4b30374712c2d763eed4` |

For each host, match the archived manifest digest with `receipt_sha256`.
Collect `sources[].source_files` from the host receipts and the equivalent
source maps printed by the ARM64 job. Reject conflicting hashes for one
filename. Each subset lists file names in ascending order. Combine the two
lists with `LC_ALL=C sort -u` on whole checksum lines. To check a flat copy
of all files, run `sha256sum -c /path/to/linux_sources_eb2d46ed.sha256`
from its directory.

APT authenticated the source indexes. Separate checks compared uncompressed
index byte counts and SHA-256 against each signed InRelease, then verified
the exact version, file name, size and digest of all archive members.
The Ubuntu metadata matched the installed Ubuntu archive key. The PHP
index carried a valid signature from the configured PPA key. A second
PPA signature used a key absent from the local keyring and remains
unverified. These checks do not establish individual maintainer signatures.

The coordinator retained the sources, indexes and receipts privately on
WSL and verified both copied sets. This is a working copy. A durable
release archive, independent trust review and redistribution approval
remain open. Rebuild the inventory if an input or package revision changes.
