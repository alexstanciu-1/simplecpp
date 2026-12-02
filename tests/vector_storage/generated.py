"""Generate an isolated shared-storage publication and compile both provider paths."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def run(directory, sanitize):
    layout = ROOT / 'build/clang/native-layout'
    metadata = json.loads((ROOT / 'runtime/metadata/runtime.json').read_text())
    assert metadata['vector']['storage'] == 'shared_buffer'
    profile = directory / 'metadata.json'
    profile.write_text(json.dumps(metadata))
    compiler = directory / 'compiler'
    compiler.mkdir()
    shutil.copy(ROOT / 'compiler/boot.php', compiler)
    for path in (ROOT / 'compiler').iterdir():
        if path.name[:2].isdigit() or path.name in ('types', 'host', 'compiler'):
            (compiler / path.name).symlink_to(path)
    (directory / 'tools').symlink_to(ROOT / 'tools')
    publication = directory / 'runtime'
    for mode, output in [('runtime', publication), ('compiler', compiler / 'generated')]:
        subprocess.run(['php', ROOT / 'tools/api_generator/generate.php', 'emit-' + mode,
                        profile, ROOT / 'runtime/metadata/publication.json', layout / 'facts.json',
                        layout / 'context.json', output], check=True)

    record = (ROOT / 'experiments/vector_storage/append_borrow_loop.phs').read_text()
    scalar = """$rows vector<int> = [2, 5];
$i = 0;
while ($i < 2048) {
    $rows[] = $rows[$i];
    $i++;
}
return $rows[2049];
"""
    cases = [(Path(__file__).with_name('published.cpp'), 0)]
    for name, source, cursor, expected in [
        ('record', record, True, 5),
        ('owners', Path(__file__).with_name('owners.phs').read_text(), False, 19),
        ('cpp', scalar.replace('$rows vector<int>', 'vector<int> rows').replace('$i = 0;', 'int i = 0;').replace('$', ''), True, 5),
        ('js', scalar.replace('$rows vector<int>', 'let rows: vector<int>').replace('$i = 0;', 'let i: int = 0;').replace('$', ''), True, 5),
        ('early_break', scalar.replace('$i++;', '$i++; if ($i == 6) { break; }').replace('$rows[2049]', '$rows[7]'), False, 5),
        ('early_return', scalar.replace('$i++;', '$i++; if ($i == 6) { return $rows[7]; }'), False, 5),
        ('scalar', scalar, True, 5),
        ('effectful', 'function keyAt(int $i): int { return $i; }\n' +
         scalar.replace('$rows[$i]', '$rows[keyAt($i)]'), False, 5),
    ]:
        fixture = directory / (name + '.' + (name if name in ('cpp','js') else 'phs'))
        fixture.write_text(source)
        program = directory / (name + '-generated.cpp')
        with program.open('w') as stream:
            subprocess.run(['php', Path(__file__).with_name('emit.php'), compiler, fixture],
                           stdout=stream, check=True)
        text = program.read_text()
        assert text.count('vector_cursor_access::borrow(') == int(cursor), name
        assert text.count('scpp_cursor.append_from_index(') == int(cursor), name
        cases.append((program, expected))
    sequence = ROOT / 'runtime/src/sequence'
    flags = ['clang++', '-std=c++23', '-ffunction-sections', '-fdata-sections']
    if sanitize:
        flags.append('-fsanitize=address,undefined')
    for include in (publication / 'public', publication / 'private', sequence,
                    ROOT / 'runtime/src/numeric', ROOT / 'runtime/src/hash'):
        flags.extend(['-I', include])
    objects = []
    for source in (publication / 'src/runtime.cpp',
                   ROOT / 'runtime/src/entry/entry.cpp', ROOT / 'runtime/src/ownership/owner_access.cpp'):
        obj = directory / (source.stem + '.o')
        subprocess.run([*flags, '-c', source, '-o', obj], check=True)
        objects.append(obj)
    for source, expected in cases:
        exe = directory / source.stem
        subprocess.run([*flags, '-Wl,--gc-sections', source, *objects, '-o', exe], check=True)
        result = subprocess.run([exe])
        if result.returncode != expected:
            raise RuntimeError(f'{source.name} exited {result.returncode}, expected {expected}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-vector-publication-') as temp:
        run(Path(temp), args.sanitize)
