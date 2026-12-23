#!/usr/bin/env bash
# On demand. Builds separate source and installed provider/client combinations.
set -euo pipefail
export SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=unified XDEBUG_MODE=off
root=$PWD
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
mkdir app lib
echo '{"kind":"library","name":"boxes","sources":["ops.phs"]}' >lib/module.json
cp "$root/compiler/tests/compiler_capabilities/libraries/records.inc" lib/ops.phs
cat >app/main.phs <<'PHS'
struct Label { public string $text; }
$b Box<int>;
$b->append(9);
$s Box<string>;
$s->append("alpha");
$x Label;
$x->text="an owned string longer than the inline limit";
$r Box<Label>;
$r->append($x);
$x->text="changed";
$y=$r->get();
if ($y->text !== "an owned string longer than the inline limit") {return 1;}
if ($r->size() !== 1) {return 2;}
$s->clear();
$s->append($y->text);
$outer Box<Box<string>>;
$outer->append($s);
$backup=$outer;
$s->clear();
$outer->clear();
$nested=$backup->get();
if ($nested->get() !== $y->text) { return 3; }
$pair PairStore<Box<string>,int>;
$pair->store(42,$nested);
if (count($pair)!==1) {return 13;}
foreach ($pair as $owned) {if ($owned[0]!==$y->text) {return 14;}}
$many Box<PairStore<Box<string>,int>>;
$many->append($pair);
$row=$many->get();
$item=$row->first();
if ($row->key() !== 42 || $item->get() !== $y->text) {return 4;}
$s->append("alpha");
$s[]=$s[0];
$s[0]="changed";
foreach ($s as $i => $text) {echo $i;echo $text;}
$m Dict<int,string>;
if (!empty($m)) {return 5;}
$m["abc"]=5;
$m["xy"]=6;
$m["abc"]=8;
if (count($m)!==2 || !$m->has("xy") || $m->has("missing")) {return 6;}
foreach ($m as $k => $v) {echo $k;echo $v;}
$words Dict<string,int>;
$words[7]="";
if (!isset($words[7]) || isset($words[8]) || !$words->has(7) || $words[7] !== "") {return 7;}
$words[7]=$s[1];
echo $words->at(7);
try {echo $m["missing"];return 8;} catch (Exception $e) {echo "caught";}
if (count($m)!==2 || $m["abc"]!==8) {return 9;}
function observe(const Box<string> &$b):string {return $b[0];}
if (observe($s)!=="changed") {return 10;}
try {$m->fail_after_key("an allocation backed key to be released");return 11;} catch (Exception $e) {echo "rollback";}
if (count($m)!==2 || $m["abc"]!==8) {return 12;}
echo $b->get();
echo $s->get();
$nestedMap Dict<Box<string>,string>;
$nestedMap["a"]=$s;
$s->clear();
$q=$nestedMap["a"];
echo $q[0];
$rows Box<Dict<int,string>>;
$rows[]=$m;
$mc=$rows[0];
echo $mc["abc"];
foreach ($rows as $record) {echo $record["xy"];}
PHS
cat "$root/compiler/tests/compiler_capabilities/libraries/composed.inc" >>app/main.phs
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-I","'$root'/runtime/generated/public","-I","'$root'/compiler/05_backend/native"],"cache":"'$root'/build/clang/native-qualification"}' >config.json
expected=0changed1alphaabc8xy6alphacaughtrollback9changedchanged86
instrument() {
    local backend=$1
    local files=()
    if [[ $backend == llvm ]]; then
        mkdir checked
        for f in provider-llvm/gen/library-llvm/*.ll source-llvm/gen/*.ll; do
            sed '/^define /s/\( personality\| {\)/ sanitize_address\1/' "$f" >"checked/${f##*/}"
        done
        files=(checked/*.ll "$root/build/clang/libscpp_llvm_support.a")
        if [[ -f source-llvm/gen/runtime_bindings.cpp ]]; then files=(source-llvm/gen/runtime_bindings.cpp "${files[@]}"); fi
    else
        files=(provider-cpp/gen/library-cpp/*.cpp source-cpp/gen/entry.cpp source-cpp/gen/units/app/*.cpp)
    fi
    clang++ -O1 -fsanitize=address,undefined -fno-sanitize-recover=all -std=c++23 -stdlib=libc++ -Wno-override-module \
        -I"$root/runtime/generated/public" -I"$root/compiler/05_backend/native" "${files[@]}" "$root/build/clang/libscpp_runtime.a" -o checked-$backend
    actual=$(ASAN_OPTIONS=detect_leaks=1 ./checked-$backend)
    test "$actual" = "$expected"
    echo "$backend sanitized"
}
build() {
    php "$root/compiler/main.php" build "$1" "$root/build/clang/native-layout/facts.json" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report 2>&1 || { tail -c 1800 report; return 1; }
}
manifest() {
    echo '{"name":"app","general_api":true,"sources":["main.phs"],"dependencies":{"boxes":{"path":"../'$1'"}}}' >app/module.json
}
client() {
    build app "$1" "$2"
    actual=$("$1/bin/program")
    test "$actual" = "$expected"
    if [[ $1 != source-* ]]; then
        nm -g --defined-only "$1/bin/program" >linked
        test "$(grep -c ' T scpp_g_' linked)" = 19
    fi
    echo "$1 passed"
}
manifest lib
for backend in cpp llvm;do
    client source-$backend "$backend"
    cp lib/ops.phs saved
    sed -i 's/return \$this->items->read_initialized(0);/return $this->items->read_initialized($this->items->initialized_count()-1);/' lib/ops.phs
    build app source-$backend "$backend"
    actual=$("source-$backend/bin/program")
    test "$actual" = "${expected/9changed/9alpha}"
    mv saved lib/ops.phs
    client source-$backend "$backend"
    build lib provider-$backend "$backend"
    if [[ ${SANITIZE:-0} == 1 ]]; then instrument "$backend"; fi
    cp provider-$backend/bin/module.json pin
    cp lib/ops.phs original
    sed -i 's/function at(int/function invalid(int/' lib/ops.phs
    if build lib provider-$backend "$backend" >error; then exit 1; fi
    grep -q 'List method' error || { cat error; exit 1; }
    cmp pin provider-$backend/bin/module.json
    mv original lib/ops.phs
    build lib provider-$backend "$backend"
    cmp pin provider-$backend/bin/module.json
    mv provider-$backend/bin installed-$backend
    interface=(installed-$backend/*/interface.json)
    ! grep -q 'construct_next' "$interface" || exit 1
    nm -g --defined-only installed-$backend/*/*.a >symbols
    test "$(grep -c ' T scpp_g_' symbols)" = 19
    rm -rf "provider-$backend" "source-$backend"
done
rm -rf lib
for provider in cpp llvm;do
    manifest installed-$provider
    for target in cpp llvm; do
        client "$provider-$target" "$target"
        build app "$provider-$target" "$target"
        php -r '$j=json_decode(file_get_contents("report"),true);if($j["rebuilt"]||($j["native"]["linked"]??false))exit(1);'
        # Change only a client field offset and compare incremental and clean consumers.
        if [[ $provider == "$target" ]]; then
            cp app/main.phs unmodified
            sed -i 's/public byte $tag; public string $key;/public string $key; public byte $tag;/' app/main.phs
            client "$provider-$target" "$target"
            client "clean-$target" "$target"
            mv unmodified app/main.phs
            client "$provider-$target" "$target"
        fi
    done
done
cp app/main.phs accepted
if SCPP_COMPACT_BUFFER=0 build app denied cpp >error; then exit 1; fi
grep -q 'Incompatible record storage' error || { cat error; exit 1; }
echo '$pair[]=1;' >>app/main.phs
if build app denied cpp >error; then exit 1; fi
grep -q 'appendable' error || { cat error; exit 1; }
cp accepted app/main.phs
echo 'function deny(const Box<int> &$b):void {$b->clear();}' >>app/main.phs
if build app denied cpp >error; then exit 1; fi
grep -q 'read-only' error || { cat error; exit 1; }
cp accepted app/main.phs
echo '$r->items->clear();' >>app/main.phs
if build app denied cpp >error; then exit 1; fi
grep -Eiq 'private|inaccessible|visibility' error || { cat error; exit 1; }
for invalid in 'struct Bad {public string $t;private function __destruct() {echo 1;}} $bad Box<Bad>;' \
               'struct Bad {public unique<Asset> $held;} $bad Box<Bad>;' ; do
    cp accepted app/main.phs
    echo "$invalid" >>app/main.phs
    if build app denied cpp >error; then exit 1; fi
    grep -Eq 'must satisfy (implicit )?Element|Inaccessible destructor: Bad|unique owners require move-only' error || { cat error; exit 1; }
done
