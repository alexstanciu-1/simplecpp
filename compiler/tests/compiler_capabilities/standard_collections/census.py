"""On-demand production vs installed SDK census. Run at checkout root.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/census.py WORK --jobs 4

Build scpp_runtime, scpp_llvm_support and scpp_compiler_publication first.
Use the same WORK/sdk-{cpp,llvm} publications as fields.py. All generated
sources, diagnostic logs and results stay under WORK. Restrict cases via
--match REGEX or run against one --provider. Exit nonzero on any difference.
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

from run import ENV, FLAGS, ROOT, TARGETS

FIXTURES = ROOT / 'compiler/tests/fixtures/lowered_ir/runtime_module'


def corpus():
    # Keep one literal-only call per helper. Restrict extraction to the
    # fixture's successful calls. Failure and effect cases use their own setup.
    format_source = (FIXTURES/'format.phs').read_text().split('function check_string_bindings()', 1)[1]
    format_source = format_source.split('function check_string_defaults()', 1)
    body = format_source[0] + format_source[1].split('return 0;', 1)[0]
    arg = r'(?:"(?:[^"\\]|\\.)*"|-?\d+|true|false|STR_PAD_BOTH)'
    expression = re.compile(r'\b([a-z][a-z_0-9]*)\((' + arg + r'(?:,\s*' + arg + r')*)\)')
    seen = set()
    for match in expression.finditer(body):
        name = match[1]
        if name in seen:
            continue
        seen.add(name)
        call = match[0]
        if name in ('stripos', 'strpos', 'strripos', 'strrpos', 'stristr', 'strrchr'):
            yield 'php.' + name, f'take($part,$found) = {call}; if ($found) {{ echo $part; }} else {{ echo "missing"; }}'
        elif name == 'str_getcsv':
            yield 'php.' + name, f'$fields={call}; echo $fields[1];'
        else:
            yield 'php.' + name, f'echo {call};'
    assert len(seen) >= 50, seen

    text = (FIXTURES/'text.phs').read_text()
    yield 'builder.parts', text[text.index('function check_text_builders'):text.index('function reject_builder_reserve')] + '\necho check_text_builders();'
    yield 'builder.text', '$b = text_builder_create(); text_builder_append_int($b, -23); echo text_builder_to_string($b);'
    yield 'builder.items', '$b = string_parts_builder_create(); string_parts_builder_append_int($b, 23); echo string_parts_builder_to_string($b);'
    for name, args in {
        'byte_len': '', 'byte_at': ',1', 'byte_slice': ',1,2',
        'byte_slice_equals': r',0,2,"é"', 'utf8_is_valid': '',
        'utf8_codepoint_count': '', 'utf8_codepoint_at': ',1',
        'utf8_slice_codepoints': ',0,2',
    }.items():
        yield 'str.' + name, fr'echo string_{name}("é\0x"{args});'
    yield 'str.find', 'take($off,$ok) = string_byte_find("aZ","Z",1); if ($ok) { echo $off; } else { echo "missing"; }'
    yield 'str.find_if', 'take($off,$ok) = string_byte_find_if("aZ",fn(int $v):bool => $v===90); if ($ok) { echo $off; } else { echo "missing"; }'
    yield 'str.ord', 'echo ord("A"),ord("");'
    yield 'str.concat', r'$s="constant value with heap storage"; $s.="\0alpha"; echo $s."!";'
    yield 'str.index', r'$s="é\0x"; echo $s[1];'
    yield 'str.replace_count', '$n=0; echo str_replace("a","!","aBa",$n),$n;'
    yield 'str.format', 'echo number_format(1234.125,2);'
    yield 'str.compare', 'echo "a" <=> "b", "ab" === "ab", "a" < "z";'
    yield 'str.split', 'echo implode("|",explode(",","a,b,c"));'
    yield 'str.csv', 'echo implode("|",str_getcsv("a,b,c"));'
    yield 'str.hash', 'echo hash_string("abc");'
    yield 'scalar.math', '$a int=12; $b float=2.5; echo $a+$b,$a*$b,$a/$b,$a%5;'
    yield 'scalar.shift', '$a int=12; echo $a >> 1,$a << 2,$a ^ 9;'
    yield 'scalar.checked', '$x int=42; $small byte=(byte)$x; echo $small;'
    yield 'scalar.bool', 'echo true,false,null;'
    for kind, value in [('int', '23'), ('float', '3.5'), ('bool', 'true'), ('null', 'null')]:
        yield 'scalar.cast_' + kind, f'echo (string){value};'
    yield 'scalar.parse', '$value="+123"; echo (int)$value;'
    yield 'scalar.types', 'echo is_int(7),is_float(2.5),is_null(null),is_string(""),is_bool(false);'
    yield 'scalar.nullable', '$n ?int=null; echo $n??23; $n=9; echo $n??42;'
    yield 'scalar.default', '$s ?string=null; echo $s??"ok"; $s="present"; echo $s??"absent";'
    yield 'scalar.interpolation', '$n=3; $s="word"; echo "$n/$s";'
    yield 'scalar.exception', 'try { throw new Exception("stop"); } catch (Exception $e) { echo $e->get_message(); }'

    v = '$v vector<int> = [0,-5,0,9]; '
    h = '$h hash<int,int> = [1=>-5,3=>9]; '
    w = '$w vector<string> = ["", "0", "hello"]; '
    d = '$d hash<string,string> = ["s"=>"a", "m"=>"xyz"]; '
    for group, init, variable, key in [('vector', v, '$v', '1'), ('hash', h, '$h', '3'),
                                        ('strings', w, '$w', '2'), ('map', d, '$d', '"s"')]:
        yield group+'.count', init+f'echo count({variable});'
        yield group+'.copy', init+f'$copy={variable}; {variable}->clear(); echo $copy[{key}],count({variable});'
        yield group+'.foreach', init+f'foreach ({variable} as $key=>$value) {{ echo $key,$value; }}'
        yield group+'.predicate', init+f'echo is_array({variable});'
        yield group+'.has', init+f'echo {variable}->has({key});'
        yield group+'.contains', init+f'echo in_array({variable}[{key}],{variable},true);'
        yield group+'.filter', init+f'$result=array_filter({variable}); echo count($result);'
    yield 'map.remove', d+'$d->remove("s"); $d["s"]="end"; foreach ($d as $k=>$s) { echo $k,$s; }'
    yield 'map.join', d+'echo implode(":", $d);'
    yield 'map.query', d+'echo http_build_query($d);'
    yield 'vector.query', v+'echo http_build_query($v);'
    yield 'vector.append', v+'$v[]=$v[1]; $v[1]+=2; echo $v[4],$v[1];'
    yield 'vector.arguments', '$v=cli_arguments(); echo count($v);'
    yield 'strings.join', w+'echo implode(":",$w);'
    yield 'strings.append', w+'$w[]=$w[2]; $w[2].="!"; echo $w[3],$w[2];'
    for name, init, arg in [('collection', v, '$v'), ('sequence', v, '$v'), ('keyed', h, '$h')]:
        yield name+'.map', init+f'$r={name}_map({arg},fn(int $i):int => $i+1); echo $r[1];'
        yield name+'.filter', init+f'$r={name}_filter({arg},fn(int $i):bool => $i>0); echo count($r);'
    yield 'vector.map', v+'$r=array_map(fn(int $i):int => $i+1,$v); echo $r[1];'
    yield 'strings.map', w+'$r=array_map(fn(string $s):int => strlen($s),$w); echo $r[2];'


def diagnostic(result):
    detail = result.stderr.strip()
    try:
        report = json.loads(result.stdout)
        native = report.get('native', {})
        detail += '\n' + native.get('stdout', '') + '\n' + native.get('stderr', '')
    except (ValueError, AttributeError, TypeError):
        detail += '\n' + result.stdout
    for category, pattern in [
        ('missing-header', r"fatal error: '([^']+)' file not found"),
        ('undefined', r"undefined (?:reference to [`']|symbol: )([^'\n]+)"),
        ('compiler-crash', r'(?:Fatal error|Uncaught)[: ]+([^\n]+)'),
        ('native', r'(?:fatal )?error: ([^\n]+)'),
        ('source', r'main\.(?:phs|js|cpp):\d+:\d+: ([^\n]+)'),
    ]:
        match = re.search(pattern, detail)
        if match:
            return [category, match[1][:250]]
    return ['build', detail.strip()[-300:]]


def compile_one(cwd, layout, config, out, body, target, suffix='phs', modules=(), *, helpers=()):
    app = out/'app'
    app.mkdir(parents=True)
    entry = 'main.' + suffix
    manifest = dict(name='app', general_api=True, sources=[entry])
    for file, text in helpers:
        (app/file).write_text(text)
        manifest['sources'].append(file)
    if modules:
        manifest['dependencies'] = dict(runtime=dict(modules=modules))
    (app/'module.json').write_text(json.dumps(manifest))
    (app/entry).write_text(body)
    result = subprocess.run(['php', 'compiler/main.php', 'build', app, layout/'native-layout/facts.json',
                             out/'gen', out/'bin', config, '--ir-' + target],
                            env=ENV, cwd=cwd, capture_output=True, text=True, timeout=100)
    if result.returncode:
        (out/'build.log').write_text(result.stderr + '\n' + result.stdout)
        return diagnostic(result)
    if cwd != ROOT:
        bundle = json.loads(Path(json.loads(result.stdout)['manifest']).read_text())
        paths = [Path(p).resolve() for p in bundle['link_inputs']]
        assert paths and all(p.is_relative_to(layout) for p in paths), paths
    exe = out/'bin/program'
    observed = subprocess.run([exe], cwd=out, env=ENV, capture_output=True, timeout=10)
    return ['run', observed.returncode, observed.stdout.hex(), observed.stderr.hex()]


def configurations(trial, work, providers=TARGETS):
    for folder in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT/folder, trial/'isolated'/folder, ignore=shutil.ignore_patterns('tests','examples','docs'))
    modes = [('production', None)]
    for provider in providers:
        folder = work / ('sdk-' + provider)
        pin = (folder/'current').read_text().strip()
        installed = trial/'installed'/pin
        shutil.copytree(folder/pin, installed)
        assert not list(installed.rglob('*.phs'))
        modes.append((provider, installed))
    return modes


def configure(trial, mode, target, sdk):
    name = mode + '-' + target
    base = trial/name
    base.mkdir()
    flags = list(FLAGS)
    fields = dict(cxx='clang++', cache=str(base/'cache'), flags=flags)
    cwd, layout = ROOT, ROOT/'build/clang'
    if sdk:
        cwd = trial/'isolated'
        layout = sdk
        fields['sdk'] = dict(root=str(sdk.parent), sha256=sdk.name)
    else:
        fields['runtime_provider'] = 'native-reference'
        flags.extend(['-I', str(ROOT/'runtime/generated/public')])
    config = base/'toolchain.json'
    config.write_text(json.dumps(fields))
    return base, cwd, layout, config


def census(trial, cases, mode, target, sdk):
    base, cwd, layout, config = configure(trial, mode, target, sdk)
    name = base.name
    results = {}
    with (base/'rows.jsonl').open('w') as stream:
        for i, (label, body) in enumerate(cases.items()):
            try:
                row = compile_one(cwd, layout, config, base/label, body, target, modules=('json',) if label.startswith('json.') else ())
            except subprocess.TimeoutExpired as exc:
                row = ['timeout', exc.timeout]
            results[label] = row
            print(json.dumps([label, *row]), file=stream, flush=True)
            if (i+1) % 25 == 0:
                print(name, i+1, Counter(r[0] for r in results.values()), flush=True)
    return name, results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--jobs', type=int, choices=range(1,5), default=2)
    parser.add_argument('--provider', choices=TARGETS, action='append')
    parser.add_argument('--match', default='.')
    parser.add_argument('--boxed', action='store_true', help='probe the separate boxed and structural output corpus')
    parser.add_argument('--production-only', action='store_true')
    args = parser.parse_args()
    if args.boxed:
        from boxed_census import corpus as boxed_corpus
        pairs = list(boxed_corpus())
    else:
        pairs = list(corpus())
    cases = {label: body for label, body in pairs if re.search(args.match, label)}
    assert len(dict(pairs)) == len(pairs) and cases
    trial = Path(tempfile.mkdtemp(prefix='census-', dir=args.work.resolve()))
    print('Trial', trial, len(cases), 'cases', flush=True)
    modes = configurations(trial, args.work.resolve(), () if args.production_only else args.provider or TARGETS)
    with ThreadPoolExecutor(max_workers=args.jobs) as pool:
        tasks = [pool.submit(census, trial, cases, mode, target, sdk) for mode, sdk in modes for target in TARGETS]
        results = dict(task.result() for task in tasks)
    failures = 0
    for name, rows in results.items():
        mismatches = Counter()
        differing = {}
        for label, actual in rows.items():
            reference = results['production-cpp'][label]
            if reference[:2] != ['run', 0]:
                mismatches['invalid production baseline'] += 1
            elif actual != reference:
                reason = 'output' if actual[0] == 'run' else actual[0]
                mismatches[reason] += 1
                differing[label] = dict(source=cases[label], reference=reference, observed=actual)
        (trial/name/'differences.json').write_text(json.dumps(differing, indent=2))
        headers = Counter(row['observed'][1] for row in differing.values() if row['observed'][0] == 'missing-header')
        if headers:
            print(name, headers)
        print(name, 'passed', len(rows)-mismatches.total(), dict(mismatches))
        failures += mismatches.total()
    if failures:
        raise SystemExit(1)


if __name__ == '__main__':
    main()
