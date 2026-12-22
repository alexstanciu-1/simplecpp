"""On-demand differential callback gate. Publish both SDKs as in fields.py with regex enabled.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/regex_callbacks.py WORK
    python3 -B compiler/tests/compiler_capabilities/standard_collections/regex_callbacks.py WORK --split-rows --match typed-

The default uses the complete checked-in typed fixture. Split it when a failure
in an earlier row prevents observing independent row types or table calls.
Source trees, diagnostics, and one JSON line per group are retained under WORK.
"""
import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

from census import compile_one
from run import ENV, FLAGS, ROOT, TARGETS

FIXTURE = ROOT/'compiler/tests/fixtures/lowered_ir/regex_module'
OK = ['run', 0, b'ok'.hex(), '']
# Match the reason as well as the stage. An unpublished function is a gap
# even if the same source also contains an invalid count or subject.
REJECT = {
    'reject-count-literal': ('preg_replace_callback("/a/", fn($r)=>"a", "a", 1, 99);',
                             'Reference argument requires stable'),
    'reject-table-count': ('$t hash<function<string(mixed)>,string> = []; $s string = ""; '
                           'preg_replace_callback_array($t, "a", 1, $s);',
                           'Reference argument requires exact storage type'),
    'reject-mixed-subject': ('$s mixed = []; $v = preg_replace_callback("/a/", fn($r)=>"", $s);',
                             'Unsupported subject type for preg_replace_callback'),
    'reject-table-subject': ('$s mixed = []; $v = preg_replace_callback_array(["/a/"=>fn($r)=>""], $s);',
                             'Unsupported subject type for preg_replace_callback_array'),
}

# Recheck compiler failures with exactly the original SDK, source and manifest.
# Standalone prepare does not activate the installed module graph.
PREPARE = r'''
namespace scpp\compiler;
require 'compiler/boot.php';
require 'compiler/host/native_build.php';
require 'compiler/host/library.php';
[, $app, $facts, $out, $toolchain, $emitter] = $argv;
$config = Native_Build::configuration($toolchain);
$config->bind_sdk($facts, $out . '/bin');
Generic_Policy::select_compact($config->collections ? true : null);
$build = new Library_Build($config, $facts, $out . '/deps', $emitter === 'llvm');
$session = $build->session($app, $out);
try {
    (new Program_Frontend())->prepare($session, Native_Target::load($facts));
} catch (compiler_diagnostic $e) {
    fwrite(STDERR, $e->diagnostic_text());
    exit(1);
}
'''


def typed_cases(split):
    rows = (FIXTURE/'callback_rows.phs').read_text()
    invoke = '\nif(check_callback_rows()!==0)return 1;echo "ok";'
    if not split:
        yield 'typed-rows', rows + invoke
        return
    parts = rows.split('\n    {\n')
    assert len(parts) == 9, 'Update the callback_rows.phs isolation probe'
    for i, block in enumerate(parts[1:]):
        setup, direct, table = block.split('        take($rendered, $ok) = ')
        for form, call in [('direct', direct), ('table', table.split('\n    }')[0])]:
            assert ('preg_replace_callback_array' in call) == (form == 'table')
            yield f'typed-{i + 1}-{form}', (parts[0] + '\n' + setup + 'take($rendered, $ok) = ' + call
                                            + '\nreturn 0;\n}' + invoke)


def cases(split):
    for name, (source, _) in REJECT.items():
        yield name, source
    yield from typed_cases(split)
    yield 'order', Path(__file__).with_name('regex_callback_order.phs').read_text()
    yield 'general', r'''
$render = function(vector<string> $row): string {return $row[0]."!";};
$s string = regex_replace_callback("/A.B/s",$render,"A\0B");
if ($s !== "A\0B!") return 1;
echo "ok";
'''
    yield 'mixed', r'''
$n int = 1;
$s string = preg_replace_callback("/(a)/",fn($r)=>(string)$r[1]."!", "aa", $n, $n);
if ($s !== "a!a" || $n !== 1) return 1;
take($s,$ok) = preg_replace_callback("/[/",fn($r)=>"", "aa",-1,$n);
if ($ok || $s !== "a!a" || $n !== 0) return 2;
echo "ok";
'''
    yield 'flags', r'''
$patterns vector<string> = ["/(?<missing>x)?(?<token>a)/"];
$render function<string(mixed)> = function(mixed $row):string {
    $absent mixed = $row["missing"];
    $token mixed = $row["token"];
    if (!is_null($absent[0]) || (int)$absent[1] !== -1 || (int)$token[1] !== 2) return "bad";
    return (string)$token[0] . "!";
};
$n int = 0;
$flags int = PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL;
$x string = preg_replace_callback($patterns,$render,"αa",-1,$n,$flags);
if ($x !== "αa!" || $n !== 1) return 1;
$table hash<function<string(mixed)>,string> = ["/(?<missing>x)?(?<token>a)/"=>$render];
take($x,$ok) = preg_replace_callback_array($table,"αa",-1,$n,$flags);
if (!$ok || $x !== "αa!" || $n !== 1) return 2;
echo "ok";
'''
    yield 'general-table', r'''
$mark string = "!";
$format function<string(vector<string>)> = fn($row) => $row[0] . $mark;
$rules hash<function<string(vector<string>)>,string> = ["/a/" => $format, "/!/" => fn($row) => "b"];
$marked string = regex_replace_callback_array($rules, "aa", 1);
if ($marked !== "aba") return 1;
echo "ok";
'''
    yield 'count-and-limit', r'''
$n int = 99;
$x string = "prior";
$rules vector<string> = ["/a/", "/[/"];
take($x,$ok) = preg_replace_callback($rules, fn($r)=>"-", "aaaa", 2, $n);
if ($ok || $n !== 2 || $x !== "prior") return 1;
$rules = [];
take($x,$ok) = preg_replace_callback($rules, fn($r)=>"-", "aaaa", -1, $n);
if (!$ok || $n !== 0 || $x !== "aaaa") return 2;
$empty vector<string> = [];
$target vector<string> = ["seed"];
take($target,$ok) = preg_replace_callback(["/a/","/[/"],fn($r)=>"", $empty, 0, $n);
if ($ok || $n !== 0 || $target[0] !== "seed") return 3;
echo "ok";
'''
    yield 'empty-table', r'''
$n int = 99;
$table hash<function<string(mixed)>,string> = [];
$s string = preg_replace_callback_array($table,"input",-1,$n);
if ($s !== "input" || $n !== 0) return 1;
echo "ok";
'''
    for name, call in [
        ('single', 'preg_replace_callback("/a/", fn($r)=>"", "a", -1, $n, 1)'),
        ('table', 'preg_replace_callback_array([], "a", -1, $n, 1)'),
        ('typed', 'preg_replace_callback("/a/", fn(vector<string> $r):string=>"bad", "a", -1, $n, PREG_OFFSET_CAPTURE)')]:
        yield 'bad-flags-'+name, '$n int = 71; try {' + call + ';} finally {echo $n;} return 99;'
    yield 'failed-table', r'''
$n int = 91;
$s string = "prior";
take($s,$ok) = preg_replace_callback_array(["/a/"=>fn($r)=>"b", "/[/"=>fn($r)=>"z"],"aa",1,$n);
if ($ok || $s !== "prior" || $n !== 91) return 1;
echo "ok";
'''
    yield 'mixed-table', r'''
$n int = 1;
$s string = preg_replace_callback_array(["/a/"=>fn($r)=>"b", "/b/"=>fn($r)=>"z"],"aa",$n,$n);
if ($s !== "za" || $n !== 2) return 1;
echo "ok";
'''
    for table in (False, True):
        call = 'preg_replace_callback_array(["/./" => $stop],"ab",-1,$n)' if table else 'preg_replace_callback("/./",$stop,"ab",-1,$n)'
        yield 'throw-' + ('table' if table else 'single'), r'''
$n int = 91;
$stop function<string(mixed)> = function(mixed $row):string {
    if ((string)$row[0] === "b") throw new Exception("stop");
    return "a";
};
$out string = "prior";
$caught=false;
try {take($out,$ok)=CALL;} catch(Exception $e){$caught=$e->get_message()==="stop";}
if (!$caught || $n !== EXPECTED || $out !== "prior") return 1;
echo "ok";
'''.replace('CALL', call).replace('EXPECTED','91' if table else '2')
    for kind, shape, value, subscript in [
        ('list','vector<string>','["aaa","miss"]','0'),
        ('integer-map','hash<string,int>','[17=>"aaa", 9=>"miss"]','17'),
        ('text-map','hash<string,string>','["z"=>"aaa", "a"=>"miss"]','"z"'),
    ]:
        for op, expr in [
            ('single','preg_replace_callback("/a/", fn($r)=>"z", $items, 1, $n)'),
            ('patterns','preg_replace_callback(["/a/","/b/"],fn($r)=>((string)$r[0]==="a"?"b":"z"),$items,1,$n)'),
            ('table','preg_replace_callback_array(["/a/"=>fn($r)=>"b","/b/"=>fn($r)=>"z"],$items,1,$n)')]:
            yield kind+'-'+op, f'''
$items {shape} = {value};
$n int = 99;
$out {shape} = {expr};
if ($n !== {1 if op=='single' else 2} || count($out)!==2 || (string)$out[{subscript}] !== "zaa" || (string)$items[{subscript}] !== "aaa") return 1;
echo "ok";
'''


def probe(trial, spec, provider, target, sdk):
    pair = provider + '-' + target
    base = trial / pair
    base.mkdir()
    cwd, layout = (trial/'isolated', sdk) if sdk else (ROOT, ROOT/'build/clang')
    config = base/'config.json'
    options = dict(cxx='clang++', flags=list(FLAGS), cache=str(base/'cache'))
    if sdk:
        options['sdk'] = dict(root=str(sdk.parent), sha256=sdk.name)
    else:
        options['flags'] += ['-I', str(ROOT/'runtime/generated/public')]
    config.write_text(json.dumps(options))
    counts = Counter()
    with (base/'rows.jsonl').open('w') as stream:
        for name, body in spec.items():
            dest = base/name
            row = compile_one(cwd, layout, config, dest, body, target, modules=('regex',))
            if row[0] in ('build', 'source'):
                check = subprocess.run(['php', '-r', PREPARE, dest/'app', layout/'native-layout/facts.json',
                                        dest/'prepare', config, target], cwd=cwd, env=ENV, capture_output=True, timeout=30)
                assert check.returncode in (0, 1), check.stderr
                row[0] = 'admission' if check.returncode else 'emission'
            message = (b'unsupported regex callback capture flags' if name == 'bad-flags-single'
                       else b'capture flags do not match callback row')
            wanted = (['run', 1, b'71'.hex(), message.hex()]
                      if name.startswith('bad-flags') else OK)
            observed = row[:]
            if observed[0] == 'run' and name.startswith('bad-flags'):
                observed[3] = bytes.fromhex(row[3]).removesuffix(b'\n').hex()
            if name in REJECT:
                matches = row[0] == 'admission' and REJECT[name][1] in row[1]
            else:
                matches = observed == wanted
            status = 'pass' if matches else row[0]
            print(json.dumps([name, *row]), file=stream, flush=True)
            print(pair, name, status, '' if status=='pass' else str(row[1:])[:190], flush=True)
            counts[status] += 1
    print(pair, dict(counts), flush=True)
    return counts['pass'] == len(spec)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--match', default='.')
    parser.add_argument('--split-rows', action='store_true')
    parser.add_argument('--provider', choices=TARGETS, action='append')
    parser.add_argument('--jobs', type=int, choices=range(1, 4), default=1)
    args = parser.parse_args()
    trial = Path(tempfile.mkdtemp(prefix='callbacks-', dir=args.work.resolve()))
    pairs = list(cases(args.split_rows))
    assert len(dict(pairs)) == len(pairs)
    selected = {name:body for name, body in pairs if re.search(args.match, name)}
    assert selected
    print(trial, len(selected), flush=True)
    for folder in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT/folder, trial/'isolated'/folder, ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    modes = [('production', None)]
    for provider in args.provider or TARGETS:
        folder = args.work / ('sdk-' + provider)
        pin = (folder/'current').read_text().strip()
        installed = trial/'installed'/pin
        shutil.copytree(folder/pin, installed)
        modes.append((provider, installed))
    with ThreadPoolExecutor(max_workers=args.jobs) as pool:
        tasks = [pool.submit(probe, trial, selected, mode, target, sdk) for mode, sdk in modes for target in TARGETS]
        passed = [task.result() for task in tasks]
    if not all(passed):
        raise SystemExit(1)
