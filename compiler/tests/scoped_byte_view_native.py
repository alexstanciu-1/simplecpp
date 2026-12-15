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

MUTATING_SCANNERS = """
function replaced_byte(string $text, string $next): int {
    $out Scan;
    $out->source = $text;
    $size = strlen($out->source);
    $out->source = $next;
    $i = 0;
    while ($i < $size) {
        return (int)$out->source[$i];
    }
    return -1;
}

function appended_byte(string $text): int {
    $out Scan;
    $out->source = $text;
    $size = strlen($out->source);
    $out->source .= "Z";
    $i = 0;
    while ($i <= $size) {
        if ($i === $size) { return (int)$out->source[$i]; }
        ++$i;
    }
    return -1;
}
"""


def emit_scanner(work, flavor, method, driver):
    app = work / flavor
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'entry': 'main.' + source_suffix(flavor)}))
    source = (SCANNER / ('scanner.' + source_suffix(flavor))).read_text()
    # Read the first byte of each token through the ordinary string binding.
    # Identifier continuation and keyword checks still read from the scoped view.
    field = {'php': '$out->source[$i]', 'cpp': 'out->source[i]', 'js': 'out.source[i]'}[flavor]
    parameter = '$text[$i]' if flavor == 'php' else 'text[i]'
    assert field in source
    source = source.replace(field, parameter, 1)
    if flavor == 'php':
        source += MUTATING_SCANNERS
    (app / ('scanner.' + source_suffix(flavor))).write_text(source)
    (app / ('main.' + source_suffix(flavor))).write_text(fixture(flavor)['infer']('r', 'scan("if",0)') + 'return 8;')
    out = work / (flavor + '-out')
    run = subprocess.run(['php', driver, app, out], input='"run"\n', capture_output=True, text=True, check=True)
    assert 'error' not in json.loads(run.stdout), run.stdout
    unit = out / json.loads((out / 'manifest.json').read_text())['sources'][f'{flavor}/scanner.{source_suffix(flavor)}']
    code = unit.read_text()
    assert f'.{method}(' in code
    assert '.read(' in code and code.count('.checked_bytes()') == 1
    return unit


def check_scanner(unit, flavor, work, flags, runtime_object):
    exe = work / 'lifetime'
    mutation_cases = ['-DSCPP_CHECK_MUTATING_SCANNERS'] if flavor == 'php' else []
    subprocess.run([*flags, *mutation_cases, f'-DSCPP_SCANNER_UNIT="{unit}"',
                    PROJECT / 'compiler/tests/scoped_byte_view.cpp', runtime_object, '-o', exe], check=True)
    subprocess.run([exe], check=True)


def prove_default(root, clang, archive):
    driver = PROJECT / 'compiler/tests/incremental_executable.php'
    unit = emit_scanner(root, 'php', 'byte_at', driver)
    flags = [clang, '-std=c++23', '-stdlib=libc++', '-O0', '-UNDEBUG',
             '-I' + str(PROJECT / 'runtime/generated/public')]
    check_scanner(unit, 'php', root, flags, archive)


def prove(root, facts, context, clang):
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
    for method in (index['method'], 'checked_byte_view'):
        work = root / method
        work.mkdir()
        index['method'] = method
        config.write_text(json.dumps(metadata))
        for family in ('runtime', 'compiler'):
            subprocess.run(['php', PROJECT / 'tools/api_generator/generate.php', 'emit-' + family,
                            config, runtime / 'metadata/publication.json', facts, context, root / family / 'generated'],
                           check=True)
        flavors = ('cpp', 'php', 'js')
        scanners = [emit_scanner(work, flavor, method, driver) for flavor in flavors]
        flags = [clang, '-std=c++23', '-stdlib=libc++', '-O0', '-UNDEBUG', '-ffunction-sections',
                 *['-I' + str(runtime / path) for path in
                   ('generated/public', 'generated/private', 'src/numeric', 'src/sequence', 'src/hash')]]
        obj = work / 'runtime.o'
        subprocess.run([*flags, '-c', runtime / 'generated/src/runtime.cpp', '-o', obj], check=True)
        # This isolated runtime object includes unused wrappers from other modules.
        for flavor, unit in zip(flavors, scanners):
            check_scanner(unit, flavor, work, [*flags, '-Wl,--gc-sections'], obj)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('facts', type=Path)
    parser.add_argument('context', type=Path)
    parser.add_argument('--clang', default='clang++')
    parser.add_argument('--quick-runtime', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-byte-view-') as temp:
        # Reuse the prebuilt archive for the default proof. Generating both runtime
        # variants and compiling the three scanner flavors belongs to the on-demand test.
        if args.quick_runtime:
            prove_default(Path(temp), args.clang, args.quick_runtime)
        else:
            prove(Path(temp), args.facts, args.context, args.clang)
