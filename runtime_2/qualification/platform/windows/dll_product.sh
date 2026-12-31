#!/usr/bin/env bash
# Focused PE publication check on a Linux host with Clang and LLD.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
cd "$work"
echo '__declspec(dllexport) int sample(void) { return 7; }' > sample.c
echo '__declspec(dllimport) int sample(void); int entry(void) { return sample(); }' > app.c
clang --target=x86_64-pc-windows-msvc -ffreestanding -c sample.c app.c
linker=${LLD_LINK:-/usr/lib/llvm-18/bin/lld-link}
"$linker" /dll /noentry /nodefaultlib /out:sample.dll /implib:sample.lib sample.o
"$linker" /entry:entry /subsystem:console /nodefaultlib /out:program.exe app.o sample.lib
php "$here/dll_product.php"
