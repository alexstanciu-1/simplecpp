#!/usr/bin/env bash
# Build the isolated candidate from the repository root. Publish immutable generations.
set -euo pipefail
mode=${1:?cpp or llvm}
package=${2:?destination}
sdk=runtime_next/string
mkdir -p "$package"
work=$(mktemp -d "$package/.build.XXXXXXXX")
trap 'rm -rf "$work"' EXIT
export SCPP_COMPACT_BUFFER=1
php "$sdk/publish.php" "$mode" "$work" "${3:-$sdk/src}" "${4:-$sdk/provider.json}"
flags=(-O2 -MMD -std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -I"$sdk")
if [[ ${SANITIZE:-0} == 1 ]]; then
    flags+=(-fsanitize=address,undefined -fno-sanitize-recover=all)
    if [[ $mode == llvm ]]; then sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$work/storage.ll"; fi
fi
for file in "$work/"*.cpp; do
    clang++ "${flags[@]}" -c "$file" -o "$file.o"
done
if [[ $mode == llvm ]]; then
    clang++ "${flags[@]}" -c "$sdk/boot.cpp" -o "$work/boot.o"
    clang++ "${flags[@]}" -Wno-unused-command-line-argument -Wno-override-module -c "$work/storage.ll" -o "$work/storage.o"
fi
if grep -E "scpp/(string|carriers|exception|vectors)[./]" "$work/"*.d; then echo "High-level SDK dependency in boot closure"; exit 1; fi
mkdir "$work/sdk"
clang++ -I"$work" "${flags[@]}" -c "$sdk/llvm_client.cpp" -o "$work/client.o"
cp -r "$work/scpp" "$work/sdk/"
ar rcs "$work/sdk/provider.a" "$work/"*.o
cp "$work/string.hpp" "$sdk/boot.hpp" "$work/sdk/"
php "$sdk/package.php" publish "$package" "$work/sdk" "$mode" "${4:-$sdk/provider.json}"
