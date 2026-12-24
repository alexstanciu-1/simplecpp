#!/usr/bin/env bash
# From the checkout root with the numeric module built. Pass a directory to keep IR.
set -eu
qa=$(dirname "$0")
if [[ $# -gt 0 ]]; then out=$1; mkdir -p "$out"; else out=$(mktemp -d); trap 'rm -rf "$out"' EXIT; fi
export SCPP_COMPACT_BUFFER=1
mkdir -p "$out/pool"
cp "$qa/pool/"{module.json,main.phs,ops.phs} "$out/pool/"
for mode in cpp llvm; do
    php compiler/tools/lowered_ir.php "$mode" "$out/pool/module.json" "$out/$mode" >/dev/null
    flags=(-std=c++23 -stdlib=libc++ -Wno-override-module -Wno-unused-command-line-argument -Iruntime/generated/public -Icompiler/05_backend/native)
    src="$out/$mode/pool/ops.cpp"
    if [[ $mode == cpp ]]; then flags+=(-DCPP); else src="$out/$mode/pool/ops.ll"; fi
    clang++ "${flags[@]}" -O2 -S -emit-llvm "$qa/retained.cpp" -o "$out/$mode-projection.ll"
    sed -n '/^define .*@checked_address(/,/^}/p' "$out/$mode-projection.ll" | awk '
        /call .*fn_expired/ { checked=1 }
        /br i1/ && checked { guarded=1 }
        /load .*ptr, ptr/ { if (!guarded) exit 1; loads++ }
        END { if (loads != 1) exit 1 }
    '
    for san in normal sanitized; do
        if [[ $san == sanitized ]]; then
            flags+=(-fsanitize=address,undefined -fno-sanitize-recover=all)
            if [[ $mode == llvm ]]; then
                sed -E '/^define .* personality /{s/ personality / sanitize_address personality /;b;}; /^define /s/ \{$/ sanitize_address {/' "$src" > "$out/ops-asan.ll"
                src="$out/ops-asan.ll"
            fi
        fi
        clang++ "${flags[@]}" -O2 "$qa/retained.cpp" "$src" build/clang/libscpp_{llvm_support,runtime}.a -o "$out/$mode-$san"
        ASAN_OPTIONS=detect_leaks=1 "$out/$mode-$san"
        echo "$mode $san passed"
    done
done
