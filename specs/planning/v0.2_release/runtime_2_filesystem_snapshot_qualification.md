# Runtime 2 filesystem snapshot qualification

Doc Status: planning

The opt-in Linux x86-64 filesystem archive exposes the published
`fs_read_snapshot(path, expected_mtime, expected_size): result<string>`. The
authoring boundary borrows the path and accepts the two signed words by value.
The provider uses the existing ordinary tagged text result. [Filesystem
contract](../../filesystem_module.md)

The publisher checks stat geometry, identity offsets, open flags, errno and
libc signatures against the target headers with a compile-only C witness.
The new private facts advance the target metadata digest and therefore the
Runtime 2 target ABI fingerprint. Regenerate staged archives against those
facts. Filesystem publication still requires the staged opt-in publisher.
[Host ABI witness](../../../runtime_2/filesystem/snapshot_abi.c)

The installed qualification builds consumers with the provider sources detached.
Its manifest identifies the exact ordinary archive and canonical text. The C
test witness wraps host calls and allocation after compilation. The fixture
exercises all ordinary error stages, one close per acquisition, byte-exact
results, and an unchanged extraction destination on failure. Native and
Runtime 2 traces match for those cases. [Qualification
runner](../../../runtime_2/qualification/filesystem_snapshot/check.py)

An injected allocation failure during either append or after close during
extraction preserves the previous destination, executes the source finalizer,
and bypasses the source `catch (Exception)`. Runtime 2 releases the heap prefix
on a denied subsequent append and the heap result on a denied extraction.
The native preview reports `std::bad_alloc` at process exit. Runtime 2 uses
its existing terminal `allocation_failed` diagnostic.
