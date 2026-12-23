#!/usr/bin/env bash
# Pass two independent collections SDK roots. No inherited experiment flags.
set -euo pipefail
unset SCPP_COMPACT_BUFFER SCPP_SHARED_GENERICS
root=$PWD
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
mkdir app helper
echo '{"kind":"library","name":"helper","sources":["api.phs"]}' >helper/module.json
cat >helper/api.phs <<'PHS'
export function fetch(int $number):int {
    $items vector<int> = [];
    $items[] = $number;
    $groups hash<vector<int>,string> = [];
    $groups["first"] = $items;
    return $groups["first"][0];
}
export function preserve<T>(T $value):T { return $value; }
PHS
cat >app/main.phs <<'PHS'
$numbers vector<int> = [];
$numbers[] = fetch(10);
$groups hash<vector<int>,string> = [];
$groups["first"] = $numbers;
$copy = preserve<hash<vector<int>,string>>($groups);
$groups->clear();
echo $copy["first"][0];
PHS
select_sdk() {
    pin=$(cat "$1/current")
    facts="$1/$pin/native-layout/facts.json"
    echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-O2"],"cache":"'$work'/cache","sdk":{"root":"'$1'","sha256":"'$pin'"}}' >config.json
}
build() {
    php "$root/compiler/main.php" build "$1" "$facts" "$2/gen" "$2/bin" "$work/config.json" "--ir-$3" >report 2>&1 || { tail -c 1700 report; return 1; }
}
client() {
    echo '{"name":"app","sources":["main.phs"],"dependencies":{"helper":{"path":"../'$1'"}}}' >app/module.json
    build app "$2" "$3"
    test "$("$2/bin/program")" = 10
}
select_sdk "$1"
for backend in cpp llvm; do
    client helper "source-$backend" "$backend"
    build helper "published-$backend" "$backend"
done
mv helper retired
for provider in cpp llvm; do
    for target in cpp llvm; do
        client "published-$provider/bin" "$provider-$target" "$target"
        build app "$provider-$target" "$target"
        php -r '$j=json_decode(file_get_contents("report"),true,flags: JSON_THROW_ON_ERROR); if ($j["rebuilt"] || $j["native"]["linked"]) exit(1);'
        echo "Helper $provider-$target passed"
    done
done
# Same source and toolchain cache, but a different pinned collections archive.
select_sdk "$2"
if build app llvm-llvm llvm >error; then echo 'Accepted conflicting archive generation'; exit 1; fi
grep -q 'Conflicting library generation' error || { cat error; exit 1; }
select_sdk "$1"
client published-llvm/bin llvm-llvm llvm
echo 'Incompatible transitive generation rejected and recovered'
