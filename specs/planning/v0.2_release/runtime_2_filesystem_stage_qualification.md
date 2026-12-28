# Runtime 2 filesystem reservation qualification

Doc Status: planning

The opt-in Linux x86-64 filesystem archive exposes the published
`fs_stage(directory): result<string>`. The provider borrows the directory
string. It copies that prefix into a mutable template, preserving separators
and raw bytes, then uses `mkostemp` with `O_CLOEXEC`. The output is a canonical
owned pathname independent of the directory, temporary result and reserved
file. [Filesystem contract](../../filesystem_module.md)

The provider closes an acquired descriptor once before returning success.
Closing unsuccessfully or failing to acquire the owned result text triggers
one unlink attempt while the provider still owns cleanup. If that rollback
fails, the original error is preserved and the file may remain. After successful
result publication the file persists until the caller removes it. In particular,
a tagged allocation failure during the caller's subsequent `take` preserves
the prior destination and leaves the reservation; the native preview has
the same cutoff.

The qualification matches ordinary preview results and traces for relative and
absolute paths, directories reached through symlinks, raw pathname bytes,
existing-file controls, creation under different umasks, ordinary failures,
and concurrent exclusive reservations. Allocation failure before publication
runs the source finalizer with the old destination, bypasses the typed catch,
and retires the file. The native preview performs two provider allocations
after close and reports `std::bad_alloc` on failure. Runtime 2 needs one provider
allocation after close and uses terminal `allocation_failed`. Each also has
a later caller-extraction allocation. [Qualification
runner](../../../runtime_2/qualification/filesystem_stage/check.py)

The compile-only publisher witness checks the GNU libc `mkostemp` declaration
and the reused close-on-exec, close and unlink facts. The new private declaration
advances the Runtime 2 target fingerprint. Regenerate staged archives against
the new target facts. The selected filesystem profile remains opt-in.
[Host ABI witness](../../../runtime_2/filesystem/stage_abi.c)
