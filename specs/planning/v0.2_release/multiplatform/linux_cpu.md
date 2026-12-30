# Linux desktop CPU qualification

Doc Status: planning

## What the checks establish

Linux uses `x86-64-v2` and `armv8-a` in the installed SDK descriptor.
`Sdk_Target::driver_flags()` supplies the architecture to the independent
LLVM driver. The ordinary driver qualification checks the triple and linker
jobs. The Linux package qualification additionally observes Clang's actual
arguments for runtime IR objects, C support IR, and Debug and Release starter
objects and links. Installing a descriptor alone cannot establish these flags.

The host tools originate from Ubuntu and the PHP package provider. They
are prebuilt independently of the SDK descriptor. The producer checks
the host's reported features, ELF machine, declared x86 ISA requirements
and startup of the private tool binaries under QEMU Nehalem or Cortex-A53.
It executes the starters under the same model. Booting an older CPU model
exercises reachable code paths. It does not test every instruction, optional
ARMv8 extension or dynamically dispatched routine. A missing GNU ISA note
offers no assurance of compatibility.

Only the producer needs strace and QEMU. Raw process arguments stay on the
runner. The offline consumer still has no system toolchain. These are
qualification checks. The production shell launcher does not refuse
unsupported CPUs before starting PHP.

## Focused local evidence

A local Ubuntu 24.04 x86-64 rehearsal used earlier private Core packages
with the launcher from `fccf51db`. It traced four Debug and three Release
LLVM object jobs plus a link per mode, each with `-march=x86-64-v2`.
Both starters ran under Nehalem. The private Clang, llvm-ar, LLD and Ninja
started under the same model. All five tools including PHP declared
`x86-64-baseline`. Ubuntu QEMU 8.2 failed internally reading
`/proc/self/maps` even with `/bin/cat`, so PHP startup on that model remains
unverified. The check reports this emulator failure separately.

A cross-built ARM64 Release starter used `-march=armv8-a` for three objects
and its link. The starter and a separately edited Debug executable ran under
Cortex-A53 emulation. Altered traces with a missing, native, higher or
additional CPU selection failed. Incomplete host feature lists failed for
both architectures. A small C-to-IR and IR-to-object witness exercised the
publisher trace parser. The joined Core and Wide publishers and native ARM64
tools still require hosted qualification. In `fccf51db` the cooperative
adapter build in `runtime_2/publish_cooperative.php` specifies only its
triple and needs the SDK CPU flags before the publisher check can pass.
