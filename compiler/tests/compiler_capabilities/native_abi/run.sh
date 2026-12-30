#!/usr/bin/env bash
# Run from the repository root after building scpp_abi_core, scpp_runtime and
# scpp_llvm_support. Pass mysql as well for the optional scpp_abi_mysql target.
set -euo pipefail
export XDEBUG_MODE=off
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
sdk=$PWD/build/clang
php compiler/tests/compiler_capabilities/native_abi/access.php
cat > "$work/config.json" <<EOF
{"cxx":"clang++","runtime_provider":"native-reference","flags":["-std=c++23","-stdlib=libc++","-O2","-I","$PWD/runtime/generated/public","-I","$PWD/runtime_next/native"],"cache":"$sdk/native-qualification"}
EOF
cp -r runtime_next/src/core "$work/impostor"
if php compiler/tools/lowered_ir.php dump "$work/impostor/module.json" "$work/no" >"$work/error" 2>&1 ||
    ! grep -Fq 'Unknown function import' "$work/error"; then cat "$work/error"; exit 1; fi
echo 'Copied SDK manifest and source denied'
flags=(-std=c++23 -stdlib=libc++ -Iruntime/generated/public -Iruntime_next/native -Wno-override-module)
for profile in core "$@"; do
    src=runtime_next/src/$profile/module.json
    libs=()
    : > "$work/expect"
    if [[ $profile == core ]]; then
        printf 'R1\na\0bc' > "$work/expect"
    else
        libs+=("$sdk/runtime_next/libscpp_abi_bind.a" -lmariadb)
    fi
    for backend in cpp llvm; do
        dir=$work/$profile-$backend
        mkdir "$dir"
        for attempt in cold warm clean; do
            target=$dir/run
            if [[ $attempt == clean ]]; then target=$dir/fresh; fi
            php compiler/main.php build "$src" "$sdk/native-layout/facts.json" "$target/gen" "$target/bin" "$work/config.json" "--ir-$backend" > "$dir/$attempt.json"
            "$target/bin/program" >"$dir/out"
            cmp "$dir/out" "$work/expect"
        done
        php -r '
        $cold=json_decode(file_get_contents($argv[1]."/cold.json"),true,flags:JSON_THROW_ON_ERROR);
        $warm=json_decode(file_get_contents($argv[1]."/warm.json"),true,flags:JSON_THROW_ON_ERROR);
        if ($warm["rebuilt"] || ($warm["native"]["linked"]??false) || ($cold["native"]["cpp_objects"]??0)) throw new Exception("unexpected rebuild or adapter");
        printf("%s %s: %d bytes, %d units, warm reuse\n",$argv[2],$argv[3],filesize($cold["native"]["executable"]),$cold["sources"]);' "$dir" "$profile" "$backend"
        for f in "$dir/run/gen/"*.ll "$dir/run/gen/units/"*/*.cpp "$dir/run/gen/entry.cpp"; do
            [[ -f $f ]] || continue
            cmp "$f" "$dir/fresh/gen/$(realpath --relative-to="$dir/run/gen" "$f")"
        done
        php compiler/tools/lowered_ir.php "$backend" "$src" "$dir/emitted" >"$dir/emit.json"
        units=$dir/emitted/sdk-$profile
        if grep -Eq 'scpp_runtime_(function_call|method)' "$units"/calls.*; then exit 1; fi
        if [[ $backend == llvm ]]; then
            # Enable ASan on raw IR as well as native code. UBSan is a front-end check.
            sed -i '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$units"/*.ll
            inputs=("$units"/*.ll "$sdk/libscpp_llvm_support.a")
        else
            inputs=("$units"/*.cpp)
        fi
        clang++ "${flags[@]}" -O1 -fsanitize=address,undefined -fno-sanitize-recover=all "${inputs[@]}" "${libs[@]}" "$sdk/libscpp_runtime.a" -o "$dir/checked"
        ASAN_OPTIONS=detect_leaks=1 "$dir/checked" > "$dir/out"
        cmp "$dir/out" "$work/expect"
        if [[ $profile == core ]]; then
            if [[ $backend == cpp ]]; then
                echo 'namespace scpp_scalar { long fn_native_leaf(long); } using namespace scpp_scalar;' > "$dir/driver.cpp"
                file=$units/leaf.cpp
            else
                echo 'extern "C" long fn_native_leaf(long);' > "$dir/driver.cpp"
                file=$units/leaf.ll
            fi
            echo 'int main() { return fn_native_leaf(8) == 3 ? 0 : 1; }' >> "$dir/driver.cpp"
            clang++ "${flags[@]}" -O2 "$dir/driver.cpp" "$file" -o "$dir/leaf"
            "$dir/leaf" > "$dir/out"
            printf 'R1\n' | cmp - "$dir/out"
        fi
    done
done
