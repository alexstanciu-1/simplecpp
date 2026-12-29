# Runtime 2 general curl reset

Doc Status: planning

The explicitly activated curl package exposes
`curl_request_reset(curl_handle): result<bool>` under ordinary general API
selection. The archive uses the existing readonly opaque handle slot and
checked Boolean result. The existing PHP `curl_reset(curl_handle): bool`
shares the same authored owner reset. A live reset clears stored options,
including headers and URL, the cached response and diagnostics for all
aliases. An already-closed owner returns the existing checked error and
updates its shared diagnostics. Detached responses remain readable.

## Focused WSL evidence

Base `b0e984167d27e6fd054b16c538ab0804714b7333`, interface
`c35ce7c0c9a135c11fa641fd4d1ea74cd99457b2352642f58ab5a1cd56657857`,
archive `02a8a214737216bd3a7ecbe25cb07105be33083d59b8db5105b28af11792f7aa`.
The [installed qualifier](../../../runtime_2/qualification/curl/reset/check.py)
compares cross-source-unit calls against the native preview using a local
HTTP receiver. Relocated Debug and Release match alias reset, diagnostic
clearing, required URL reconfiguration, cleared request headers, detached
response lifetime and preservation of the prior Boolean destination when a
closed alias fails reset. The executable links the selected curl archive,
system libcurl and libc.

The native adapter observes the cache with the published information query.
The installed qualifier separately republishes a disposable generation with
a private owner observation before and after the same general reset. It
observes one populated cache being cleared in Debug and Release and
preserves the export inventory. The public information roles remain gated.

The immediately preceding header-list generation
`ed9db4f2c7a5ab2024badbc21ddf208d629e0b0e587ca60766a698596d01f4a7`
continues to install and execute its typed headers and PHP reset.
It denies the general reset role. Re-selecting the new pin recovers the
warm consumer. The boxed option dispatch remains separate.

## Hosted R05 replay at `5ac366ccd`

A private Wide SDK verified all 342 compiler inputs at
`5ac366ccdc68eb71d0cb92128dce19b4095d9a55`, with compiler input digest
`69da7bd28d2278ae2d46d28b5f85a4605acb843dcd5442dd873b361986b0c89c`
and catalog digest
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
It selected Curl publication
`26c116327492a823924dc659aead48690d8e54966b6dce9cc85ff9947cc0f8bc`,
archive `94ccf04bc0127e612b0d3a321d485619037ed1fea7815a30113a560de092af60`.
The SDK pins matched again after the qualification run. Ubuntu 24.04
provided `libcurl4t64` version `8.5.0-2ubuntu10.18`, with the selected
`libcurl.so.4.8.0` digest
`7b4680ef54565a86fde619078f6071035cc36cfadec7e198ce5904c95cf12526`.

The existing [transfer qualifier](../../../runtime_2/qualification/curl/transfer/check.py)
passed with `--loopback` in Debug and Release. It detached the provider
sources, observed the nine expected requests per mode, and verified
redirect and HTTP status handling, the PATCH and binary POST bodies,
forced and empty POST, and reset to GET. The same run passed detached
transfer, rollback, cleanup counters and invalid metadata checks.
Both hosted builds emitted six LLVM inputs and selected the verified Curl
and fields archives with `libcurl.so.4` and libc. The same-profile literal
control linked libc alone. The manifests had no application C++ input,
support source, or fallback adapters. The hosted Release executable had
SHA-256 `5f233bd2656f0829949c572709ccc4e8b5504fd53001920489e27f78c5823046`
and its LLVM manifest had SHA-256
`6383191b9bb2215c85fc3411d9f239e474874d8549c4f3393c948cfeb615c99d`.

A separate installed probe started and restarted a disposable HTTP server
on the same loopback port. With no listener, both modes reported Curl
code 7 and preserved the prior counted response. Both modes recovered
HTTP 200 and a counted binary response at each startup. After each
shutdown they observed code 7 again. The recovery executables and LLVM
manifests kept their hashes throughout. Both test runs used a private
network namespace with only loopback and no routes. The final clean
receiving-OS replay of the release archive remains open.

[SDK attestation](/tmp/scpp-r2-curl-5ac.POFYsWzM/sdk-attestation.json) ·
[Qualifier and wire trace](/tmp/scpp-r2-curl-5ac.POFYsWzM/qualifier.log) ·
[Debug and Release artifacts](/tmp/scpp-r2-curl-5ac.POFYsWzM/artifacts.json) ·
[Recovery driver](/tmp/scpp-r2-curl-5ac.POFYsWzM/recovery.py) ·
[Recovery trace](/tmp/scpp-r2-curl-5ac.POFYsWzM/recovery.log)
