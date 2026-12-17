#!/bin/bash
set -euo pipefail
mkdir -p out
cc=(clang++-18 -std=c++23 -stdlib=libc++ -O3 -ffunction-sections -fdata-sections -Iruntime/generated/public -Icompiler/05_backend/native)
support=(compiler/05_backend/emit_llvm/native/{owners,errors,cleanup,boxed}.cpp)
"${cc[@]}" -c driver.cpp -o out/driver.o
"${cc[@]}" -DOUT_CPP -c driver.cpp -o out/cxx.o
finish() {
    local arm=$1 driver=$2
    shift 2
    "${cc[@]}" -fuse-ld=lld -Wl,--gc-sections -Wl,--thinlto-jobs=2 out/$driver.o "$@" libscpp_runtime.a -o out/$arm
    llvm-strip-18 -o out/$arm.small out/$arm
    llvm-objdump-18 --no-show-raw-insn -dC out/$arm >out/$arm.asm
    out/$arm 1 >/dev/null
    echo "$arm OK"
}
finish current-cpp cxx current.cpp
finish current-ir driver current.ll "${support[@]}"
finish current-thin driver -flto=thin current.ll "${support[@]}"
bc=()
for src in "${support[@]}"; do
    obj=out/$(basename "$src").bc
    "${cc[@]}" -emit-llvm -c "$src" -o "$obj"
    bc+=("$obj")
done
llvm-link-18 current.ll "${bc[@]}" -o out/helpers.bc
opt-18 -passes=verify -disable-output out/helpers.bc
finish current-visible driver out/helpers.bc
for lang in cpp ll; do
    finish desc-$lang-split driver probe.cpp ops.$lang
    finish desc-$lang-thin driver -flto=thin probe.cpp ops.$lang
    "${cc[@]}" -c -emit-llvm ops.$lang -o out/$lang.bc
done
# Preserve optimization opportunities in the caller until both bodies are visible.
"${cc[@]}" -Xclang -disable-llvm-passes -emit-llvm -c probe.cpp -o out/probe.bc
for lang in cpp ll; do
    llvm-link-18 out/probe.bc out/$lang.bc -o out/$lang-linked.bc
    opt-18 -passes=verify -disable-output out/$lang-linked.bc
    finish desc-$lang-visible driver out/$lang-linked.bc
done
"${cc[@]}" -fuse-ld=lld -Wl,--gc-sections escape_driver.cpp escape.cpp libscpp_runtime.a -o out/escape
llvm-objdump-18 --no-show-raw-insn -dC out/escape >out/escape.asm
# Give both current emitters and both prototype lowerings the same runtime visibility.
"${cc[@]}" -DNDEBUG -Iruntime/generated/private -Iruntime/src/{numeric,sequence,hash,ownership,boxed} \
    -flto=thin -c runtime/generated/src/runtime.cpp -o out/runtime.o
finish current-cpp-runtime cxx -flto=thin current.cpp out/runtime.o
finish current-ir-runtime driver -flto=thin current.ll "${support[@]}" out/runtime.o
for lang in cpp ll; do
    finish desc-$lang-runtime driver -flto=thin probe.cpp ops.$lang out/runtime.o
    "${cc[@]}" checks.cpp ops.$lang -o out/check-$lang
    out/check-$lang
done
