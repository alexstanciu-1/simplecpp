#!/usr/bin/env bash
# Run from repository root with the usual Clang runtime archive.
set -euo pipefail
s=experiments/vector_lifetime
d=$(mktemp -d)
trap 'rm -rf "$d"' EXIT
flags=(-std=c++23 -stdlib=libc++ -O2 -Icompiler/05_backend/native -Iruntime/src/sequence -Iruntime/generated/public)
for mode in 1 2 0; do
    clang -E -P -x c -DSTORED=$mode "$s/ops.ll.in" | sed -E 's/^(define .*) \{$/\1 sanitize_address {/' > "$d/ops.ll"
    clang -E -P -x c -DSTORED=$mode "$s/ops.ll.in" > "$d/plain.ll"
    for src in "$s/ops.cpp" "$d/ops.ll"; do
        echo "$src stored=$mode"
        unwind="$s/unwind.${src##*.}"
        clang++ "${flags[@]}" -DSTORED=$mode "$s/check.cpp" "$s/storage.cpp" "$unwind" "${src/ops.ll/plain.ll}" build/clang/libscpp_runtime.a -o "$d/check"
        "$d/check"
        # dev002 libc++abi frees libc++ logic_error text with a mismatched allocator.
        # Run those exact exceptions above and keep ASan mismatch detection enabled here.
        clang++ "${flags[@]}" -fsanitize=address,undefined -fno-sanitize-recover=all -DSKIP_STDLIB_EXCEPTIONS -DSTORED=$mode "$s/check.cpp" "$s/storage.cpp" "$unwind" "$src" build/clang/libscpp_runtime.a -o "$d/check"
        ASAN_OPTIONS=detect_leaks=1 "$d/check"
        # Separate toolchain control including standard exceptions, without the libc++ native archive.
        env -u CPLUS_INCLUDE_PATH clang++ "${flags[@]}" -stdlib=libstdc++ -fsanitize=address,undefined -fno-sanitize-recover=all -DSKIP_NATIVE -DSTORED=$mode "$s/check.cpp" "$s/storage.cpp" "$unwind" "$src" -o "$d/control"
        ASAN_OPTIONS=detect_leaks=1 "$d/control"
    done
done
