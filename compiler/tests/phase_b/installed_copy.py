"""BQ05 publish one shared owner before any consumer type exists."""
# On demand. One isolated vector case with O0 installed, source and concrete controls took 4.8 s.
# Keep direct and forwarded groups separate so a failing consumer can be rerun alone.
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import verified_units


LIBRARY = 'export function copy_one<T>(T $value): T where T: Element { return $value; }'
FORWARD = 'function relay<U>(U $x):U where U:Element {return copy_one<U>($x);}\n'
TEXT = 'original managed field longer than inline'
ROW = 'struct Row {public string $text;}\n'
CHILD = 'class Child {public int $id;public function __destruct(){echo "D",$this->id;}}\n'
CASES = {
    'struct': (ROW + f"""
        function copied():Row {{
            $x Row; $x->text="{TEXT}"; $y=copy_one<Row>($x); $x->text="changed"; return $y;
        }}
        $z=copied();echo $z->text;
    """, TEXT),
    'class': (CHILD + """
        function copied():Child {
            $x=new Child(); $x->id=3; $y=copy_one<Child>($x); $y->id=8; echo $x->id;
            return $y;
        }
        $z=copied();echo "|",$z->id,"|";
    """, '8|8|D8'),
    'nested': (ROW + CHILD + f"""
        struct ParentRow {{public Row $row;public Child $child;}}
        function observe(bool $fail):void {{
            $x ParentRow;$x->row->text="{TEXT}";$x->child=new Child();
            $y=copy_one<ParentRow>($x);$x->row->text="changed";$y->child->id=6;
            echo $y->row->text,$x->child->id;
            if($fail) throw new Exception("stop");
        }}
        observe(false);try {{observe(true);}} catch(Exception $e){{echo $e->get_message();}}
    """, (TEXT + '6D6') * 2 + 'stop'),
    'vector': (ROW + f"""
        $x Row;$x->text="{TEXT}";$v vector<Row>=[$x];$y=copy_one<vector<Row>>($v);
        $x->text="changed";$v[0]=$x;foreach($y as $item){{echo $item->text;}}$v->clear();$y->clear();
    """, TEXT),
    'hash': (ROW + f"""
        $x Row;$x->text="{TEXT}";$v hash<Row,int>=[7=>$x];$y=copy_one<hash<Row,int>>($v);
        $x->text="changed";$v[7]=$x;foreach($y as $k=>$item){{echo $k,$item->text;}}$v->clear();$y->clear();
    """, '7' + TEXT),
    'container': (ROW + f"""
        struct Batch {{public vector<Row> $rows;}}
        $x Row;$x->text="{TEXT}";$v Batch;$v->rows[]=$x;$y=copy_one<Batch>($v);
        $x->text="changed";$v->rows[0]=$x;$v->rows->clear();
        foreach($y->rows as $item){{echo $item->text;}}$y->rows->clear();
    """, TEXT),
}


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def verify(sdk, work, cases, forward, valgrind):
    sys.path.insert(0, str(sdk))
    from generic_checks import stale_generic
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', runtime_sources=['collections'],
                                      cxx='clang', flags=['-O0'])))
    facts = sdk / 'compiler/metadata/linux-x86_64.json'

    def build(project, output, reject=None):
        cmd = ['php', sdk / 'compiler/main.php', 'build', project, facts, work/output/'gen',
               work/output/'bin', config, '--ir-llvm']
        p = subprocess.run(cmd, capture_output=True, text=True, timeout=60)
        if reject:
            assert p.returncode and reject in p.stderr and 'Fatal error' not in p.stderr, p
            return
        assert p.returncode == 0 and not p.stderr, p
        return json.loads(p.stdout)

    def publish_source():
        folder = work / 'genericlib'
        folder.mkdir()
        (folder/'module.json').write_text(json.dumps(dict(name='genericlib', kind='library',
                                                         sources=['lib.phs'], general_api=True)))
        (folder/'lib.phs').write_text(LIBRARY)
        return folder

    folder = publish_source()
    published = build(folder, 'producer')
    original = Path(published['interface'])
    archive = Path(published['archive'])
    metadata = json.loads(original.read_text())
    row, = metadata['functions'].values()
    symbol = row['abi']['symbol']
    assert row['generic']['binders'] == [{'name':'T','constraint':'Element'}]
    assert row['abi']['projections'] == [[0, 'element']]
    symbols = subprocess.check_output(['nm', '--defined-only', archive], text=True)
    assert re.findall(r'^[0-9a-f]+ T (fn_g\..+)$', symbols, re.M) == [symbol]
    producers = list((work / 'producer/gen/library-llvm').glob('*.ll'))
    assert sum(unit.read_text().count(f'define i64 @{symbol}(') for unit in producers) == 1
    for producer in producers:
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', producer], check=True)
    package = work/'installed'
    shutil.move(work/'producer/bin', package)
    shutil.rmtree(folder)
    archive = package/original.parent.name/archive.name
    interface = archive.parent/original.name
    hashes = digest(interface), digest(archive)
    print('shared owner', symbol, 'interface, archive SHA256', *hashes, flush=True)

    app = work/'app'
    app.mkdir()

    def dependency(path):
        dependencies = dict(genericlib=dict(path='../' + path))
        (app/'module.json').write_text(json.dumps(dict(name='app', general_api=True, dependencies=dependencies)))

    def consume(output, installed, expected):
        report = build(app, output)
        gen = work/output/'gen'
        units = verified_units(gen)
        ir = '\n'.join(units.values())
        if installed:
            assert str(archive) in json.loads((gen/'llvm-manifest.json').read_text())['link_inputs']
            assert f'call i64 @{symbol}(' in ir and f'declare i64 @{symbol}(' in ir
            assert f'define i64 @{symbol}(' not in ir and '_generic_internal_8_copy_one_' not in ir
        exe = Path(report['native']['executable'])
        cmd = [exe]
        if valgrind:
            cmd = ['valgrind', '--quiet', '--leak-check=full', '--errors-for-leak-kinds=all', '--error-exitcode=98', exe]
        run = subprocess.run(cmd, capture_output=True, text=True, timeout=20)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, ''), run
        assert (digest(interface), digest(archive)) == hashes
        return exe

    dependency('installed')
    main = app/'main.phs'
    controls = []
    for case in cases:
        if case == 'negative':
            main.write_text('struct Row {public int $n;} $x unique<Row>=new Row();copy_one<unique<Row>>(move($x));')
            build(app, 'negative', 'must satisfy Element: unique<Row>')
            assert (digest(interface), digest(archive)) == hashes
            continue
        direct, expected = CASES[case]
        source = FORWARD + direct.replace('copy_one<', 'relay<') if forward else direct
        main.write_text(source)
        binary = consume(case, True, expected)
        if case == 'struct' and not forward:
            original_hash = digest(binary)
            stale_generic(work/'stale', archive, metadata, 'copy_one', projections=[[0, 'storage']])
            dependency('stale')
            build(app, case, 'Invalid generic interface')
            assert digest(binary) == original_hash
            dependency('installed')
            assert digest(consume(case, True, expected)) == original_hash
        controls.append((case, source, expected))
        print(case, 'relay' if forward else 'direct', expected)

    # Recreate the source dependency only after every installed consumer has run.
    if not controls:
        return
    publish_source()
    dependency('genericlib')
    for case, source, expected in controls:
        main.write_text(source)
        consume(case + '-source', False, expected)
        if case in ('vector', 'hash', 'container'):
            concrete, count = re.subn(r'copy_one<[^()]+>\((\$\w+)\)', r'\1', CASES[case][0])
            assert count == 1
            main.write_text(concrete)
            consume(case + '-ordinary', False, expected)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('case', nargs='+', choices=[*CASES, 'negative'])
    parser.add_argument('--forward', action='store_true')
    parser.add_argument('--valgrind', action='store_true')
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    with TemporaryDirectory(prefix='installed-copy-') as tmp:
        verify(args.sdk.resolve(), Path(tmp), args.case, args.forward, args.valgrind)
