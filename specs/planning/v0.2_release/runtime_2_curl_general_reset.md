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
