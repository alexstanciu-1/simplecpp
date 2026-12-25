"""Installed bootstrap acceptance. Run against a clean, staged compiler on dev002."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

from lifetimes import linked_members, verify_lifetimes


def run(*args, cwd=None):
    return subprocess.check_output(args, cwd=cwd, text=True)


def save(path, value):
    path.write_text(json.dumps(value))


def link_map(mode, executable):
    members = linked_members(mode, executable)
    assert len(members) <= (2 if mode == 'cpp' else 4), members
    assert members and all(Path(m.split('(')[0]).is_relative_to(root) for m in members), members
    symbols = run('nm', '-C', executable)
    assert not re.search(r'scpp::(mixed|dynamic|string|vector|hash)|sdk_text_|scpp_buffer_', symbols)
    return len(members)


def verify_services(mode, work, config, app, module, build, check):
    helper = 'function narrow(int $value): byte {return (byte)$value;} '
    source = 'echo (int)narrow(0); echo (int)narrow(255); return 0;'
    for value in [-1, 256]:
        check(helper + f'echo (int)narrow({value}); return 0;', error='integer_cast_out_of_range\n',
              label='narrow')

    for op in ('<<', '>>'):
        build(f'function shift(int $x): int {{return $x {op} 2;}} return shift(4);',
              label='shift', reject='checked-shifts')
    # Keep the use in another unit through a main-only edit, a rejected edit and recovery.
    other = app / 'range.phs'
    other.write_text(helper)
    module.update(entry='main.phs', sources=['main.phs', other.name])
    save(app / 'module.json', module)
    check(source, '0255', label='range')
    changed = source.replace('narrow(0)', 'narrow(1)')
    report = build(changed, label='range')
    program = Path(report['native']['executable'])
    image = program.read_bytes()
    assert run(program) == '1255'
    build('function unused(string $x): int {return 1;} ' + changed, label='range', reject='canonical-string')
    assert image == program.read_bytes()
    assert check(changed, '1255', label='range') == image
    module.pop('entry')
    module['sources'] = ['main.phs']
    save(app / 'module.json', module)
    other.unlink()
    direct = 'echo 7 & 3; return 0;'
    assert check(direct, '3', label='range') == check(direct, '3', label='range-clean')

    # The export signature alone cannot reveal the checked conversion in its private helper.
    provider = 'llvm' if mode == 'cpp' else 'cpp'
    library = work / 'library'
    package = work / 'package'
    library.mkdir()
    save(library / 'module.json', dict(name='rangecheck', kind='library', sources=['range.phs'], general_api=True))
    body = library / 'range.phs'
    body.write_text(helper + 'export function widen(int $value): int {return (int)narrow($value);}')

    def publish():
        report = json.loads(run('php', root / 'compiler/main.php', 'build', library, facts,
                                work / 'provider-gen', package, config, '--ir-' + provider))
        metadata = json.loads(Path(report['interface']).read_text())
        services = metadata['services']
        assert services == sorted(set(services)), services
        return metadata, run('nm', '-uC', report['archive'])

    service, symbol = (('checked-byte', 'scpp::checked_int64_to_uint8') if provider == 'cpp'
                       else ('symbol:scpp_generic_integer_error', 'scpp_generic_integer_error'))
    metadata, symbols = publish()
    assert service in metadata['services'] and symbol in symbols, (metadata, symbols)
    module['dependencies'] = {'rangecheck': {'path': os.path.relpath(package, app)}}
    save(app / 'module.json', module)
    client = 'echo widen(255); echo widen(256); return 0;'
    check(client, '255', 'integer_cast_out_of_range\n', label='import')

    # Re-pin each negative fixture so integrity checks succeed before service validation.
    manifest = json.loads((package / 'module.json').read_text())
    original = package / manifest['publication']
    for services, diagnostic in [(sorted(metadata['services'] + ['unknown-service']),
                                  'Unavailable in the scalar bootstrap SDK: unknown-service'),
                                 (None, 'Republish')]:
        altered = dict(metadata)
        if services is None:
            del altered['services']
        else:
            altered['services'] = services
        payload = json.dumps(altered).encode()
        digest = hashlib.sha256(payload).hexdigest()
        shutil.copytree(original, package / digest)
        (package / digest / 'interface.json').write_bytes(payload)
        save(package / 'module.json', dict(manifest, publication=digest))
        build(client, label='import', reject=diagnostic)
    save(package / 'module.json', manifest)
    body.write_text('export function widen(int $value): int {return $value & 255;}')
    metadata, symbols = publish()
    assert service not in metadata['services'] and symbol not in symbols, (metadata, symbols)
    assert check(client, '2550', label='import') == check(client, '2550', label='import-clean')
    module.pop('dependencies')
    save(app / 'module.json', module)


def verify(mode, work):
    app = work / 'app'
    app.mkdir(parents=True)
    config = work / 'config.json'
    save(config, dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O1'],
                      sdk=dict(root=str(sdk), sha256=pin), cache=str(work / 'cache')))
    module = dict(name='app', sources=['main.phs'], general_api=True)
    save(app / 'module.json', module)

    def build(source, label='live', reject=None):
        (app / module['sources'][0]).write_text(source)
        target = work / label
        result = subprocess.run(['php', root / 'compiler/main.php', 'build', app, facts,
                                 target / 'gen', target / 'bin', config, '--ir-' + mode],
                                capture_output=True, text=True)
        if reject:
            assert result.returncode and reject in result.stderr, (source, result.stderr, result.stdout[-1200:])
            return
        assert not result.returncode, (source, result.stderr, result.stdout[-1200:])
        report = json.loads(result.stdout)
        if mode == 'llvm':
            assert report['native']['cpp_objects'] == 0
            assert not list((target / 'gen').rglob('*.cpp'))
        return report

    def check(source, output='', error='', label='live', measure=False):
        report = build(source, label)
        executable = Path(report['native']['executable'])
        result = subprocess.run([executable], capture_output=True, text=True)
        assert (result.returncode, result.stdout, result.stderr) == (int(bool(error)), output, error), (source, result)
        symbols = run('nm', '-C', executable)
        assert not re.search(r'scpp::(mixed|dynamic|string|vector|hash)|sdk_text_', symbols), label
        if label in ('bytes', 'bounds', 'nested'):
            assert 'scpp_owner_' not in symbols, label
        if measure:
            count = link_map(mode, executable)
            print(mode, label, 'members', count, 'bytes', executable.stat().st_size, flush=True)
        return executable.read_bytes()

    check('return 0;', label='empty', measure=True)
    check('echo 42; return 0;', '42', label='echo', measure=True)
    fixtures = Path(__file__).parent
    owners = (fixtures / 'owners.phs').read_text()
    check(owners, '192354466', label='owners', measure=True)
    generated = work / 'owners/gen'
    text = '\n'.join(f.read_text() for f in generated.rglob('*') if f.suffix in ('.ll', '.cpp', '.hpp'))
    if mode == 'llvm':
        assert 'define available_externally void @scpp_owner_exact_drop_shared' in text
        assert 'scpp_owner_direct_value' in text and 'scpp_owner_drop_shared(' not in text
    else:
        assert '<scpp/owned_record.hpp>' in text and 'class pending_block' not in text
    build(owners.replace('aliases(1)', 'missing(1)'), label='owners', reject='missing')
    changed = owners.replace('aliases(1)', 'aliases(8)')
    assert check(changed, '892354466', label='owners') == check(changed, '892354466', label='owners-clean')
    rollback = (fixtures / 'rollback.phs').read_text()
    for kind in ['unique', 'shared']:
        check(rollback.replace('unique', kind), '6', 'division_by_zero\n', label='rollback-' + kind)
    cell = 'struct Cell {public int $x;} '
    check(cell + '$a unique<Cell> = new Cell(); $b unique<Cell> = move($a); echo $a->x; return 0;',
          error='ownership_empty_access\n', label='empty-owner')
    build('struct Text {public string $s;} return 0;', label='text', reject='managed record fields (r_Text.s requires string)')
    verify_lifetimes(mode, work, sdk / pin, app, module, save, build, check, args.checkpoint, args.sanitize)
    base = 'function calc(int $a, int $b): int {return ($a+$b)*$a - $b/$a;} '
    source = base + 'echo calc(2, 4); return 0;'
    check(source, '10')
    again = build(source)
    if mode == 'llvm':
        assert not again['native']['compiled'] and not again['native']['linked']
    else:
        assert 'no work to do' in again['native']['stdout']
    check(base + 'echo calc(0, 4); return 0;', error='division_by_zero\n')
    check('function rem(int $a): int {return 6 % $a;} echo rem(0); return 0;', error='modulo_by_zero\n')
    check('function big(): int {return 2147483648;} return big();',
          error='Entry return is outside native int range\n')
    check('function lhs(): int {echo 1; return 10;} function rhs(): int {echo 2; return 3;} '
          'echo lhs() / rhs(); return 0;', '123')
    verify_services(mode, work, config, app, module, build, check)
    for bad in ['echo "outside"; return 0;', '$v vector<int> = [1]; return $v[0];',
                'if (true) { $s string = "x"; echo $s; } return 0;']:
        build(bad, reject='Unavailable in the scalar bootstrap SDK')
    build('echo calc(2, 4); return 0;', reject='calc')
    edited = base + 'echo calc(3, 6); return 0;'
    assert check(edited, '25') == check(edited, '25', label='fresh')
    for ext, src in [('cpp', 'int f(int x) {return x / 2;} return f(4) - 2;'),
                     ('js', 'function f(x: int): int {return x / 2;} return f(4) - 2;'),
                     ('py', 'def f(x: int) -> int:\n    return x + 1\nreturn f(4) - 5\n')]:
        module['sources'] = ['main.' + ext]
        save(app / 'module.json', module)
        check(src, label=ext)
        build(src.replace('f(4)', 'lost(4)'), label=ext, reject='lost')
        changed = src.replace('4', '2 + 2')
        assert check(changed, label=ext) == check(changed, label=ext + '-clean')
    module['sources'] = ['main.phs']
    for provider in ['cpp', 'llvm']:
        module['dependencies'] = {'bootstrap': {'path': os.path.relpath(root / 'libraries' / provider, app)}}
        save(app / 'module.json', module)
        check('echo decimal_digits(-12345); echo decimal_digits(0); '
              'echo decimal_digits(-9223372036854775807 - 1); return 0;', '5119',
              label='from-' + provider, measure=True)
    altered = work / 'altered'
    shutil.copytree(sdk / pin, altered / pin)

    settings = json.loads(config.read_text())
    settings['sdk']['root'] = str(altered)
    save(config, settings)
    for name in ['primitives.json', 'scpp/ownership.hpp', 'scpp/owner_support.hpp', 'scpp/detail/element_layout.hpp',
                 'scpp/detail/buffer_boot.hpp', 'provider.a']:
        path = altered / pin / name
        payload = path.read_bytes()
        path.write_bytes(payload + b'x')
        build('return 0;', reject='SHA-256 mismatch')
        path.write_bytes(payload)
    # Change only the SDK declaration. The native definition is still present, so
    # a late linker check would incorrectly accept this implicit release.
    if mode == 'llvm':
        entry = json.loads((altered / pin / 'interface.json').read_text())
        del entry['symbols']['scpp_owner_exact_drop_shared']
        encoded = json.dumps(entry).encode()
        key = hashlib.sha256(encoded).hexdigest()
        shutil.copytree(altered / pin, altered / key)
        (altered / key / 'interface.json').write_bytes(encoded)
        settings['sdk']['sha256'] = key
        save(config, settings)
        build(owners, label='owners', reject='symbol:scpp_owner_exact_drop_shared')
        settings['sdk']['sha256'] = pin
        save(config, settings)
    # Even a correctly pinned package cannot change a callback into an ordinary pointer.
    physical = altered / pin / 'primitives.json'
    data = json.loads(physical.read_text())
    data['roles']['exact_drop_shared']['parameters'][-1] = 'void*'
    save(physical, data)
    manifest = altered / pin / 'interface.json'
    api = json.loads(manifest.read_text())
    api['files'][physical.name] = hashlib.sha256(physical.read_bytes()).hexdigest()
    save(manifest, api)
    new_pin = hashlib.sha256(manifest.read_bytes()).hexdigest()
    (altered / pin).rename(altered / new_pin)
    settings['sdk']['sha256'] = new_pin
    save(config, settings)
    build('return 0;', reject='Incompatible physical primitive exact_drop_shared')


parser = argparse.ArgumentParser()
parser.add_argument('stage', type=Path)
parser.add_argument('--checkpoint', type=int, choices=[1, 2])
parser.add_argument('--sanitize', action='store_true')
args = parser.parse_args()
stage = args.stage.resolve()
with tempfile.TemporaryDirectory() as directory:
    # Only the selected payload, frontend tools and ordinary published libraries move.
    root = Path(directory) / 'installed'
    for name in ['compiler', 'tools', 'libraries']:
        shutil.copytree(stage / name, root / name)
    # A reduced installation must never consult the legacy compiler-side index.
    (root / 'compiler/05_backend/emit_llvm/owner_fast_paths.json').unlink(missing_ok=True)
    sdk = root / 'sdk'
    pin = json.loads((stage / 'sdk/selection.json').read_text())['sha256']
    shutil.copytree(stage / 'sdk' / pin, sdk / pin)
    facts = sdk / pin / 'native-layout/facts.json'
    assert 'boxed' not in json.loads(facts.read_text())
    for archive in (sdk / pin).glob('*.a'):
        assert 'fn_Q_export_' not in run('nm', '-u', archive)
    provider = root / 'ownership'
    run('clang++', '-std=c++23', '-stdlib=libc++', '-O0', Path(__file__).with_name('ownership.cpp'),
        sdk / pin / 'provider.a', '-o', provider)
    assert run(provider) == 'Ownership ABI OK\n'
    for backend in ('cpp', 'llvm'):
        verify(backend, Path(directory) / backend)
print('Installed bootstrap OK')
