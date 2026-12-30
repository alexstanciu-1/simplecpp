"""Hash exports, provider relocation/retirement and two-argument compiler dispatch."""
import argparse
import copy
import json
import os
from pathlib import Path
import subprocess
import tempfile

from provider_inventory import prepared_provider_headers

ROOT = Path(__file__).resolve().parents[3]


def run(args, expected=0):
    result = subprocess.run(list(map(str, args)), capture_output=True, text=True,
                            env={**os.environ, 'XDEBUG_MODE': 'off'}, timeout=120)
    assert result.returncode == expected, (args, result.stdout, result.stderr)
    return result.stdout


def proof(work, quick=False):
    work.mkdir(parents=True, exist_ok=True)
    metadata = json.loads((ROOT / 'runtime/metadata/runtime.json').read_text())
    publication = json.loads((ROOT / 'runtime/metadata/publication.json').read_text())
    generator = ROOT / 'tools/api_generator/generate.php'
    facts = ROOT / 'build/clang/native-layout/facts.json'
    context = facts.with_name('context.json')
    mp, pp = work / 'metadata.json', work / 'publication.json'
    runtime, compiler = work / 'runtime', work / 'compiler'
    runner = work / 'resolve.php'
    compiler_root = ROOT / 'compiler'
    boot = (compiler_root / 'boot.php').read_text().split("require_once __DIR__ . '/generated/", 1)[0]
    runner.write_text(boot.replace('__DIR__', repr(str(compiler_root)))
        + "foreach (['int64','null','bool','uint8','uint16','float64','string','registry'] as $name) require $argv[1].'/types/'.$name.'.php';\n"
        + "$t=\\scpp\\compiler\\type_registry::specialize('hash',\\scpp\\compiler\\type_registry::integer(),\\scpp\\compiler\\type_registry::string());\n"
        + "$queries = []; if ($t !== null) foreach (\\scpp\\compiler\\collection_cardinality::cases() as $op) {\n"
        + "    $queries[] = [$t->cardinality_result($op)->name, $t->lower_cpp_cardinality($op, 'receiver')]; }\n"
        + "echo json_encode($t === null ? null : [$t->name,$t->cpp_type(),$t->cpp_headers(), $queries, [$t->presence_function()->symbol,$t->presence_function()->header,$t->presence_function()->return_type_def()->name],[$t->lookup_function()->symbol,$t->lookup_function()->header,$t->lookup_function()->return_type_def()->name]]);\n")

    def emit(m, p, expected=0):
        mp.write_text(json.dumps(m)); pp.write_text(json.dumps(p))
        run(['php', generator, 'emit-runtime', mp, pp, facts, context, runtime], expected)
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler], expected)
        if expected == 0:
            plan = json.loads((runtime / 'prepared.json').read_text())
            headers = json.loads(run(['php', generator, 'provider-headers', mp, pp]))
            assert headers == prepared_provider_headers(plan, runtime)
            return plan

    observations = [['int64', '(receiver).size()'], ['bool_t', '(receiver).empty()']]
    default = emit(metadata, publication)
    assert {row['name'] for row in default['hashes']['specializations']} == {
        'hash_bool_t_string', 'hash_uint16_string', 'hash_uint8_int64', 'hash_int64_int64', 'hash_int64_string', 'hash_string_int64', 'hash_string_string'}
    for specialization in default['hashes']['specializations']:
        assert default['submodules']['type_exports'][specialization['name']]['provider'] == 'core.hashes'
    assert default['submodules']['nodes']['core.hashes']['requires'] == ['core.carriers', 'core.scalars', 'core.string', 'numeric.scalars']
    assert '#include <scpp/numeric.hpp>' not in (runtime / 'public/scpp/hashes.hpp').read_text()
    before = {p.name: p.read_bytes() for p in (compiler / 'types').glob('*.php')}
    # Nullable hash storage belongs to the same provider as the underlying hash.
    optional = {f"nullable_hash_{row['value']}_{row['key']}"
                for row in publication['hashes']['specializations'] if row.get('nullable')}
    for name in optional:
        assert default['submodules']['type_exports'][name]['provider'] == 'core.hashes'
        assert before['registry.php'].count(f"'{name}' => 'scpp/hashes.hpp'".encode()) == 1
    for variant in (('shared_carriers',) if quick else ('relocated', 'shared_carriers')):
        m = copy.deepcopy(metadata)
        if variant == 'relocated': m['submodules']['core.hashes']['header'] = 'scpp/maps/typed.hpp'
        else: m['hash']['provider'] = 'core.carriers'
        plan = emit(m, publication)
        provider = plan['submodules']['type_exports']['hash_int64_string']['provider']
        header = plan['submodules']['nodes'][provider]['header']
        assert json.loads(run(['php', runner, compiler])) == ['hash<int64,string>', 'scpp::hash_int64_string', [header], observations, ['has', header, 'bool_t'], ['find', header, 'nullable<int64>']]
        after = {p.name: p.read_bytes() for p in (compiler / 'types').glob('*.php')}
        assert {k:v for k,v in before.items() if k not in ('hashes.php', 'registry.php', 'carriers.php')} == {k:v for k,v in after.items() if k not in ('hashes.php', 'registry.php', 'carriers.php')}
        assert before['carriers.php'].replace(b'scpp/hashes.hpp', header.encode()) == after['carriers.php']
        assert provider == m['hash']['provider']
        assert header == m['submodules'][provider]['header']
        assert {c['name']: c['header'] for c in plan['hash_carriers']} == dict.fromkeys(optional, header)
        for name in optional:
            assert plan['submodules']['type_exports'][name]['provider'] == provider
        # Derive the exact expected edits from the original registry. Normalizing the
        # relocated file backwards would also accept a stale original header.
        expected = b''.join(line.replace(b'scpp/hashes.hpp', header.encode())
                            if b'new runtime_function' in line and b'type_hash_' in line else line
                            for line in before['registry.php'].splitlines(keepends=True))
        for name in optional:
            expected = expected.replace(f"'{name}' => 'scpp/hashes.hpp'".encode(),
                                        f"'{name}' => '{header}'".encode())
        assert after['registry.php'] == expected, 'Unexpected registry changes during hash provider relocation'
        assert not (runtime / 'public/scpp/hashes.hpp').exists()
        consumer = work / 'consumer.cpp'
        consumer.write_text(f'#include <{header}>\nvoid f(scpp::hash_int64_string, scpp::hash_string_int64, scpp::hash_int64_int64, scpp::hash_string_string) {{}}\n')
        run(['clang++', '-std=c++23', '-stdlib=libc++', '-Werror', '-fsyntax-only', '-I'+str(runtime / 'public'), consumer])
        assert 'template<' not in (runtime / 'public' / header).read_text()
        assert 'iteration_next_key(' in (runtime / 'public' / header).read_text()
        bindings = (compiler / 'types/hashes.php').read_text()
        assert 'implements key_iterable_type' in bindings and 'function iteration_key_type(' in bindings
        assert 'lower_cpp_iteration_next_key(' not in bindings
        run(['clang++', '-std=c++23', '-stdlib=libc++', '-Werror', '-fsyntax-only',
             '-I'+str(runtime / 'public'), '-I'+str(ROOT / 'runtime/src/hash'),
             '-I'+str(ROOT / 'runtime/src/numeric'), '-I'+str(ROOT / 'runtime/src/sequence'), runtime / 'src/hash.cpp'])

    emit(metadata, publication)
    for invalid in ('key', 'value', 'duplicate', 'provider', 'legacy_header', 'cycle', 'nullable', 'construction'):
        m, p = copy.deepcopy(metadata), copy.deepcopy(publication)
        if quick and invalid not in ('key', 'cycle', 'nullable'):
            continue
        if invalid in ('key', 'value'): p['hashes']['specializations'][0][invalid] = 'float64'
        if invalid == 'duplicate': p['hashes']['specializations'].append(p['hashes']['specializations'][0])
        if invalid == 'provider': m['hash']['provider'] = 'missing'
        if invalid == 'legacy_header': p['hashes']['header'] = 'scpp/wrong.hpp'
        if invalid == 'cycle': m['hash']['provider'] = 'core.vectors'
        if invalid == 'construction': m['hash']['construction'] = 'nonempty'
        if invalid == 'nullable': p.pop('carriers')
        stable = {str(f.relative_to(runtime)): f.read_bytes() for f in runtime.rglob('*') if f.is_file()}
        compiler_stable = (compiler / 'types/hashes.php').read_bytes()
        emit(m, p, 1)
        assert (compiler / 'types/hashes.php').read_bytes() == compiler_stable
        assert {str(f.relative_to(runtime)): f.read_bytes() for f in runtime.rglob('*') if f.is_file()} == stable

    absent = copy.deepcopy(publication); absent.pop('hashes')
    retired = emit(metadata, absent)
    assert 'hash_int64_string' not in retired['submodules']['type_exports']
    assert not (runtime / 'public/scpp/hashes.hpp').exists()
    assert not (runtime / 'src/hash.cpp').exists()
    assert json.loads(run(['php', runner, compiler])) is None
    subset = copy.deepcopy(publication)
    subset['hashes']['specializations'] = [{'value':'int64','key':'int64'}]
    emit(metadata, subset)
    assert json.loads(run(['php', runner, compiler])) is None
    assert 'class type_hash_string_' not in (compiler / 'types/hashes.php').read_text()
    emit(metadata, publication)
    assert json.loads(run(['php', runner, compiler]))[1] == 'scpp::hash_int64_string'
    print('Hash provider placement, strict boundaries, two-argument registration and publication recovery passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path)
    parser.add_argument("--quick", action="store_true")
    args = parser.parse_args()
    if args.output:
        proof(args.output.resolve(), args.quick)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-hash-providers-') as directory:
            proof(Path(directory), args.quick)
