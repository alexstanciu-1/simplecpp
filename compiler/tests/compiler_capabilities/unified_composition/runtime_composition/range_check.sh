#!/usr/bin/env bash
# From the project root, using the same profile as compact_check.sh.
set -euo pipefail
out=$(realpath -m "$1")
qa=$(dirname "$0")
mkdir "$out"
for compact in 0 1; do
    export SCPP_COMPACT_BUFFER=$compact
    for backend in cpp llvm; do
        php "$qa/../edits.php" "$out/edit-$compact-$backend" "$backend" visible --ranges
        dir="$out/reject-$compact-$backend"
        mkdir "$dir"
        cp "$qa/buffer_range/module.json" "$dir/"
        echo 'function other():int {return 1;}' >"$dir/ops.phs"
        reject() {
            echo "$1 return 0;" >"$dir/main.phs"
            if php compiler/tools/lowered_ir.php "$backend" "$dir/module.json" "$dir/out" >"$dir/log" 2>&1 ||
                ! grep -Fq "$2" "$dir/log"; then cat "$dir/log"; exit 1; fi
        }
        for type in int8 uint16 int float bool string; do
            reject "function bad(const buffer<$type> &\$x):int { return \$x->compare_range(0,\$x,0,0); }" 'unknown method compare_range'
        done
        reject 'enum Phase : byte {case First=1;} function bad(const buffer<Phase> &$x):int {return $x->compare_range(0,$x,0,0);}' 'unknown method compare_range'
        reject 'struct Pair {public int $x;} function bad(const buffer<Pair> &$x):int {return $x->compare_range(0,$x,0,0);}' 'unknown method compare_range'
        reject 'function bad<T>(const buffer<T> &$x):int where T:Integer {return $x->compare_range(0,$x,0,0);} $a buffer<byte>; bad<byte>($a);' 'unknown method compare_range'
        reject 'function bad<T>(const buffer<T> &$x):int { return $x->compare_range(0,$x,0,0); } $a buffer<byte>; bad<byte>($a);' 'unknown method compare_range'
        reject 'function bad():int { $x buffer<byte>; $y buffer<int>; return $x->compare_range(0,$y,0,0); }' 'exact storage type'
        reject 'function make():buffer<byte> { $a buffer<byte>; return $a; } function bad():int { $x buffer<byte>; return $x->compare_range(0,make(),0,0); }' 'stable variable storage'
        reject 'function bad(const buffer<byte> &$x):void { $x->copy_from(0,$x,0,0); }' 'Cannot write through read-only'
        reject 'function bad():void { $x buffer<int>; $y buffer<float>; $x->copy_from(0,$y,0,0); }' 'exact storage type'
        reject 'function make():buffer<byte> { $a buffer<byte>; return $a; } function bad():void { $x buffer<byte>; $x->copy_from(0,make(),0,0); }' 'stable variable storage'
        reject 'function bad(const buffer<byte> &$x):void { $x->grow_and_copy_from(1,0,$x,0,0); }' 'Cannot write through read-only'
        reject 'function bad():void { $x buffer<int>; $y buffer<float>; $x->grow_and_copy_from(1,0,$y,0,0); }' 'exact storage type'
        reject 'function make():buffer<byte> { $a buffer<byte>; return $a; } function bad():void { $x buffer<byte>; $x->grow_and_copy_from(1,0,make(),0,0); }' 'stable variable storage'
    done
    for opt in O0 O2 O3 Os; do
        dir="$out/$compact-$opt"
        mkdir "$dir"
        cp -r "$qa/buffer_range" "$dir/"
        OPT=-$opt bash "$qa/../native.sh" "$dir"
        grep -Fq 'call i32 @memcmp(' "$dir-build/buffer_range/llvm/buffer_range/ops.ll"
        grep -Fq 'scpp_ir::buffer_compare_range(' "$dir-build/buffer_range/cpp/buffer_range/ops.cpp"
        for file in "$dir-build/buffer_range"/{cpp/buffer_range/ops.cpp,llvm/buffer_range/ops.ll}; do
            test "$(grep -Ec '^(extern .*void |define .*@)scpp_g_.*[ {]$' "$file")" -eq 4
            if grep -Eq '^(define .*@|[[:alnum:]_:<> ,*&]+ )fn_.*generic.* \{' "$file"; then exit 1; fi
        done
    done
done
