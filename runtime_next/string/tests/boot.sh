#!/usr/bin/env bash
set -euo pipefail
sdk=runtime_next/string
out=$(mktemp -d)
trap 'rm -rf "$out"' EXIT
export SCPP_COMPACT_BUFFER=1
flags=(-O2 -std=c++23 -stdlib=libc++ -Iruntime/generated/public -Icompiler/05_backend/native -I"$sdk")
clang++ "${flags[@]}" -c "$sdk/boot.cpp" -o "$out/boot.o"
clang++ "${flags[@]}" -c "$sdk/optional_buffer.cpp" -o "$out/optional_buffer.o"
for mode in cpp llvm; do
    php "$sdk/tests/seed.php" "$mode" "$out"
    if [[ $mode == cpp ]]; then
        clang++ "${flags[@]}" -c "$out/ops.cpp" -o "$out/ops.o"
        clang++ "${flags[@]}" -c "$out/storage.cpp" -o "$out/storage.o"
    else
        clang -O2 -Wno-override-module -c "$out/ops.ll" -o "$out/ops.o"
        clang -O2 -Wno-override-module -c "$out/storage.ll" -o "$out/storage.o"
    fi
    clang++ "${flags[@]}" "$sdk/tests/boot.cpp" "$out/"*.o -Wl,-Map,"$out/link.map" -o "$out/test"
    "$out/test"
    nm -C "$out/test" >"$out/symbols"
    if grep -E 'scpp::(nullable_)?string::|scpp::(make|throw)_exception|scpp_string_' "$out/symbols"; then exit 1; fi
    echo "$mode independent buffer bootstrap passed"
done
