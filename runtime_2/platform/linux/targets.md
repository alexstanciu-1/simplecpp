# Optional Linux ARM64 target on x86-64

This optional extension builds on the [private host package](tools/README.md).
The native package remains usable without the additional sysroot.

A producer with Ubuntu's `gcc-aarch64-linux-gnu` and
`libc6-dev-arm64-cross` can produce a separate ARM64 Core target archive beside the native SDK.
The x86-64 host package is usable before installing this target.

```sh
bash runtime_2/platform/linux/tools/package.sh --with-linux-arm64 /tmp/linux-dual
cd /tmp/linux-dual
sha256sum --check SHA256SUMS
tar -xzf scpp-linux-x86_64-core.tar.gz
tar -xzf scpp-linux-arm64-target-core.tar.gz
./scpp/host-tools/manage-target add ./linux-arm64
./scpp/scpp targets
./scpp/scpp doctor --target=linux-arm64
./scpp/scpp new demo
./scpp/scpp build demo
./scpp/scpp build demo --target=linux-arm64 --release
```

The helper uses the bundled PHP binary and needs write access only to
`scpp/targets/`. Supply a trusted, unpacked target directory after verifying
the archive. A checksum detects accidental changes. The test archives have
no external signature.

The helper checks the compiler and native catalog identity, stages only
listed files, and verifies their hashes before selecting the new generation.
A failed check leaves the previous selection active. `manage-target rollback`
exchanges the last two successful generations. `manage-target remove`
deselects and removes both generations, including their sysroots. Removing a
target leaves existing project products intact. Use target-specific clean
before removal to discard them. Readers share a directory lock during foreign
compilation. Updates and removal take the exclusive lock and replace the
selection file atomically.

The selector uses
the native installation. Arguments after `--` belong to the application.
Native builds retain `build/debug` and `build/release`. Foreign products and
caches use `debug-linux-arm64` or `release-linux-arm64` under `build/` and
`.scpp/`. Use `scpp clean demo --target=linux-arm64` to remove only that
target's managed outputs. Foreign `run` and `test` are refused.

The private sysroot supplies the ARM64 startup objects, C runtime link inputs,
system loader and GCC support files needed for generated LLVM IR. It includes
no development headers. The produced ELF uses the target machine's loader
and libc. Wide cross builds remain outside this package.

The target workflow publishes no binary artifacts. A native x86-64 runner
records the Debug and Release application digests. The native ARM64 runner
rebuilds the same applications with an emulated x86-64 package host. Only
after their checksums match does it run both applications outside emulation.
