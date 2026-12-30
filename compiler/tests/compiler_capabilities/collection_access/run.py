"""G3 installed collection gate. Run from the checkout root on dev002.

    python3 -B compiler/tests/compiler_capabilities/collection_access/run.py OUT --sanitize

Use --reuse with unchanged standard_collections publications. For the write
checkpoint select --group writes --group conditional together. On dev002
--libcxxabi-workaround applies only to the failing fixed-array guard.
"""
import argparse
from pathlib import Path
import runpy
import shutil
import tempfile

HERE = Path(__file__).resolve().parent
SDK = runpy.run_path(HERE.parent / 'standard_collections/run.py')
GROUPS = {
    'writes': {'writes': 'IVKMwrites', 'nested': 'BKIR687', 'indexed_owners': 'FIVKMECok'},
    'conditional': {'nested_presence': 'key failureok', 'conditional': 'IKRIK47KFKF11011', 'guarded_lookup': 'F-1F-FI9FKnameCPCP78'},
    'borrows': {'borrows': '67'},
    'fixed': {'fixed_arrays': 'R02255RRok'},
    'traversal': {
        'traversal': 'T0x1y02177a1c5b4FT49',
        'writable': '11201220321a11c13b14424',
        'records': '4before9afterbeforenewfalsetrue48',
        'record_projections': 'KSMDSMDKTDCok',
    },
    'transforms': {
        'transforms': '1231221305two5otherendother',
        'arrays': 'SarraysR',
        'nested_callbacks': 'ok',
        'collection_captures': 'ADok',
        'receiver_captures': 'ok',
        'selected_values': 'YYY0214YSSYYECSCAok',
        'nullable_callbacks': '01lastok',
        'scalar_transforms': 'ok',
    },
}
# Expected stdout records selector order, RHS effects and exceptional cleanup.
PROBE = 'function unexpected():int {echo "unexpected"; return 1;} '
FAILURES = {
    'fixed': [
        ('$a fixed_array<fixed_array<byte,1>,1> = [[1]]; $i=1; '
         '$bad=array_map(fn(byte $x):int=>(int)$x,$a[$i]);', '', 'sequence_index_out_of_range'),
    ],
    'writes': [
        (PROBE + 'class Row {public int $value;} $xs vector<Row>=[]; $xs[0]->value=unexpected();',
         '', 'sequence_index_out_of_range'),
        (PROBE + 'class Row {public int $value;} $m hash<Row,string>=[]; $m["k"]->value=unexpected();',
         '', 'hash_missing_key'),
        (PROBE + '$xs vector<int> = []; $xs[-1] += unexpected();', '', 'sequence_index_out_of_range'),
        (PROBE + '$m hash<int,string> = []; $m["k"] *= unexpected();', '', 'hash_missing_key'),
        ('function dropKey(hash<int,string> &$m):int {$m->remove("k"); return 1;} '
         '$m hash<int,string> = ["k"=>5]; try {$m["k"] += dropKey($m);} finally {echo count($m);}',
         '0', 'hash_missing_key'),
        ('$v vector<byte> = [(byte)255]; try {$v[0]+=1;} finally {echo (int)$v[0];}',
         '255', 'integer_cast_out_of_range'),
        ('$v vector<int> = [3]; try {$v[0]/=0;} finally {echo $v[0];}', '3', 'division_by_zero'),
        ('struct Row {public int $value;} $xs vector<Row>=[]; $xs[0]->value=3;', '', 'sequence_index_out_of_range'),
        (PROBE + 'class Row {public int $value;} $xs vector<Row>=[]; $xs[0]->value+=unexpected();',
         '', 'sequence_index_out_of_range'),
    ],
    'conditional': [
        ('$v vector<vector<?string>>=[[null]]; try {echo empty($v[0][0]);} finally {echo "F";}',
         'F', 'carrier_no_value'),
        ('function later():string {echo "unexpected"; return "x";} '
         '$v vector<?hash<string,string>>=[null]; echo empty($v[0][later()]);', '', 'carrier_no_value'),
        (PROBE + '$xs vector<int> = []; $xs[0] ??= unexpected();', '', 'sequence_index_out_of_range'),
        (PROBE + '$m hash<vector<int>,string> = []; $m["k"][0] ??= unexpected();', '', 'hash_missing_key'),
        ('function lose(vector<hash<int,string>> &$v):int {echo "R"; $v=[]; return 1;} '
         '$v vector<hash<int,string>> = [[]]; $v[0]["k"] ??= lose($v);', 'R', 'sequence_index_out_of_range'),
        ('function skipped():string {echo "unexpected"; return "x";} '
         '$m hash<hash<string,string>,string>=[]; echo empty($m["absent"][skipped()]);', '', 'hash_missing_key'),
        ('function removeAll(hash<hash<string,string>,string> &$m):string {echo "K"; $m->clear(); return "x";} '
         '$m hash<hash<string,string>,string>=["r"=>["x"=>"long text stored on the heap"]]; '
         'try {echo empty($m["r"][removeAll($m)]);} finally {echo "F";}', 'KF', 'hash_missing_key'),
    ],
}


def edits(client, source, expected):
    label = 'writes'
    _, report, _ = client.check(label, source, expected)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    changed = source.replace(' *= shiftMap', ' += shiftMap').replace('!==24', '!==10')
    assert changed != source
    for case in (label, 'clean'):
        client.check(case, changed, expected)
    invalid = changed.replace('$m[keyOnce()]', '$m[1.5]')
    for case in (label, 'clean-invalid'):
        client.build(case, invalid, error='key requires string|key.*string|expected string')
    for case in (label, 'clean-restored'):
        client.check(case, source, expected)
    print(client.name, 'no-op, operator edit, invalidation and recovery passed', flush=True)


def guards(client):
    vector = '$v vector<int> = [1]; $a =& $v; '
    for op in ('$a[]=2;', '$a->reserve(12);', '$v=$a;'):
        client.build('structural', vector + 'foreach ($v as &$x) {' + op + '}',
                     error='during writable foreach')
    client.build('inserting', '$m hash<int,string> = ["k"=>1]; $a =& $m; '
                 'foreach ($m as &$x) {$a["k"]=2;}', error='during writable foreach')
    client.build('reentrant', 'function mutate(vector<int> &$xs):int {$xs[]=7;return 0;} '
                 'function accept(int &$element,int $i):void {$element=$i;} '
                 + vector + 'foreach ($v as &$x) {accept($x,mutate($a));}',
                 error='during writable foreach')
    client.build("escape", vector + "foreach ($v as &$x) {$ref =& $x;}", error="cannot alias")
    client.build('suspended', 'function stream():Iterator<int> {$v vector<int> = [1]; '
                 'foreach ($v as &$x) {yield $x;}}', error='writable foreach.*synchronous')
    for flavor, code, output in (
        ('cpp', 'vector<int> xs=[4,5];foreach(xs as i=>x){echo i,x;}return 0;', '0415'),
        ('js', 'let m:hash<int,string> = ["b"=>4,"a"=>9];for(k in m){echo k;}return 0;', 'ba'),
    ):
        out, _, _ = client.build('flavor-' + flavor, code, suffix=flavor)
        SDK['execute'](out / 'bin/program', output)
    print(client.name, 'writable guards, reference escape boundary and source flavors passed', flush=True)


def exercise(client, groups, symbols, sanitized, host_exception):
    for group in groups:
        for label, expected in GROUPS[group].items():
            source = (HERE / (label + '.phs')).read_text()
            out, _, paths = client.check(label, source, expected)
            SDK['counts'](out, symbols)
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
            if label == 'writes':
                edits(client, source, expected)
            print(client.name, label, 'passed', flush=True)
        if group == 'writes':
            # A scalar field of an inline element needs a stable address through the RHS.
            for key, operation, update in (
                ('replace', '$next Row; $xs[0]=$next;', '='),
                ('clear', '$xs->clear();', '+='),
            ):
                source = ('struct Row {public int $value;} '
                          'function change(vector<Row> &$xs):int {' + operation + 'return 3;} '
                          '$row Row; $xs vector<Row>=[$row]; $xs[0]->value' + update + 'change($xs);')
                client.build('indexed-owner-' + key, source,
                             error='Cannot prove the selected inline vector element survives the right-hand side')
            client.build('indexed-owner-readonly', 'class Row {public readonly int $value=1;} '
                         '$xs vector<Row>=[new Row()]; $xs[0]->value+=3;', error='Cannot modify readonly property value')
        if group == 'borrows':
            client.build('borrowed-capture', '$v vector<int> = [2,3]; '
                         '$clear=function() use (&$v):void {$v->clear();}; '
                         'foreach ($v as &$x) {$clear();echo $x;}', error='during writable foreach')
            continue
        if group == 'traversal':
            guards(client)
            continue
        if group == 'fixed':
            source = '$a fixed_array<byte,2>=[1,2]; '
            client.build('fixed-general', source + '$bad=collection_filter($a,fn($x)=>true);',
                         error='Unsupported collection for collection_filter')
            client.build('fixed-builder', source + '$bad=array_map(fn(byte $x):byte=>$x,$a);',
                         error='Unavailable mapped result builder')
        if group == 'transforms':
            client.build('bad-filter', '$v vector<int> = [2]; '
                         '$bad=collection_filter($v,fn(int &$n):bool=>true);', error='Invalid callback')
            client.build('readonly-capture', '$xs vector<int> = [2]; '
                         '$f=function() use ($xs):void {$xs[0]=1;}; $f();',
                         error='Cannot write to by-value capture')
            client.build('missing-receiver', 'class Reader {public vector<int> $v; public function read():int {'
                         '$get=function():int{return $this->v[0];};return $get();}}',
                         error='Closure must capture this receiver')
            client.build('escape-receiver', 'class Reader {public vector<int> $v; public function read():function<int()> {'
                         'return fn():int=>$this->v[0];}}',
                         error='Owned callable cannot erase a borrowed environment')
            print(client.name, 'transform callback denial passed', flush=True)
            continue
        for index, (code, before, message) in enumerate(FAILURES[group]):
            out, _, paths = client.build(f'{group}-failure-{index}', code)
            result = SDK['run'](out / 'bin/program', cwd=out / 'bin', status=1)
            assert (result.stdout, result.stderr) == (before, message + '\n'), (group, index, result)
            if sanitized and (group == 'conditional' or (not before and index == 0)):
                if host_exception and group == 'fixed':
                    # dev002's libc++abi frees std::out_of_range's message through free().
                    program = client.instrument(out, paths, sanitized)
                    env = SDK['ENV']
                    result = SDK['run'](program, cwd=program.parent, status=1,
                                        env=dict(env, ASAN_OPTIONS=env['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0'))
                    assert (result.stdout, result.stderr) == ('', message + '\n'), result
                elif before:
                    program = client.instrument(out, paths, sanitized)
                    result = SDK['run'](program, cwd=program.parent, status=1)
                    assert (result.stdout, result.stderr) == (before, message + '\n'), result
                else:
                    client.sanitize(out, paths, sanitized, message, failure=True)
        print(client.name, group, 'checked failures passed', flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('out', type=Path)
    parser.add_argument('--reuse', action='store_true')
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--libcxxabi-workaround', action='store_true')
    parser.add_argument('--group', choices=GROUPS, action='append')
    parser.add_argument('--provider', choices=SDK['TARGETS'])
    parser.add_argument('--client', choices=SDK['TARGETS'])
    args = parser.parse_args()
    work = args.out.resolve()
    work.mkdir(parents=True, exist_ok=args.reuse)
    trial = Path(tempfile.mkdtemp(dir=work))
    print('G3 client', trial, flush=True)
    consumer = trial / 'consumer'
    shutil.copytree('compiler', consumer / 'compiler', ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    for src in ('tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(src, consumer / src)
    (consumer / 'app').mkdir()
    for mode in ([args.provider] if args.provider else SDK['TARGETS']):
        published = SDK['package'](work, mode, False, args.reuse)
        pkg = trial / 'installed' / published.name
        shutil.copytree(published, pkg)
        assert not list(pkg.rglob('*.phs'))
        symbols = SDK['archive_symbols'](pkg)
        sanitized = SDK['package'](work, mode, True, args.reuse) if args.sanitize else None
        base = trial / mode
        base.mkdir()
        for target in ([args.client] if args.client else SDK['TARGETS']):
            client = SDK['Client'](base, consumer, pkg, target)
            exercise(client, args.group or GROUPS, symbols, sanitized, args.libcxxabi_workaround)


if __name__ == '__main__':
    main()
