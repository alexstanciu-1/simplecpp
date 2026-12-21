#!/usr/bin/env bash
# Run from the project root. Optional second argument is a B2.6 compiler directory.
set -euo pipefail
here=$(dirname "$0")
out=$(realpath -m "$1")
compiler=${2:-compiler}
export SCPP_COMPACT_BUFFER=1
mkdir -p "$out/cases"
cp -r "$here/storage_probe" "$out/cases/"
for backend in cpp llvm; do
    dest="$out/$backend"
    php "$compiler/tools/lowered_ir.php" "$backend" "$out/cases/storage_probe/module.json" "$dest" >"$dest.json"
    ext=cpp
    if [[ $backend == llvm ]]; then ext=ll; fi
    src="$dest/storage_probe/ops.$ext"
    flags=(-std=c++23 -stdlib=libc++ -O2 -Iruntime/generated/public -I"$compiler/05_backend/native")
    clang++ "${flags[@]}" -S -emit-llvm "$src" -o "$dest/opt.ll"
    clang++ "${flags[@]}" -fstack-usage -c "$src" -o "$dest/ops.o"
    objdump -drC "$dest/ops.o" >"$dest/ops.s"
    grep -E 'fn_(single|repeated|pair|triple|unwind|ranges)|scpp_g_(one|two|three)' "$dest/ops.su"
    if [[ $backend == llvm ]]; then
        [[ $(grep -c '^define void @scpp_g_' "$src") == 3 ]]
        if grep -q '^define .*@fn_.*generic' "$src"; then exit 1; fi
    fi
    if [[ $compiler == compiler ]]; then
        if [[ $backend == llvm ]]; then
            [[ $(grep -c 'buffer.scratch = alloca' "$src") == 5 ]]
            if grep -q '%scratch = alloca' "$src"; then exit 1; fi
        fi
        body=$(sed -n '/^define .*fn_ranges.*(/,/^}/p' "$dest/opt.ll")
        [[ -n $body && $body != *checked_int64_to_* && $body != *scpp_generic_integer_error* ]]
    fi
done
bash "$here/../native.sh" "$out/cases" "$compiler"
