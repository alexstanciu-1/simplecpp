#!/usr/bin/env bash
set -euo pipefail
sdk=runtime_next/string
out=${1:?scratch directory}
mkdir -p "$out"
flags=(-std=c++23 -stdlib=libc++ -O2)
if [[ ${SANITIZE:-0} == 1 ]]; then flags+=(-fsanitize=address,undefined -fno-sanitize-recover=all); fi
for m in cpp llvm; do
    php compiler/tools/lowered_ir.php "$m" "$sdk/tests/transfers/module.json" "$out/check-$m"
    php compiler/tools/lowered_ir.php "$m" "$sdk/tests/consumer/module.json" "$out/use-$m"
done
# One explicit copy in exercise. Both mutating RHS calls in transfers need snapshots.
ir="$out/check-llvm/text/ops.ll"
[[ $(grep -Ec '(call|invoke) void @scpp_string_copy\(' "$out/use-llvm/consumer/use.ll") == 1 ]]
[[ $(grep -Ec '(call|invoke) void @scpp_string_copy\(' "$ir") == 2 ]]
for pair in join_bytes:6 append_literal:7; do
    operation=${pair%:*}
    expected=${pair#*:}
    [[ $(grep -Ec "(call|invoke) void @scpp_string_$operation\\(" "$ir") == "$expected" ]]
    [[ $(grep -c "scpp::detail::$operation(" "$out/check-cpp/text/ops.cpp") == "$expected" ]]
done
[[ $(grep -Ec '(call|invoke) void @scpp_string_bytes\(' "$out/use-llvm/consumer/use.ll") == 1 ]]
grep -q 'call i32 @memcmp(' "$out/use-llvm/consumer/use.ll"
grep -q 'std::memcmp(' "$out/use-cpp/consumer/use.cpp"
for provider in cpp llvm; do
    bash "$sdk/build.sh" "$provider" "$out/$provider"
    dir=$(php "$sdk/package.php" check "$out/$provider")
    for mode in cpp llvm; do
        if [[ $mode == cpp ]]; then
            clang++ "${flags[@]}" -I"$dir" -Iruntime/generated/public -c "$out/check-cpp/text/ops.cpp" -o "$out/check.o"
            clang++ "${flags[@]}" -I"$dir" -Iruntime/generated/public -c "$out/use-cpp/consumer/use.cpp" -o "$out/use.o"
        else
            for name in check use; do
                file="$out/use-llvm/consumer/use.ll"
                if [[ $name == check ]]; then file="$out/check-llvm/text/ops.ll"; fi
                if [[ ${SANITIZE:-0} == 1 ]]; then sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$file" >"$out/use.ll"; file="$out/use.ll"; fi
                clang++ "${flags[@]}" -Wno-unused-command-line-argument -Wno-override-module -c "$file" -o "$out/$name.o"
            done
        fi
        exe="$out/$provider-$mode"
        clang++ "${flags[@]}" -I"$dir" "$sdk/tests/client.cpp" "$out/use.o" "$out/check.o" "$dir/provider.a" -o "$exe"
        "$exe"
        echo "$provider -> $mode passed"
        if [[ ${SANITIZE:-0} == 0 ]]; then
            clang++ "${flags[@]}" -I"$dir" "$sdk/tests/fail.cpp" "$out/use.o" "$dir/provider.a" -o "$out/fail"
            "$out/fail"
            echo "$provider -> $mode allocation rollback passed"
        fi
    done
done
