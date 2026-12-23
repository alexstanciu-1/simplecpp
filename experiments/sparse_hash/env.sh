set -euo pipefail
s=experiments/sparse_hash
sdk=build/clang/standard-sdk
pkg=$sdk/$(cat "$sdk/current")
out=${OUT:-build/sparse}
mkdir -p "$out"
flags=(-std=c++23 -stdlib=libc++ -O2 -Wno-override-module -Wno-unused-command-line-argument -I"$s" -I"$out" -I"$pkg" -Icompiler/05_backend/native -Iruntime_next/string)
libs=(-Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a -Wl,--end-group -lpthread)
if [[ ${SANITIZE:-0} == 1 ]]; then flags+=(-O1 -g -fsanitize=address,undefined -fno-sanitize-recover=all); fi
