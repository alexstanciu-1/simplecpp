#!/usr/bin/env bash
# On demand. Builds isolated providers, relocates them and starts a fresh CLI for every consumer.
set -euo pipefail
export XDEBUG_MODE=off
root=$PWD
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
mkdir app lib
echo '{"name":"math","kind":"library","sources":["ops.phs","helper.phs"]}' >lib/module.json
cat >lib/ops.phs <<'PHS'
namespace Math;
export function plusone(int $x): int { return helper($x); }
export function unused(int $x): int { return $x; }
export function difference(int $x, int $y): int { return $x - $y; }
PHS
echo 'namespace Math; function helper(int $x): int { return $x + 1; }' >lib/helper.phs
cat >app/main.phs <<'PHS'
use function Math\plusone as add_one;
if (Console\probe(8) !== 3) { return 7; }
if (Math\difference(y: 1, x: 4) !== 3) { return 8; }
return add_one(41);
PHS
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-O2","-I","'$root'/runtime/generated/public"],"cache":"'$root'/build/clang/native-qualification"}' >config.json
build() {
    local begin=$EPOCHREALTIME
    php "$root/compiler/main.php" build "$1" "$root/build/clang/native-layout/facts.json" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report
    awk -v t="$begin" -v end="$EPOCHREALTIME" -v b="$2" 'BEGIN{printf "%s %.1f ms\n",b,1000*(end-t)}'
}
execute() {
    local code=0
    "$1/bin/program" >out || code=$?
    [[ $code == "${2:-42}" ]] || { echo "unexpected exit $code"; exit 1; }
    printf 'R1\n' | cmp - out
}
consumer() {
    local dest=$1
    build app "$dest" "$2"
    execute "$dest"
    stat -Lc '%s bytes' "$dest/bin/program"
    build app "$dest" "$2"
    php -r '$j=json_decode(file_get_contents("report"),true);if($j["rebuilt"]||($j["native"]["linked"]??false))exit(1);'
    execute "$dest"
}
manifest() {
    printf '{"name":"client","sources":["main.phs"],"dependencies":{"math":{"path":"%s"},"sdk-core":{"path":"%s"}}}\n' "$1" "$2" >app/module.json
}
manifest ../lib "$root/runtime_next/src/core/library.json"
for backend in cpp llvm; do
    build lib "math-$backend" "$backend"
    php -r '$j=json_decode(file_get_contents("report"),true); echo $j["emitted_bytes"]." provider bytes\n";'
    build lib "math-$backend" "$backend"
    grep -Fq '"rebuilt":false' report
    build "$root/runtime_next/src/core/library.json" "core-$backend" "$backend"
    consumer "source-$backend" "$backend"
    mkdir "installed-$backend"
    mv "math-$backend/bin" "installed-$backend/math"
    mv "core-$backend/bin" "installed-$backend/core"
    archive=(installed-"$backend"/math/*/*.a)
    stat -Lc '%s archive bytes' "${archive[0]}"
    nm -g --defined-only "${archive[0]}" | awk '/ T fn_Q_export_/{print $3}' | sort >"names-$backend"
    [[ $(wc -l <"names-$backend") == 3 ]]
    if grep -Fq helper installed-"$backend"/math/*/interface.json; then exit 1; fi
done
cmp names-cpp names-llvm
# Recreate the consumer toolchain without runtime_next, SDK qualification or provider work.
original=$root
mkdir -p consumer/build/clang
cp -R "$root/compiler" consumer/
for path in tools runtime; do ln -s "$root/$path" "consumer/$path"; done
for path in "$root"/build/clang/libscpp*.a "$root"/build/clang/native-layout; do ln -s "$path" consumer/build/clang/; done
root=$work/consumer
mv lib unavailable
for provider in cpp llvm; do
    manifest "../installed-$provider/math" "../installed-$provider/core"
    for backend in cpp llvm; do consumer "$provider-$backend" "$backend"; done
done
echo 'All six provider/consumer pairs passed'
reject() {
    local reason=$1
    shift
    if php "$root/compiler/main.php" build "$1" "$2" "$3/gen" "$3/bin" "$work/config.json" "--ir-$4" >failure 2>&1 ||
        ! grep -Fq "$reason" failure; then cat failure; echo "expected $reason"; exit 1; fi
}
cp app/main.phs good
root=$original
facts=$root/build/clang/native-layout/facts.json
mv unavailable lib
for backend in cpp llvm; do
    manifest "../installed-$backend/math" "../installed-$backend/core"
    for body in 'return Math\helper(1);' 'use function Math\helper as f; return f(0);' 'return scpp\native\libc\first_bit(1);' 'return native_leaf(1);'; do
        echo "$body" > app/main.phs
        reject 'Unknown function' app "$facts" "negative-$backend" "$backend"
    done
    cp good app/main.phs
    suspect=(installed-"$backend"/math/*/*.a)
    cp "${suspect[0]}" saved
    printf '!' >> "${suspect[0]}"
    reject 'stale archive' app "$facts" "negative-$backend" "$backend"
    mv saved "${suspect[0]}"
    php -r '$j=json_decode(file_get_contents($argv[1]),true); $j["pointer_bytes"]=4;file_put_contents("bad-facts",json_encode($j));' "$facts"
    reject 'Incompatible library target' app bad-facts "negative-$backend" "$backend"
    # A complete generation for a different target must fail even with a valid content digest.
    package=installed-$backend/math
    for mismatch in target provider legacy; do
        cp "$package/module.json" installed.json
        php -r '
            $root=$argv[1];$m=json_decode(file_get_contents("$root/module.json"),true);
            $api=json_decode(file_get_contents("$root/".$m["publication"]."/interface.json"),true);
            if ($argv[2]==="legacy") unset($api["value_abis"]);
            elseif ($argv[2]==="target") $api["target"]="unavailable";
            else {
                if (strlen($api["value_abis"]["string"] ?? "") !== 64) exit(1);
                $api["value_abis"]["string"]=str_repeat("0",64);
            }
            $bytes=json_encode($api);
            $hash=$m["publication"]=hash("sha256",$bytes);
            mkdir("$root/$hash");file_put_contents("$root/$hash/interface.json",$bytes);
            if ($argv[2]==="legacy" && !copy($argv[3],"$root/$hash/".basename($argv[3]))) exit(1);
            file_put_contents("$root/module.json",json_encode($m));
        ' "$package" "$mismatch" "${suspect[0]}"
        message='Incompatible library:'
        if [[ $mismatch == provider ]]; then message='Incompatible canonical value ABI:'; fi
        if [[ $mismatch == legacy ]]; then
            consumer "legacy-$backend" "$backend"
        else
            reject "$message" app "$facts" "negative-$backend" "$backend"
        fi
        mv installed.json "$package/module.json"
    done
    # Simulate interruption before the manifest rename. The old generation remains selected.
    echo incomplete >"$package/module.json.pending"
    build app "negative-$backend" "$backend"
    execute "negative-$backend"
    # Build a library with a private dependency. A consumer must not gain the latter's exports.
    mkdir -p facade
    echo '{"kind":"library","name":"outer","sources":["ops.phs"],"dependencies":{"math":{"path":"../lib"}}}' >facade/module.json
    echo 'namespace Math; function helper(int $x):int{return $x;} export function outer(int $x):int{return plusone(helper($x));}' >facade/ops.phs
    build facade outer-"$backend" "$backend"
    printf '{"name":"client","sources":["main.phs"],"dependencies":{"outer":{"path":"../outer-%s/bin"}}}\n' "$backend" >app/module.json
    echo 'return Math\plusone(41);' >app/main.phs
    reject 'Unknown function' app "$facts" "negative-$backend" "$backend"
    echo 'return Math\outer(41);' >app/main.phs
    build app "transitive-$backend" "$backend"
    code=0
    "transitive-$backend/bin/program" || code=$?
    [[ $code == 42 ]]
    # Do not let link order silently substitute a different math provider for the facade.
    cp lib/helper.phs orig
    sed -i 's/+ 1/+ 3/' lib/helper.phs
    printf '{"name":"client","sources":["main.phs"],"dependencies":{"outer":{"path":"../outer-%s/bin"},"math":{"path":"../lib"}}}\n' "$backend" >app/module.json
    reject 'Conflicting library generation' app "$facts" "negative-$backend" "$backend"
    mv orig lib/helper.phs
    cp good app/main.phs
    manifest ../lib "$root/runtime_next/src/core/library.json"
    cp lib/helper.phs orig
    sed -i 's/+ 1/+ 2/' lib/helper.phs
    touch -r orig lib/helper.phs
    build app "source-$backend" "$backend"
    execute "source-$backend" 43
    php -r '
        $n=json_decode(file_get_contents("report"),true)["native"];
        $count=isset($n["compiled"]) ? count($n["compiled"]) : substr_count($n["stdout"]," -c ");
        echo "consumer objects compiled after body edit: $count\n";
        if ($count || !($n["linked"]??true)) exit(1);
    '
    build app "clean-$backend" "$backend"
    execute "clean-$backend" 43
    for f in "source-$backend/gen/"*.ll "source-$backend/gen/units/"*/*.cpp; do
        [[ -f $f ]] || continue
        cmp "$f" "clean-$backend/gen/${f#*/gen/}"
    done
    cp lib/ops.phs previous
    sed -i 's/plusone(int $x)/plusone(int $x, int $extra)/' lib/ops.phs
    if php "$root/compiler/main.php" build app "$facts" "source-$backend/gen" "source-$backend/bin" "$work/config.json" "--ir-$backend" >failure 2>&1 ||
        ! grep -Ei 'argument|parameter|arity' failure; then cat failure; exit 1; fi
    cp previous lib/ops.phs
    sed -i 's/export function plusone/function plusone/' lib/ops.phs
    reject 'Unknown function' app "$facts" "source-$backend" "$backend"
    execute "source-$backend" 43
    mv previous lib/ops.phs
    mv orig lib/helper.phs
    build app "source-$backend" "$backend"
    execute "source-$backend"
    printf '{"name":"client","sources":["main.phs"],"dependencies":{"sdk-core":{"path":"%s"},"math":{"path":"../lib"}}}\n' "$root/runtime_next/src/core/library.json" >app/module.json
    build app "source-$backend" "$backend"
    execute "source-$backend"
    # A failed publication must leave the installed generation usable.
    build lib "installed-$backend/math-build" "$backend"
    cp "installed-$backend/math-build/bin/module.json" checkpoint
    cp lib/ops.phs previous
    echo 'export function bad(): string {return "bad";}' >>lib/ops.phs
    reject 'Unsupported export' lib "$facts" "installed-$backend/math-build" "$backend"
    cmp checkpoint "installed-$backend/math-build/bin/module.json"
    mv previous lib/ops.phs
done
echo 'Visibility, transitive linking, stale artifacts, incremental change and recovery passed'
# C++ and raw IR sanitizer instrumentation for both provider and consumer.
# The separate native driver also proves the provider has no startup dependency.
for backend in cpp llvm; do
    mkdir "checked-$backend"
    php -r '
        $j=json_decode(file_get_contents($argv[1]),true,flags:JSON_THROW_ON_ERROR);
        $sym=$j["functions"]["Math\\plusone"]["symbol"];
        echo "extern \"C\" long $sym(long);\nint main() { return $sym(41) == 42 ? 0 : 1; }\n";
    ' installed-"$backend"/math/*/interface.json >driver.cpp
    if [[ $backend == llvm ]]; then
        for f in math-llvm/gen/library-llvm/*.ll; do
            sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f" >"checked-llvm/${f##*/}"
        done
        files=(checked-llvm/*.ll)
    else
        files=(math-cpp/gen/library-cpp/*.cpp)
    fi
    clang++ -O1 -fsanitize=address,undefined -fno-sanitize-recover=all -std=c++23 -stdlib=libc++ -Wno-override-module \
        -I"$root/runtime/generated/public" driver.cpp "${files[@]}" -o "checked-$backend/test"
    ASAN_OPTIONS=detect_leaks=1 "checked-$backend/test"
done
echo 'Both instrumented provider checks passed'
cat >app/main.phs <<'PHS'
$x = 0;
while ($x < 10000000) {
    $x = Math\plusone($x);
}
if ($x !== 10000000) { return 1; }
return 0;
PHS
for provider in cpp llvm; do
    manifest "../installed-$provider/math" "../installed-$provider/core"
    for backend in cpp llvm; do
        dir=hot-$provider-$backend
        build app "$dir" "$backend"
        python3 - "$dir/bin/program" <<'PY'
import statistics, subprocess, sys, time
samples = []
for i in range(12):
    start = time.perf_counter_ns()
    subprocess.run([sys.argv[1]], check=True)
    samples.append((time.perf_counter_ns() - start) / 10_000_000)
print(sys.argv[1], 'median ns/iteration including startup', round(statistics.median(samples[1:]), 3))
PY
    done
done
