#!/usr/bin/env bash
# On demand on dev002. Use a fresh output directory per compiler revision.
set -euo pipefail
out=${1:?output directory}
mkdir -p "$out/app"
out=$(realpath "$out")
echo '{"name":"textbench","entry":"main.phs","general_api":true,"sources":["main.phs"]}' >"$out/app/module.json"
cat >"$out/app/main.phs" <<'PHS'
function exercise(const string &$seed, int $n):int {
    $sum = 0;
    for ($i=0; $i<$n; ++$i) {
        $s string = $seed;
        $s .= "a\0b";
        $sum += strlen($s) + (int)$s[0];
        if ($s === $seed) {return 1;}
    }
    return $sum;
}
$short = "short";
$long = "abcdefghijklmnopqrstuvwxyz012345";
echo exercise($short,500000), ":", exercise($long,500000);
return 0;
PHS
echo '{"cxx":"clang++","flags":["-std=c++23","-stdlib=libc++","-O2","-I","'$PWD'/runtime/generated/public"],"cache":"'$PWD'/build/clang/native-qualification"}' >"$out/config.json"
python3 - "$out" <<'PY'
import pathlib,statistics,subprocess,sys,time
root=pathlib.Path(sys.argv[1])
for backend in ("cpp","llvm"):
    builds=[]
    for i in range(6):
        base=root/(backend+str(i))
        start=time.perf_counter_ns()
        subprocess.run(["php","compiler/main.php","build",root/"app","build/clang/native-layout/facts.json",base/"gen",base/"bin",root/"config.json","--ir-"+backend],check=True,stdout=(root/"report").open("w"))
        builds.append((time.perf_counter_ns()-start)/1e6)
    exe=base/"bin/program"
    runs=[]
    for _ in range(12):
        start=time.perf_counter_ns()
        result=subprocess.check_output([exe])
        runs.append((time.perf_counter_ns()-start)/1e6)
        assert result==b"61500000:66000000",result
    print(backend, "build ms",statistics.median(builds[1:]),"ns/iteration",statistics.median(runs[1:]),"bytes",exe.stat().st_size)
PY
