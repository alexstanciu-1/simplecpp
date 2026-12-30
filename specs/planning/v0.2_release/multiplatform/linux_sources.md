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

## Open evidence

The local APT index lacked the installed versions of php8.5-cli and
php8.5-common. This machine had no configured source indices or matching
source archive collection. No real source archives or signatures were
verified. Exact package retention, authenticated source availability and
review of project and vendor notices remain open. The ARM64 and Wide
assemblies need fresh qualification with the expanded manifests.
