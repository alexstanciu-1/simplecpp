#!/usr/bin/env bash
# On demand. Every archive consumer starts without provider source or generated units.
set -euo pipefail
export XDEBUG_MODE=off
root=$PWD
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
mkdir app lib relay
echo '{"kind":"library","name":"pick","sources":["ops.phs"]}' >lib/module.json
cat >lib/ops.phs <<'PHS'
namespace Values;
function local<T>(T $x): T { return $x; }
export function borrowed<T>(const T &$x): T { return $x; }
export function identity<T>(T $x): T { return local<T>($x); }
export function pick<A,B>(A $a, B $b): B { return $b; }
export function add_ten<T>(T $x): T where T: Integer { return $x + 10; }
PHS
cat >relay/ops.phs <<'PHS'
namespace Values;
function local<T>(T $x): T { return $x; }
export function relay<A,B,C>(A $a, B $b, C $c): A { $tmp A = local<A>($a); return pick<C,A>($c, $tmp); }
PHS
cat >app/main.phs <<'PHS'
use function Values\identity as keep;
struct Hotel { public string $name = "hello"; public int $id = 32; public string $address = "Paris"; }
struct Wide { public int $a = 1; public int $b = 2; public int $c = 3; public int $d = 4; public int $e = 5; }
$a Hotel = new Hotel();
$b Hotel = Values\relay<Hotel,bool,string>($a, true, "scope");
$borrowed = Values\borrowed<Hotel>($a);
$a->name = "changed";
if ($borrowed->name !== "hello") { return 15; }
if ($b->name !== "hello" || $b->address !== "Paris" || $b->id !== 32) { return 3; }
$w Wide = new Wide();
$z Wide = keep<Wide>($w);
if ($z->e !== 5) { return 4; }
$txt ?string = "active";
$copy ?string = keep($txt);
$txt = null;
if ($copy !== "active" || keep($txt) !== null) { return 5; }
$x ?Hotel = $a;
$y ?Hotel = keep($x);
$x = null;
if ($y === null || keep($x) !== null) { return 6; }
$builder = text_builder_create();
text_builder_append_string($builder, "start");
$next = keep($builder);
text_builder_append_string($next, "!");
if (text_builder_to_string($builder) !== "start" || text_builder_to_string($next) !== "start!") { return 7; }
$e = Exception::make("hello");
$f = keep($e);
if ($f->get_message() !== "hello") { return 8; }
$floats vector<float> = [1.25, 2.5];
$numbers = keep($floats);
if ($numbers[1] !== 2.5) { return 11; }
$flags hash<bool,string> = [];
$flags["ready"] = true;
$second = keep($flags);
$flags["ready"] = false;
if (!$second["ready"]) { return 12; }
$table hash<Hotel,string> = [];
$table["first"] = $b;
$other = keep($table);
if ($other["first"]->name !== "hello") { return 13; }
$optional ?vector<int> = null;
$copied = keep($optional);
if ($copied !== null) { return 14; }
$n byte = 245;
if (Values\add_ten<byte>($n) !== (byte)255) { return 9; }
if (keep("test") !== "test") { return 1; }
if (Values\pick<bool,int>(true, 3) !== 3) { return 2; }
return Values\add_ten<int>(Values\relay<int,bool,string>(32,true,"x"));
PHS
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-O2","-I","'$root'/runtime/generated/public"],"cache":"'$root'/build/clang/native-qualification"}' >config.json
build() {
    local begin=$EPOCHREALTIME
    php "$root/compiler/main.php" build "$1" "$root/build/clang/native-layout/facts.json" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report || { tail -c 1900 report; exit 1; }
    awk -v t="$begin" -v end="$EPOCHREALTIME" -v b="$2" 'BEGIN{printf "%s %.1f ms\n",b,1000*(end-t)}'
}
consumer() {
    local code=0
    build app "$1" "$2"
    "$1/bin/program" || code=$?
    [[ $code == 42 ]] || { echo "unexpected exit $code"; exit 1; }
    stat -Lc '%s bytes' "$1/bin/program"
    build app "$1" "$2"
    php -r '$j=json_decode(file_get_contents("report"),true);if($j["rebuilt"]||($j["native"]["linked"]??false))exit(1);'
}
manifest() {
    echo '{"kind":"library","name":"relay","sources":["ops.phs"],"dependencies":{"pick":{"path":"../'$1'"}}}' >relay/module.json
    echo '{"name":"app","general_api":true,"sources":["main.phs"],"dependencies":{"pick":{"path":"../'$1'"},"relay":{"path":"../'$2'"}}}' >app/module.json
}
for provider in cpp llvm; do
    manifest lib relay
    consumer source-$provider "$provider"
    build lib base-$provider "$provider"
    mv "base-$provider/bin" "installed-$provider"
    manifest installed-$provider relay
    build relay forward-$provider "$provider"
    mv "forward-$provider/bin" "package-$provider"
    nm -g --defined-only package-$provider/*/*.a | awk '/ T scpp_g_/{print $3}' | sort >names-$provider
    cat names-$provider
    [[ $(sort -u names-$provider | wc -l) == 7 ]]
done
cmp names-cpp names-llvm
mv lib unavailable
mv relay private
for provider in cpp llvm; do
    echo '{"name":"app","general_api":true,"sources":["main.phs"],"dependencies":{"pick":{"path":"../installed-'$provider'"},"relay":{"path":"../package-'$provider'"}}}' >app/module.json
    for target in cpp llvm; do consumer "$provider-$target" "$target"; done
done
echo 'All six source/archive cases passed'
qa="$root/compiler/tests/compiler_capabilities/libraries"
(cd "$root"; bash "$qa/element_matrix.sh" "$work")
echo '62 independent Element clients checked on each backend'
for provider in cpp llvm; do
    php -r '
        foreach(array_slice($argv,1) as $path) foreach(json_decode(file_get_contents($path),true)["functions"] as $name=>$row) {
            $id=strtoupper(explode("\\",$name)[1]); $abi=$row["abi"];
            if (!in_array($id,["ADD_TEN","RELAY"])) continue;
            $inputs=count($row["generic"]["parameters"]);
            $args=array_merge(array_fill(0,count($abi["projections"]),"const scpp_generic::descriptor*"),array_fill(0,$inputs,"const void*"),["void*"]);
            echo "#define $id ".$abi["symbol"]."\nextern \"C\" void $id(".implode(",",$args).");\n";
        }' installed-$provider/*/interface.json package-$provider/*/interface.json >exports.hpp
    flags=(-std=c++23 -stdlib=libc++ -O1 -fsanitize=address,undefined -fno-sanitize-recover=all -Wno-override-module -I. -I"$root/compiler/05_backend/native" -I"$root/runtime/generated/public")
    if [[ $provider == cpp ]]; then
        files=(base-cpp/gen/library-cpp/*.cpp forward-cpp/gen/library-cpp/*.cpp)
        client=(cpp-cpp/gen/entry.cpp cpp-cpp/gen/units/*/*.cpp)
    else
        files=()
        client=()
        for f in base-llvm/gen/library-llvm/*.ll forward-llvm/gen/library-llvm/*.ll llvm-llvm/gen/*.ll; do
            dst=asan-"${f##*/}"
            sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f" >"$dst"
            if [[ $f == llvm-llvm/* ]]; then client+=("$dst"); else files+=("$dst"); fi
        done
        while read -r f; do client+=("$f"); done < <(find llvm-llvm/gen -name '*.cpp')
    fi
    sdk=("$root"/build/clang/libscpp_{llvm_support,json,runtime}.a)
    driver=()
    if [[ $provider == llvm ]]; then
        [[ ! -e base-llvm/gen/library-llvm/integer_error.cpp ]]
        driver+=("${sdk[0]}")
    fi
    env -u CPLUS_INCLUDE_PATH clang++ "${flags[@]}" -stdlib=libstdc++ "$qa/generic_driver.cpp" "${files[@]}" "${driver[@]}" -o driver
    ASAN_OPTIONS=detect_leaks=1 ./driver
    clang++ "${flags[@]}" "${client[@]}" "${files[@]}" "${sdk[@]}" -o checked
    status=0
    ASAN_OPTIONS=detect_leaks=1 ./checked || status=$?
    [[ $status == 42 ]]
    echo "$provider instrumented provider, rollback and consumer passed"
done
cp app/main.phs original.phs
echo 'return Values\add_ten<string>("bad");' >app/main.phs
if php "$root/compiler/tools/lowered_ir.php" cpp "$work/app/module.json" bad >bad.log 2>&1 || ! grep -Fq 'must satisfy Integer' bad.log; then cat bad.log; exit 1; fi
mv original.phs app/main.phs
# Reject a repackaged interface whose projection no longer matches its frozen signature.
cp installed-llvm/module.json original
php -r '
    $root="installed-llvm"; $m=json_decode(file_get_contents("original"),true);
    $i=json_decode(file_get_contents("$root/".$m["publication"]."/interface.json"),true);
    $i["functions"]["Values\\pick"]["abi"]["projections"][0][0]=0;
    $bytes=json_encode($i); $h=$m["publication"]=hash("sha256",$bytes); mkdir("$root/$h");
    file_put_contents("$root/$h/interface.json",$bytes); file_put_contents("$root/module.json",json_encode($m));
'
if php "$root/compiler/tools/lowered_ir.php" cpp "$work/app/module.json" bad >bad.log 2>&1 || ! grep -Fq 'Invalid generic interface' bad.log; then cat bad.log; exit 1; fi
mv original installed-llvm/module.json
mkdir change
echo '{"kind":"library","name":"change","sources":["ops.phs"]}' >change/module.json
echo '{"name":"app","sources":["main.phs"],"dependencies":{"change":{"path":"../change"}}}' >app/module.json
cat >app/main.phs <<'PHS'
function call_it<A,B,C>(A $a, B $b, C $c): A { return choose<A,B,C>($a,$b,$c); }
if (call_it<int,string,bool>(42,"sample",true) !== 42) {return 1;}
return plus<int>(32);
PHS
for backend in cpp llvm; do
    cat >change/ops.phs <<'PHS'
export function choose<A,B,C>(A $a, B $b, C $c): A { $q B = $b; return $a; }
export function plus<T>(T $x): T where T: Integer { return $x + 10; }
PHS
    out=edit-$backend
    consumer "$out" "$backend"
    sed -i 's/+ 10/+ 11/' change/ops.phs
    build app "$out" "$backend"
    php -r '$n=json_decode(file_get_contents("report"),true)["native"];
        $count=isset($n["compiled"])?count($n["compiled"]):substr_count($n["stdout"], " -c ");
        if ($count || !($n["linked"]??true)) exit(1);'
    code=0
    "$out/bin/program" || code=$?
    [[ $code == 43 ]]
    sed -i 's/\$q B = \$b/\$q C = \$c/' change/ops.phs
    build app "$out" "$backend"
    php -r '$n=json_decode(file_get_contents("report"),true)["native"];
        $count=isset($n["compiled"])?count($n["compiled"]):substr_count($n["stdout"], " -c ");
        if (!$count) exit(1);'
    build app "clean-$backend" "$backend"
    for f in "$out/gen/"*.ll "$out/gen/units/"*/*.cpp; do
        [[ -f $f ]] || continue
        cmp "$f" "clean-$backend/gen/${f#*/gen/}"
    done
    for bin in "$out" "clean-$backend"; do
        code=0
        "$bin/bin/program" || code=$?
        [[ $code == 43 ]]
    done
    echo "$backend incremental relink, projection change and clean equivalence passed"
done
# Same source calculation and units. Vary only visibility and location of the generic body.
cat >app/main.phs <<'PHS'
$x = 0;
while ($x < 100000000) { $x = plus<int>($x); }
if ($x !== 100000000) { return 1; }
return 0;
PHS
for backend in cpp llvm; do
    for mode in archive shared default; do
        dir=hot-$backend-$mode
        unset SCPP_GENERIC_VISIBILITY
        if [[ $mode == archive ]]; then
            echo '{"name":"app","sources":["main.phs"],"dependencies":{"pick":{"path":"../installed-'$backend'"}}}' >app/module.json
            sed -i 's/plus<int>/Values\\add_ten<int>/' app/main.phs
        else
            sed -i 's/Values\\add_ten<int>/plus<int>/' app/main.phs
            echo '{"name":"app","sources":["main.phs","helper.phs"]}' >app/module.json
            echo 'function plus<T>(T $x): T where T: Integer { return $x + 10; }' >app/helper.phs
            if [[ $mode == shared ]]; then export SCPP_GENERIC_VISIBILITY=shared; fi
        fi
        build app "$dir" "$backend"
        stat -Lc '%s bytes' "$dir/bin/program"
        if [[ $mode == default ]]; then mv app/helper.phs helper-$backend; fi
    done
done
python3 - <<'PY'
from pathlib import Path
import statistics, subprocess, time
programs = sorted(Path().glob("hot-*/bin/program"))
samples = {p:[] for p in programs}
for i in range(12):
    for p in programs[i%6:] + programs[:i%6]:
        start = time.perf_counter_ns()
        subprocess.run([p], check=True)
        samples[p].append((time.perf_counter_ns()-start)/10000000)
for p, values in samples.items():
    print(p, "median ns/iteration incl startup", round(statistics.median(values[1:]),3))
PY
