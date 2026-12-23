#!/usr/bin/env bash
# From the project root after building production and publishing both SDKs.
set -euo pipefail
src=experiments/runtime_feasibility
work=$(realpath -m "$1")
arm=$2
out=$work/$arm
mkdir -p "$out"
flags=(-std=c++23 -stdlib=libc++ -O2 -Wno-unused-command-line-argument -Wno-override-module)
defs=()
if [[ ${FIELD_POLICY:-} = installed ]]; then defs+=(-DINSTALLED_FIELDS); fi
if [[ ${FIELDS_ONLY:-0} = 1 ]]; then defs+=(-DFIELDS_ONLY); fi
case $arm in
sdk|sdk-move)
    pkg=$(realpath "$3/$(cat "$3/current")")
    defs+=(-DMATCHED_SDK)
    if [[ $arm = sdk-move ]];then defs+=(-DSTAGED);fi
    flags+=(-I"$pkg")
    units=("$src/native.cpp")
    libs=(-Wl,--start-group "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a -Wl,--end-group)
    ;;
cpp|ll)
    sdk=$3
    pkg=$(realpath "$sdk/$(cat "$sdk/current")")
    defs+=(-DAUTHORED)
    if [[ $arm = ll ]];then defs+=(-DLLVM);fi
    if [[ ${BYTE_VIEWS:-0} != 0 ]]; then defs+=(-DTEST_VIEWS)
    elif [[ ${CHECK_LIFETIME:-0} = 1 ]]; then flags+=(-I"$src/include");fi
    if [[ ${DELIVERY:-0} = 1 ]]; then
        if [[ ${CHECK_LIFETIME:-0} = 1 ]]; then
            echo "Run the sanitizer and delivery harnesses separately" >&2
            exit 1
        fi
        defs+=(-DDELIVERY)
    fi
    flags+=(-I"$pkg" -I"$src/include")
    php "$src/emit.php" "$sdk" "$out" "$arm"
    libs=(-Wl,--start-group "$pkg"/collections/*/*.a "$pkg"/libscpp_llvm_support.a "$pkg"/provider.a -Wl,--end-group)
    units=("$out"/unit[0-9]."$arm")
    ;;
production|manual)
    if [[ $arm = production ]]; then defs+=(-DPRODUCTION); fi
    flags+=(-Iruntime/generated/public)
    units=("$src/native.cpp")
    libs=(build/clang/libscpp_runtime.a)
    ;;
esac
if [[ ${CHECK_LIFETIME:-0} = 1 ]]; then
    flags+=(-O1 -fsanitize=address,undefined -fno-sanitize-recover=all -DTEST_UNWIND)
    if [[ ${BYTE_VIEWS:-0} = 2 ]]; then defs+=(-DTEST_FIELDS);flags=(-I"$src/include" "${flags[@]}");fi
fi
objects=()
for file in "${units[@]}"; do
    if [[ ${CHECK_LIFETIME:-0} = 1 && $arm = ll ]];then
        # Clang only instruments input IR functions that opt into ASan.
        sed -E '/^define /s/ (personality .*|\{)$/ sanitize_address \1/' "$file" > "$file.checked.ll"
        file="$file.checked.ll"
    fi
    obj="$out/$(basename "$file").o"
    clang++ "${flags[@]}" "${defs[@]}" -Dmain=app_main -c "$file" -o "$obj"
    clang++ "${flags[@]}" "${defs[@]}" -Dmain=app_main -S -emit-llvm "$file" -o "$obj.ll"
    objdump -drC "$obj" >"$obj.asm"
    objects+=("$obj")
done
for mode in time count;do
    if [[ $mode = count ]];then
        defs+=(-DCOUNT)
        if [[ ${DELIVERY:-0} = 1 && ( $arm = cpp || $arm = ll ) ]]; then
            libs+=(-Wl,--wrap=sdk_text_{copy,assign,move,replace})
        fi
    fi
    clang++ "${flags[@]}" "${defs[@]}" "$src/driver.cpp" "${objects[@]}" "${libs[@]}" -o "$out/$mode"
    CHECK_ONLY=1 "$out/$mode" >"$out/$mode.csv"
    if [[ ${CHECK_LIFETIME:-0} = 1 ]]; then break; fi
done
