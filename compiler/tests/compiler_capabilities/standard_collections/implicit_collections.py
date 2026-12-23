"""Run implicit_collections.py WORK --jobs 3 with SDKs published as in fields.py.

Only self-contained, service-free programs are executed. This is separate from
fixture_emission.py, which never runs user programs.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import re
import tempfile

from census import compile_one, configurations, configure
from fixture_emission import FIXTURES
from run import ROOT, TARGETS


def programs():
    # The two unannotated PHS fixtures where preparation supplies collection storage.
    for name, result in (('flow_guard', 7), ('flow_pack', 17)):
        yield name, 'phs', (FIXTURES/f'{name}.phs').read_text(), (), (), result, ''

    for suffix, decl in (('cpp', 'auto'), ('js', 'let')):
        source = '''
DECL parts = "a,b,c".split(",");
DECL saved = parts;
parts[1] = "x";
foreach (parts as i => v) {echo i,v;}
echo saved[1];
DECL rows = vector_filled(3,"a,b,c".split(","));
rows[0][1] = "x";
echo rows[0][1], rows[1][1];
foreach ("i,j".split(",") as k => text) {echo k,text;}
echo "first,last".split(",")[1];
return 0;
'''
        yield suffix+'-temporary', suffix, source.replace('DECL', decl), (), (), 0, '0a1x2cbxb0i1jlast'
    yield 'python-temporary', 'py', '''
total: int = 0
for item in vector_filled(3, 5):
    total += item
if 5 not in vector_filled(2, 5):
    return 1
return total + vector_filled(2, 7)[1]
''', (), (), 22, ''

    yield 'php-consumers', 'phs', '''
function read_parts(string ...$values): string {return implode(";", $values);}
$parts = explode(",", "a,b,c");
$items = array_map(fn(string $s):string => $s."!",array_filter($parts,fn(string $s):bool => $s!=="b"));
foreach ($items as $x) {echo $x;}
echo read_parts(...explode(",","d,e"));
$rows = vector_filled(3,$parts);
$rows[1][1] = "x";
echo $rows[1][1],$parts[1];
$csv = str_getcsv("x,y,z");
$snap = $csv;
foreach ($csv as &$field) {$field.="!";}
echo $csv[1],$snap[1];
[$first,$second] = explode(",", "A,B");
echo $first,$second;
return 0;
''', (), (), 0, 'a!c!d;exby!yAB'

    yield 'file-calls', 'phs', '''
$parts = require 'parts.phs', "a,b,c";
require 'change.phs',$parts;
echo $parts[1];
require_once 'consume.phs',explode(",","d,e");
require_once 'consume.phs',explode(",","ignored");
return 0;
''', (('parts.phs', 'include as (string $input): vector<string>;return explode(",",$input);'),
      ('change.phs', 'include as (vector<string> &$p):void;$p[1]="changed";'),
      ('consume.phs', 'include as (vector<string> $p):void;echo implode("|",$p);')), (), 0, 'changedd|e'

    yield 'lexical', 'phs', Path(__file__).with_name('lexical_collections.phs').read_text(), (), ('numeric',), 0, (
        '1011013031011011011011011011011011202243232')
    yield 'nested-rows', 'phs', Path(__file__).with_name('nested_rows.phs').read_text(), (), (), 0, (
        'i8;bbchangedrightright;0a!b1a!b2a!b3changedchangedworldworld;222c|dc|d;stop2b;a!a!a;0;2;bb122')
    examples = ROOT/'compiler/examples'
    graph = examples/'closure_dependencies'
    yield 'closure', 'phs', (graph/'proof.phs').read_text(), (('graph.phs', (graph/'graph.phs').read_text()),), (), 8, \
        'Recursive reference return is unsupported: closure'
    signatures = examples/'signature_interning'
    yield 'signatures', 'phs', 'check_lifetime(new Signature_Index());return 0;', tuple(
        (file, (signatures/file).read_text()) for file in ('index.phs', 'verify.phs')), (), 0, ''
    yield 'headers', 'phs', r'''
$files hash<string,string> = ["units/a.hpp"=>"A"];
echo inline_headers("#include \"a.hpp\"", $files);
return 0;
''', (('inline_headers.phs',(examples/'header_expansion/inline_headers.phs').read_text()),), (), 0, 'A'

    # Keep check.py's original API extraction and all of the publication, relink and weak-owner checks.
    proof = ROOT/'compiler-scpp/specs/planning/probes/file_publication'
    abstract = (ROOT/'compiler/03_parse/structures/abstract.php').read_text()
    api = re.findall(r'^(?:enum (?:import_kind|declaration_duplicate_category):|interface ast_declaration_interface \{).*?^}',
                     abstract, re.M | re.S)
    assert len(api) == 3
    yield 'publication', 'phs', (proof/'main.phs').read_text(), (
        ('node.phs', (proof/'node.phs').read_text()), ('relink.phs', (proof/'relink.phs').read_text()),
        ('api.phs', '\n'.join(api))), ('numeric',), 0, ''


def check(trial, cases, mode, target, sdk):
    base, cwd, layout, config = configure(trial, mode, target, sdk)
    errors = 0
    with (base/'rows.jsonl').open('w') as stream:
        for name, suffix, source, extras, modules, status, output in cases:
            row = compile_one(cwd, layout, config, base/name, source, target, suffix, modules, helpers=extras)
            print(json.dumps([name, *row]), file=stream, flush=True)
            if row != ['run', status, output.encode().hex(), '']:
                print(base.name, name, row, flush=True)
                errors += 1
    print(base.name, len(cases)-errors, '/', len(cases), flush=True)
    return errors


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--jobs', choices=range(1, 5), type=int, default=2)
    parser.add_argument('--only', action='append')
    args = parser.parse_args()
    work = args.work.resolve(strict=True)
    trial = Path(tempfile.mkdtemp(prefix='implicit-', dir=work))
    print(trial, flush=True)
    cases = [case for case in programs() if not args.only or case[0] in args.only]
    if not cases or args.only and set(args.only) - {case[0] for case in cases}:
        parser.error('Unknown case')
    modes = configurations(trial, work)
    with ThreadPoolExecutor(args.jobs) as pool:
        tasks = [pool.submit(check, trial, cases, mode, target, sdk) for mode, sdk in modes for target in TARGETS]
        if sum(task.result() for task in tasks):
            raise SystemExit(1)


if __name__ == '__main__':
    main()
