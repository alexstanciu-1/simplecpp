"""Qualify positional boxed literals and bracket access in C++ and JS source."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

import check
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('positional')


def attach(project, filename, content):
    path = project/'module.json'
    metadata = json.loads(path.read_text())
    metadata.setdefault('sources', ['main.phs']).append(filename)
    path.write_text(json.dumps(metadata))
    (project/filename).write_text(content)


def allocation(sdk, preview, work, flavor, sanitize):
    project = app(work, 'allocation-'+flavor, 'allocation_case();', {})
    declaration, marker, entry = (
        ('mixed slot=[9];', 'int mark(int value)', 'void allocation_case()')
        if flavor == 'cpp' else
        ('let slot=[9];', 'function mark(value:int):int', 'function allocation_case():void')
    )
    attach(project,'allocation.'+flavor,marker+r''' { echo value; return value; }
'''+entry+' { '+declaration+r'''
    try { slot=[mark(1),mark(2),mark(3)]; }
    finally { echo "|",(int)slot[0]; }
}
''')
    expected = b'123|1'
    oracle = work/('allocation-native-'+flavor)
    oracle.mkdir()
    assert check.run([native_program(preview, project, oracle)]).stdout == expected
    observe(sdk, project, expected)
    probe = work/('audit-'+flavor)
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    test = check.rollback.compile_probe(probe, probe, sanitize)
    assert check.rollback.run(test, 0) == (4,expected)
    for ordinal in range(1,5):
        _, output = check.rollback.run(test, ordinal)
        assert output == (b'' if ordinal <= 2 else b'123|9'), (flavor,ordinal,output)
    print(f'{flavor}: all 4 acquisition denials leave zero live blocks. Replacement failures preserve the prior table.', flush=True)


def qualify(preview, work, sanitize):
    stage, earlier = work/'stage', work/'prior-v4'
    for sdk, profile in ((stage, PROFILE), (earlier, EARLIER)):
        check.run(['bash', ROOT/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    for sdk, pin in (
        (stage, 'e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba'),
        (earlier, '6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc'),
    ):
        assert package_at(sdk/'runtime_2/json')[0]['publication'] == pin
    sdk = work/'relocated sdk'
    stage.rename(sdk)

    project = app(work, 'positional-boxes', (FIXTURE/'main.phs').read_text(), {}, general=True)
    for name in ('consumer.cpp','consumer.js'):
        attach(project,name,(FIXTURE/name).read_text())
    oracle = native_program(preview, project, work)
    expected = [
        (0,b'12|1|heap-backed nested text from C++|16|K88|RK7|1|110|745|Ksaved heap-backed C++ child|8'
           b'|12|1|heap-backed nested text from JavaScript|66|K88|RK7|1|110|745|Ksaved heap-backed JavaScript child|8',b''),
        (1,b'12RK|1',b'packed_integer_key_limit\n'),
        (1,b'12|12RK|1',b'packed_integer_key_limit\n'),
    ]
    for count, triple in enumerate(expected):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == triple, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle
    denies(earlier, project, b'Private boxed table literals require an empty PHP-flavor collection')
    print('Positional literals and indexing match three native preview traces in both installed modes.', flush=True)

    for flavor in ('cpp','js'):
        allocation(sdk,preview,work,flavor,sanitize)

    keyed = app(work, 'keyed-js-denial', 'probe();', {})
    attach(keyed,'probe.js','function probe():void { let value={key:1}; }')
    denies(sdk,keyed,b'Private boxed table literals require a positional collection')
    missing = app(work, 'context-cpp-denial', 'probe();', {})
    attach(missing,'probe.cpp','void probe() { auto value=[1]; }')
    denies(sdk,missing,b'Collection requires an explicitly typed local initializer')
    print('Earlier pins and positional admission boundaries verified.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-positional-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
