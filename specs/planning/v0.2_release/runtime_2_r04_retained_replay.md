# R04 worker reliability after retained frontend changes

Doc Status: planning

Focused WSL replay at `c8b76ce74547231b6ab5f8162f9686779419f6c8` with
Clang 18.1.3 and PHP 8.5. The private Core stage used provider archives
from the relocated Core installation. All 340 installed compiler and
launcher inputs matched the commit. The worker publisher and its sources
also matched that commit, and every installed package pin and archive
digest was checked. The Core inputs, catalog, generated profile, and
package attestation matched the separately staged fresh R01 Core SDK.

| Selected input | SHA-256 |
| --- | --- |
| Candidate compiler input map | `0183288770dc744bf35a27d360584dd81ba2197b323ca1e979d433c0aa8ad59d` |
| Core catalog before worker activation | `ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3` |
| Catalog after worker activation | `6fe811a01d38f4191f25b7dd206e26e65f0184380ce77aa59b1908889893afdf` |
| Generated compiler inputs | `e6556bf837cea0c2a5f625082b1ec9b4cb20aae67d85f43de0cdaf23d0ce66c9` |
| Worker publication | `726a3850674dc54449e7beba3a79ee68bbfd3ce43f52b6e9f7223e0c9b4bcc03` |
| Worker archive | `0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f` |
| Default fields archive | `57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e` |

The qualifiers independently republished the same worker archive and
moved its sources out of each installation before using it. The
ordinary executables used the installed LLVM link closure and libc.
The fault observers were built separately from the launcher products.
The source-level worker throw remained denied by the existing safety
check.

| Qualifier | Result in sleep and active modes |
| --- | --- |
| [Startup](../../../runtime_2/qualification/workers_threaded/check_batch.py), installed Debug | Both fixed-batch entry points passed. Denial of the second thread start preserved the prior result and staged grants. Retry reused the previously started thread, and shutdown joined each started thread once. Bounds, overlap, missing archive, and warm recovery checks passed. |
| [After join](../../../runtime_2/qualification/workers_threaded/check_join_delivery.py), installed Debug and instrumented observation | Completion was forced to 2, 1, 0. Errors 1 and 2 were released before the selection of submission 0, whose error was released after reporting. Denial of the 24-byte result allocation preserved `[99]` and the committed segment writes. |
| [Read-only text grants](../../../runtime_2/qualification/workers_threaded/check_text_grants.py), installed Debug and Release and instrumented observation | Counted NUL and heap text, overlapping readers, independent copies, late bounds and rebinding, partial startup retry, worker-copy failure and result allocation failure passed. Rejected write and unrelated-local edits preserved the executable. Recovery matched a fresh build. |

The default sandbox prevented LeakSanitizer from attaching after the
expected completion and cleanup transcript. A scoped WSL host rerun
passed with LeakSanitizer enabled for both observation harnesses.
ASan checked the instrumented LLVM inputs. The observer build also
enabled UBSan on its C inputs. The read-only text observer linked the
ordinary worker and fields archives. The after-join observer rebuilt
worker members with observation points and sanitizer instrumentation.

To replay from the repository root, use a verified installed Core SDK
with worker provider sources present and worker activation absent. The
qualifiers each work on a disposable SDK copy.

```bash
workers=runtime_2/qualification/workers_threaded
XDEBUG_MODE=off python3 -B "$workers/check_batch.py" "$core"
XDEBUG_MODE=off ASAN_OPTIONS=halt_on_error=1:detect_leaks=1 \
  python3 -B "$workers/check_join_delivery.py" "$core" --sanitize
XDEBUG_MODE=off python3 -B "$workers/check_text_grants.py" "$core" "$fresh_work" --leaks
```

[Stage attestation](/tmp/scpp-r2-retained-r04.kSnbDvId/stage.json) ·
[Startup log](/tmp/scpp-r2-retained-r04.kSnbDvId/batch.log) ·
[After-join log](/tmp/scpp-r2-retained-r04.kSnbDvId/join-lsan-host.log) ·
[Read-only text log](/tmp/scpp-r2-retained-r04.kSnbDvId/text-with-lsan.log)

The focused R04 witnesses passed. Release-wide and dev002 qualification
remain open.

## Exact installed worker replay

Use the already activated Core SDK from the reviewed product. The
qualifiers accept a detached SDK. The after-join qualifier recovers the worker sources and
publisher from the exact product commit into a disposable copy, requires
the rebuilt publication and archive to match the original, then removes
the worker sources before invoking the ordinary launcher. The text-grant
observer links against the selected archives from the detached installation.

```bash
XDEBUG_MODE=off python3 -B "$workers/check_join_delivery.py" "$core" \
  --revision "$PRODUCT" --work "$AFTER_JOIN_EVIDENCE"
XDEBUG_MODE=off python3 -B "$workers/check_text_grants.py" "$core" \
  "$TEXT_GRANT_EVIDENCE" --revision "$PRODUCT"
```

The receipt records the original SDK inventory, verified application
LLVM and archive inputs, and the five outcome traces for each mode and
wait policy. The observer uses AddressSanitizer on the rebuilt LLVM
inputs, leak detection, and UBSan on the C observer. Use an environment
that permits LeakSanitizer to inspect the process.

With the staged Core compiler and packages from `5177c87b2`, the
detached-copy run passed all four Debug/Release and sleep/active
combinations. The first submitted error was delivered after reverse
completion, the other errors were released once, and denial of the
24-byte result allocation left the caller's prior result and committed
segment writes intact. The SDK inventory stayed unchanged.
[Exact after-join receipt](/tmp/scpp-r2-r04-after-join.Us2iBVVc/verified/report.json)

The managed-text grant replay on the same detached Core passed in both
build modes and wait policies with leak detection. It verified startup
retry, independent worker copies, denied copy and result allocations,
and balanced retirement. All four rejected source edits per mode
preserved the warm executable and manifest. Restoring the original
source reproduced its executable and LLVM unit hashes. Warm recovery
and fresh replay also matched manifest hashes. The manifest differences
from the initial build were limited to input and inventory digests.
[Exact text-grant receipt](/tmp/scpp-r2-r04-text-grants.FXoz5hH0/final/report.json)
