# Runtime 2 installed v5 curl information

Doc Status: planning

The existing curl publisher picks the information source only when the
selected SDK already uses the opt-in materialized v5 profile. It continues
to require explicit curl activation. The v5 package composes the prior
lifecycle, typed options, header-list and reset operations with three
information exports. The stock package still exports the same typed surface.
Boxed option dispatch remains separate.

The general query returns a checked mixed value. The selected PHP query
returns a mixed integer, string or false. Its one-argument form builds the
preview's ordered eight-key table. Both surfaces read the cached response
shared by aliases. An unknown selector on a cached response sets code 43
with `unknown curl info selector` and invalidates the cache. A missing
response takes precedence and reports `no curl response available`. Failed
transfer, reset and close clear the cache. Returned snapshots and earlier
owned values survive invalidation. The query requires no additional libcurl
operations.

The three signatures reuse `ordinary-opaque-record-v1`, the readonly opaque
handle, `boxed-table-archive-v1` and `authored-result-mixed`. The ordinary
archive loader checks the SDK's canonical scalar ABI and collections pin.
No new carrier geometry is needed.

## Focused WSL evidence

Base `41ce3d1e75f231e1d7a8eff91466d440c1313f42`. The v5 interface
`25a5bef9addb1be083031aeeeb85611d109767853827c166ff97e5353eb98e9b` uses archive
`8707eaa3545f71f28d5575aaa6b97bfa61f1242185d64961d37e732cc2da4825`,
collections `aec8fe32ecfcc8c1c80b48c1dc7e506c390c65cebb0f52eff281e69476a6a3bc`
and scalar ABI
`runtime_2-8f94d91841846e0ced8f5b9d975a754535918ea89d2042def370cc23d1144b36`.
The [qualifier](../../../runtime_2/qualification/curl/boxed_information/check.py)
compares native preview to relocated installed and detached Debug and Release
consumers. It checks zero and empty values, typed table fields, key order,
shared diagnostics, binary response lifetime, failed checked assignment,
header-list use, reset and close. Application manifests link only the chosen
archive and use system libcurl and libc.

The earlier v5 typed package at
`57bae8e554d0b003c195431c105316abe595f0aab8465bb9ff18060638739bec` and the
previous stock package at
`c35ce7c0c9a135c11fa641fd4d1ea74cd99457b2352642f58ab5a1cd56657857`
retain their previous header-list and reset roles with their matching SDKs.
The newly published stock package is
`7526a783693337ba3315869cff755471c345786749ef141ddacb206627ae811d` and retains
that same inventory. It uses collections
`15cc22dae34325b3da943ec2353a57093141d1b2a9ea95d121c995400aede5ac` and scalar ABI
`runtime_2-fe9a29abd77abbef21cc7bf1ecfe4a5dc2a3eb309ec29660aa93aa950a68a83e`.
The loader denies cross-selection of stock and v5 archives. A malformed
information signature denies a warm client, and restoring the matching
interface recovers it.
