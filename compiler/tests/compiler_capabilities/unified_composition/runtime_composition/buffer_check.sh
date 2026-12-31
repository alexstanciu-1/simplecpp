#!/usr/bin/env bash
# From the project root on dev002, with numeric and JSON publication.
set -euo pipefail
out=$(realpath -m "$1")
mkdir "$out"
qa=$(dirname "$0")
flags=(-std=c++23 -stdlib=libc++ -O2 -fsanitize=address,undefined -fno-sanitize-recover=all -Icompiler/05_backend/native -Iruntime/generated/public)
clang++ "${flags[@]}" -DPROVIDER -c "$qa/buffer_lifetime.cpp" -o "$out/provider.o"
clang++ "${flags[@]}" "$qa/buffer_lifetime.cpp" "$out/provider.o" -Wl,--wrap=_Znwm build/clang/libscpp_{llvm_support,json,runtime}.a -o "$out/check"
"$out/check"
for backend in cpp llvm; do
    php "$qa/../edits.php" "$out/$backend" "$backend" visible --buffers
    while IFS="|" read -r message program; do
        mkdir -p "$out/invalid"
        cp "$qa/buffer/module.json" "$out/invalid/"
        echo "$program" >"$out/invalid/main.phs"
        echo "function unrelated():int {return 1;}" >"$out/invalid/ops.phs"
        if php compiler/tools/lowered_ir.php "$backend" "$out/invalid/module.json" "$out/reject" >"$out/error" 2>&1 ||
            ! grep -Fq "$message" "$out/error"; then cat "$out/error"; exit 1; fi
    done <<'CASES'
must satisfy Element|struct S {public int $x;} $x buffer<unique<S>>;
must satisfy Element|function test<T>(buffer<T> &$x):void where T:Copyable {$x->clear();}
Expected inline element count|$x buffer<int,int>;
read-only reference|function reject_compact(const buffer<int> &$x):void {$x->compact(0);}
read-only reference|function nope(const buffer<int> &$x):void {$x->clear();}
Indexed read requires|$x buffer<int>;echo $x[0];
no published collection initialization|$x buffer<int>=[1,2];
CASES
done
for opt in O0 O2 O3 Os; do
    for policy in visible shared inline forced; do
        id="$out/$opt-$policy"
        mkdir "$id"
        cp -r "$qa/buffer" "$id/"
        options=()
        if [[ $policy == forced ]]; then options=(--specialize); fi
        SCPP_GENERIC_VISIBILITY=${policy/forced/shared} OPT=-$opt bash "$qa/../native.sh" "$id" "${options[@]}"
    done
done
