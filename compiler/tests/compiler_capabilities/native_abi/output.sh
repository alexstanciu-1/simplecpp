#!/usr/bin/env bash
# Run from the repository root with scpp_abi_core, scpp_runtime and scpp_llvm_support built.
set -euo pipefail
export XDEBUG_MODE=off SCPP_COMPACT_BUFFER=1
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
sdk=$PWD/build/clang
clang++ -std=c++23 -stdlib=libc++ -O1 -fsanitize=address,undefined -Iruntime_next/native \
    runtime_next/native/decimal.cpp compiler/tests/compiler_capabilities/native_abi/decimal.cpp -o "$work/decimal"
# Some host libc++abi builds free length_error messages with a different
# allocator. Scope that workaround to the standalone exception probe.
if [[ ${1:-} == --libcxxabi-workaround ]]; then
    ASAN_OPTIONS="${ASAN_OPTIONS:-}:alloc_dealloc_mismatch=0" "$work/decimal"
else
    "$work/decimal"
fi
src=$work/runtime_next/src/core
mkdir -p "$src"
cp -r compiler "$work/"
for d in tools build runtime; do ln -s "$PWD/$d" "$work/$d"; done
cp -r runtime_next/{metadata,qualify.php} "$work/runtime_next/"
cp runtime_next/src/core/output.phs "$src/"
echo '{"name":"sdk-core","entry":"main.phs","sources":["main.phs","output.phs"]}' > "$src/module.json"
echo 'return check_output();' > "$src/main.phs"
cat > "$work/read.cpp" <<'CPP'
#include <unistd.h>
extern "C" ssize_t __real_read(int, void*, size_t);
extern "C" ssize_t __wrap_read(int fd, void* p, size_t n) {
    if (fd == 220 && n == 1) { *static_cast<char*>(p) = 1; return -1; }
    if (fd == 221) return n + 1;
    return __real_read(fd, p, n);
}
CPP
printf abcdefghijk > "$work/input"
for mode in cpp llvm; do
    php "$work/compiler/tools/lowered_ir.php" "$mode" "$src/module.json" "$work/$mode"
    units=$work/$mode/sdk-core
    if [[ $mode == llvm ]]; then
        sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$units"/*.ll
        inputs=("$units"/*.ll "$sdk/libscpp_llvm_support.a")
    else
        inputs=("$units"/*.cpp)
    fi
    clang++ -std=c++23 -stdlib=libc++ -O1 -Wno-override-module -Iruntime/generated/public \
        -fsanitize=address,undefined -fno-sanitize-recover=all -Wl,--wrap=read "$work/read.cpp" \
        "${inputs[@]}" "$sdk/libscpp_runtime.a" -o "$work/run"
    "$work/run" < "$work/input"
    echo "$mode checked read and publication passed"
done
reject() {
    printf 'use function scpp\\native\\libc\\read;\n%s\n' "$1" > "$src/output.phs"
    if php "$work/compiler/tools/lowered_ir.php" dump "$src/module.json" "$work/no" > "$work/error" 2>&1 ||
        ! grep -Fq "$2" "$work/error"; then cat "$work/error"; exit 1; fi
}
for type in int bool string; do
    reject "function check_output():int { \$b buffer<$type>; return read(0, \$b, 1); }" 'WritableBytes requires'
done
reject 'function check_output():int { $s = ""; return read(0, $s, 1); }' 'WritableBytes requires'
reject 'function denied(const buffer<byte> &$b):int { return read(0, $b, 1); }
function check_output():int { $b buffer<byte>; return denied($b); }' 'Cannot write through read-only reference'
echo '5 rejected output destinations passed'
