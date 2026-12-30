# Runtime 2 Alpha release reconciliation

Doc Status: planning

The release branch merges the qualified v0.2 integration line
`60f03dbc033478f99c7867b30254f7f8967ec60f` with the v0.1.77 main
revision `3940141f8be319a8e3feeb748a0bef5628f5a390`.

The merge had 34 conflicts. It combines the current release notes
with the v0.1 changelog and carries the old collection-operation cross-reference
to the current traversal contract. The other 32 conflicts came from v0.1
launchers, generator and runtime code, tests, and version-specific documentation
that the active source tree had already retired. Those files and the 60 other
v0.1-only additions remain available through the main parent. This preserves
the historical toolchain and its behavior at that revision. The original
[v0.1.77 validation record](../release_0_1_77_validation.md) is also in this
checkout.

The Alpha implementation continues to use the current collection, process,
filesystem, namespace and type contracts. The corresponding active witnesses
cover typed map/filter, process lifecycle, checked snapshots, locks and host
path semantics. The full Alpha support matrix determines the published scope
for compiler and runtime behavior.

[Collections](../../collection_traversal.md#typed-map-and-filter) ·
[Process](../../stream_process_curl_modules.md) ·
[Filesystem](../../filesystem_module.md) ·
[Names and declaration identity](../../../compiler/docs/namespaces.md)
