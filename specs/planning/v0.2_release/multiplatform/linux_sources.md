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
