#!/usr/bin/env bash
# On demand, from the repository root. Set SANITIZE=1 for instrumented execution.
set -euo pipefail
export SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=unified XDEBUG_MODE=off
root=$PWD
tests=$root/compiler/tests/compiler_capabilities/runtime_collections
work=$(mktemp -d)
if [[ ${KEEP:-0} == 1 ]]; then echo "Scratch $work"; else trap 'rm -rf "$work"' EXIT; fi
cd "$work"
mkdir app
cp -R "$root/runtime_next/src/collections" lib
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-I","'$root'/runtime/generated/public","-I","'$root'/compiler/05_backend/native"],"cache":"'$root'/build/clang/native-qualification"}' >config.json

manifest() {
    echo '{"name":"app","general_api":true,"sources":["main.phs"],"dependencies":{"collections":{"path":"../'$1'"}}}' >app/module.json
}
build() {
    php "$root/compiler/main.php" build "$1" "$root/build/clang/native-layout/facts.json" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report 2>&1 || {
        echo "$1 -> $2 ($3) failed"; tail -c 2400 report; return 1;
    }
}
check() {
    local rc=0
    "$1" >actual || rc=$?
    if ((rc)); then echo "$1 exited $rc"; tail -c 160 actual; return "$rc"; fi
    diff -u app/expected actual
}
client() {
    build app "$1" "$2"
    check "$1/bin/program"
    echo "$1 passed"
}
unchanged() {
    build app "$1" "$2"
    php -r '$j=json_decode(file_get_contents("report"),true,flags: JSON_THROW_ON_ERROR);
        if ($j["rebuilt"] || ($j["native"]["linked"] ?? false)) throw new RuntimeException("Unexpected no-op work");'
}
count_client() {
    php "$tests/census.php" app/module.json "$2" 0
    nm -g -C --defined-only "$2/bin/program" >symbols
    php "$tests/counts.php" "$1" symbols "$2" "$2/gen" "${@:3}"
}
denied() {
    local reason=$1
    shift
    if build "$@" >error; then echo "Unexpected acceptance ($reason)"; return 1; fi
    grep -Eiq "$reason" error || { cat error; return 1; }
    if grep -Eiq 'Fatal error|Segmentation fault|Assertion failed' error; then cat error; return 1; fi
}
instrument() {
    local target=$1 i=0 f
    local files=()
    if [[ $target == llvm ]]; then
        for f in provider-llvm/gen/library-llvm/*.ll source-llvm/gen/*.ll; do
            i=$((i+1))
            sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f" >"unit-$i.ll"
            files+=("unit-$i.ll")
        done
        if [[ -f source-llvm/gen/runtime_bindings.cpp ]]; then files+=(source-llvm/gen/runtime_bindings.cpp); fi
        files+=("$root/build/clang/libscpp_llvm_support.a")
    else
        files=(provider-cpp/gen/library-cpp/*.cpp source-cpp/gen/entry.cpp source-cpp/gen/units/app/*.cpp)
    fi
    clang++ -O1 -fsanitize=address,undefined -fno-sanitize-recover=all -std=c++23 -stdlib=libc++ -Wno-override-module \
        -I"$root/runtime/generated/public" -I"$root/compiler/05_backend/native" "${files[@]}" "$root/build/clang/libscpp_runtime.a" -o "checked-$target"
    ASAN_OPTIONS=detect_leaks=1 check "./checked-$target"
    echo "$target sanitized"
}

# Edit the body in a private provider copy. The probe observes the edit,
# then recovery. Separate fresh output paths serve as incremental controls.
body_edit() {
    local backend=$1
    echo '$x RuntimeVector<int>;echo $x->capacity();' >app/main.phs
    printf 0 >app/expected
    client "edit-$backend" "$backend"
    cp lib/vector.phs original
    sed -i 's/return $this->items->capacity();/return 37;/' lib/vector.phs
    grep -q 'return 37;' lib/vector.phs
    printf 37 >app/expected
    client "edit-$backend" "$backend"
    client "fresh-$backend" "$backend"
    mv original lib/vector.phs
    printf 0 >app/expected
    client "edit-$backend" "$backend"
}
invalid_provider() {
    local backend=$1 path=provider-$1
    cp "$path/bin/module.json" pin
    cp lib/vector.phs original
    sed -i 's/function at(/function missing_at(/' lib/vector.phs
    denied 'List method' lib "$path" "$backend"
    denied 'List method' lib "fresh-invalid-$backend" "$backend"
    cmp pin "$path/bin/module.json"
    mv original lib/vector.phs
    mv lib/hash.phs absent
    denied 'hash.phs|missing source' lib "$path" "$backend"
    denied 'hash.phs|missing source' lib "fresh-absent-$backend" "$backend"
    cmp pin "$path/bin/module.json"
    mv absent lib/hash.phs
    build lib "$path" "$backend"
    cmp pin "$path/bin/module.json"
}
# A second observation must withdraw the optional transfer projection.
# Reverting the body must restore the original publication exactly.
delivery_edit() {
    local backend=$1 path=provider-$1
    cp "$path/bin/module.json" pin
    cp lib/vector.phs original
    sed -i '/construct_next($value);/i\        if ($capacity > 1) { $this->items->construct_next($value); return; }' lib/vector.phs
    build lib "$path" "$backend"
    php -r '
        foreach (["pin" => true, $argv[1]."/module.json" => false] as $pin => $expected) {
            $id = json_decode(file_get_contents($pin), true)["publication"];
            $api = json_decode(file_get_contents($argv[1]."/$id/interface.json"), true);
            $append = $api["records"]["RuntimeVector"]["methods"]["append"];
            if (isset($append["projection"]["providers"]["transfer0"]) !== $expected)
                throw new RuntimeException("Incorrect private delivery proof");
        }' "$path/bin"
    mv original lib/vector.phs
    build lib "$path" "$backend"
    cmp pin "$path/bin/module.json"
}
# Compare record method demand before code generation. The private key
# intrinsic needs its binder, so only vector admits the concrete control.
php "$tests/census.php" lib/module.json provider 25
mkdir control
echo '{"name":"app","general_api":true,"sources":["vector.phs","main.phs"]}' >control/module.json
sed 's/^export //' lib/vector.phs >control/vector.phs
for n in 1 4 8; do
    php "$tests/model.php" control "$n"
    sed -i '/^\$map.* RuntimeHash/d; /^\$map.*\["entry"\]/d; s/=\$map\([0-9]\)\["entry"\]/=$list\1[0]/' control/main.phs
    php "$tests/census.php" control/module.json "vector-shared-$n" 2
    SCPP_SHARED_GENERICS=0 php "$tests/census.php" control/module.json "vector-concrete-$n" "$((2*n))"
done
manifest lib
for backend in cpp llvm; do
    php "$tests/model.php" app full
    client "source-$backend" "$backend"
    unchanged "source-$backend" "$backend"
    build lib "provider-$backend" "$backend"
    nm -g -C --defined-only provider-"$backend"/bin/*/*.a >symbols
    php "$tests/counts.php" "provider-$backend/bin" symbols "provider-$backend"
    if [[ ${SANITIZE:-0} == 1 ]]; then instrument "$backend"; fi
    body_edit "$backend"
    invalid_provider "$backend"
    cp -R "provider-$backend/bin" "installed-$backend"
    delivery_edit "$backend"
    cp provider-"$backend"/bin/module.json good-pin
    manifest provider-"$backend"/bin
    for variant in field binder policy slot; do
        php "$tests/coordinator/interface.php" "provider-$backend/bin" "$variant"
        denied "Invalid member contract|Unknown field binder" app "bad-$variant-$backend" "$backend"
        cp good-pin provider-"$backend"/bin/module.json
    done
    manifest lib
done

# No provider source, IR, object cache or build output is available to clients.
rm -rf lib control provider-* source-* edit-* fresh-* unit-*.ll
for provider in cpp llvm; do
    manifest "installed-$provider"
    for backend in cpp llvm; do
        pair="$provider-$backend"
        php "$tests/model.php" app full
        client "$pair" "$backend"
        unchanged "$pair" "$backend"
        count_client "installed-$provider" "$pair"
        cp "$tests/../element_eligibility/published.phs" app/main.phs
        printf published >app/expected
        client "published-$pair" "$backend"
        php "$tests/model.php" app full
        if [[ $backend != "$provider" ]]; then continue; fi
        sed -i 's/public int $id; public string $text;/public string $text; public int $id;/' app/main.phs
        grep -q 'public string $text; public int $id;' app/main.phs
        client "$pair" "$backend"
        client "clean-$pair" "$backend"
        php "$tests/model.php" app full
        client "$pair" "$backend"
        for variant in depth 1 4 8; do
            php "$tests/model.php" app "$variant"
            client "$pair-$variant" "$backend"
            args=()
            if [[ $variant != depth ]]; then args+=("$variant"); fi
            count_client "installed-$provider" "$pair-$variant" "${args[@]}"
        done
        for key in bool float; do
            echo '$bad RuntimeHash<int,'"$key"'>;' >app/main.phs
            denied 'HashKey' app "denied-$pair" "$backend"
        done
        echo 'struct Token {public int $id;} $bad RuntimeVector<unique<Token>>;' >app/main.phs
        denied 'Element|move-only' app "denied-$pair" "$backend"
        echo 'function deny(const RuntimeVector<int> &$v):void {$v->clear();}' >app/main.phs
        denied 'read-only' app "denied-$pair" "$backend"
        echo 'function deny(const RuntimeHash<int,string> &$h):void {$h["key"]=1;}' >app/main.phs
        denied 'read-only|writable' app "denied-$pair" "$backend"
        echo '$bad RuntimeVector<int>; $bad->items->clear();' >app/main.phs
        denied 'private|inaccessible|visibility' app "denied-$pair" "$backend"
        echo "$pair diagnostics passed"
        cp app/module.json basic
        sed -i 's/"dependencies":{/"dependencies":{"runtime":{"modules":["numeric"]},/' app/module.json
        echo '$k int8=-8; $m RuntimeHash<int,int8>; $m[$k]=7; echo $m[$k];' >app/main.phs
        printf 7 >app/expected
        client "narrow-$pair" "$backend"
        # Compatibility uint64 has HashKey, but its physical profile may
        # still be unavailable. Report the boundary separately from denials.
        echo '$k uint64=stable_hash_string_u64(""); $m RuntimeHash<int,uint64>; $m[$k]=7; echo $m[$k];' >app/main.phs
        if build app "wide-$pair" "$backend" >wide-log; then
            check "wide-$pair/bin/program"
            echo "$pair uint64 passed"
        else
            grep -q 'Unavailable experimental buffer layout: uint64' wide-log || { cat wide-log; exit 1; }
            echo "$pair uint64 lacks a physical layout"
        fi
        mv basic app/module.json
    done
done
