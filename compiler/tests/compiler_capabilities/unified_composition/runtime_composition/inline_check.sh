#!/usr/bin/env bash
# Run from the project root on dev002 with a fresh disposable directory.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
export SCPP_COMPACT_BUFFER=1
for opt in O0 O2 O3 Os; do
    dir="$out/$opt"
    mkdir -p "$dir"
    cp -r "$qa/inline" "$dir/"
    mkdir "$dir/narrow"
    cp "$qa/inline/module.json" "$dir/narrow/"
    echo 'function fill(int $n):int {
        $b buffer<byte,23,64>;
        $b->grow_to($n);
        for ($i=0;$i<$n;++$i) { $b->construct_next((byte)($i & 511)); }
        return $b->initialized_count();
    }' >"$dir/narrow/ops.phs"
    echo 'echo 77; return fill(257);' >"$dir/narrow/main.phs"
    echo '77 integer_cast_out_of_range' >"$dir/narrow/failure"
    for width in 32 64; do
        cp -r "$qa/permutations" "$dir/rotate$width"
        sed -i -E "s/buffer<([a-zA-Z]+)>/buffer<\1,2,$width>/g" "$dir/rotate$width/"*.phs
    done
    # Reuse field rollback, aliasing RHS, method forwarding and generator abandonment.
    cp -r "$qa/compact" "$dir/lifetime"
    sed -i -E 's/buffer<([a-zA-Z]+)>/buffer<\1,2>/g' "$dir/lifetime/"*.phs
    sed -i '/try { \$b->construct_next(1); }/i\    $b->construct_next(2); $b->construct_next(3);' "$dir/lifetime/main.phs"
    sed -i '/try { \$b->construct_next(1); }/a\    $b->clear();' "$dir/lifetime/main.phs"
    OPT=-$opt bash "$qa/../native.sh" "$dir"
    for group in inline rotate32 rotate64; do
        expected=11
        if [[ $group == inline ]]; then expected=6; fi
        if [[ $group == inline ]]; then
            test "$(grep -c "auto tail_" "$dir-build/$group"/cpp/*/ops.cpp)" = 2
            test "$(grep -c "tail.*mode = load" "$dir-build/$group"/llvm/*/ops.ll)" = 2
        fi
        for file in "$dir-build/$group"/{cpp/*/ops.cpp,llvm/*/ops.ll}; do
            test "$(grep -Ec '^(define .*@|extern .*void )scpp_g_.*\{' "$file")" = "$expected"
            if grep -Eq '^(define .*@|void )fn_.*generic.*\{' "$file"; then exit 1; fi
        done
    done
done
