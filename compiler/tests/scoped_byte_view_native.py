"""Run the scanner lifetime fixture against default and renamed string read providers."""
from source_suffix import source_suffix
import json
from pathlib import Path
import shutil
import subprocess
import argparse
import tempfile

from classes_native import fixture

PROJECT = Path(__file__).resolve().parents[2]
SCANNER = PROJECT / 'specs/planning/benchmarks/tokenizer'


def emit_scanner(work, flavor, method, driver, *, legacy):
    app = work / flavor
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'entry': 'main.' + source_suffix(flavor)}))
    source = (SCANNER / ('scanner.' + source_suffix(flavor))).read_text()
    # Read the first byte of each token through the ordinary string binding.
    # Identifier continuation and keyword checks still read from the scoped view.
    field = {'php': '$out->source[$i]', 'cpp': 'out->source[i]', 'js': 'out.source[i]'}[flavor]
    parameter = '$text[$i]' if flavor == 'php' else 'text[i]'
    assert field in source
    (app / ('scanner.' + source_suffix(flavor))).write_text(source.replace(field, parameter, 1))
    (app / ('main.' + source_suffix(flavor))).write_text(fixture(flavor)['infer']('r', 'scan("if",0)') + 'return 8;')
    out = work / (flavor + '-out')
    options = ['--legacy-cpp'] if legacy else []
    run = subprocess.run(['php', driver, app, out, *options], input='"run"\n', capture_output=True, text=True, check=True)
    assert 'error' not in json.loads(run.stdout), run.stdout
    unit = out / json.loads((out / 'manifest.json').read_text())['sources'][f'{flavor}/scanner.{source_suffix(flavor)}']
    code = unit.read_text()
    assert f').{method}(' in code if legacy or method != 'byte_at' else '.byte_at(' in code
    assert ('scpp_byte_view.read(' in code if legacy else '.read(' in code)
    assert code.count('.checked_bytes()') == 1
    if not legacy:
        return None
    header = next(p for p in unit.parent.glob('*.hpp') if 'Scan scan_(' in p.read_text())
    return unit, header


def prove(root, facts, context, quick=False):
    compiler = root / 'compiler'
    shutil.copytree(PROJECT / 'compiler', compiler, ignore=shutil.ignore_patterns('tests', 'generated', '__pycache__'))
    driver = compiler / 'tests/incremental_executable.php'
    driver.parent.mkdir()
    shutil.copyfile(PROJECT / 'compiler/tests' / driver.name, driver)
    runtime = root / 'runtime'
    shutil.copytree(PROJECT / 'runtime', runtime, ignore=shutil.ignore_patterns('generated'))
    (root / 'tools').symlink_to(PROJECT / 'tools', target_is_directory=True)
    config = runtime / 'metadata/runtime.json'
    metadata = json.loads(config.read_text())
    index = metadata['string']['index_read']
    for method in (('checked_byte_view',) if quick else (index['method'], 'checked_byte_view')):
        work = root / method
        work.mkdir()
        index['method'] = method
        config.write_text(json.dumps(metadata))
        for family in ('runtime', 'compiler'):
            subprocess.run(['php', PROJECT / 'tools/api_generator/generate.php', 'emit-' + family,
                            config, runtime / 'metadata/publication.json', facts, context, root / family / 'generated'],
                           check=True)
        flavors = ('php',) if quick else ('cpp', 'php', 'js')
        ir = work / 'ir'
        ir.mkdir()
        for flavor in flavors:
            emit_scanner(ir, flavor, method, driver, legacy=False)
        scanners = [emit_scanner(work, flavor, method, driver, legacy=True) for flavor in flavors]
        cc = 'clang++'
        flags = [cc, '-std=c++23', '-O1', '-UNDEBUG', *['-I' + str(runtime / path) for path in
                 ('generated/public', 'generated/private', 'src/numeric', 'src/sequence', 'src/hash')]]
        obj = work / (cc + '.o')
        subprocess.run([*flags, '-c', runtime / 'generated/src/runtime.cpp', '-o', obj], check=True)
        for unit, header in scanners:
            exe = work / 'lifetime'
            subprocess.run([*flags, '-I', header.parent, f'-DSCPP_SCANNER_HEADER="{header.name}"',
                            PROJECT / 'compiler/tests/scoped_byte_view.cpp', unit, obj, '-o', exe], check=True)
            subprocess.run([exe], check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('facts', type=Path)
    parser.add_argument('context', type=Path)
    parser.add_argument('--quick', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-byte-view-') as temp:
        prove(Path(temp), args.facts, args.context, args.quick)
