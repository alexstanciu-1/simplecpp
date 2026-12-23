"""Concrete vector exports, provider relocation, publication recovery and native ABI proof."""
import argparse
import copy
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time

from provider_inventory import prepared_provider_headers

ROOT = Path(__file__).resolve().parents[3]
ENV = {**os.environ, 'XDEBUG_MODE': 'off'}


def run(args, expected=0):
    start = time.perf_counter()
    result = subprocess.run(list(map(str, args)), capture_output=True, text=True, env=ENV, timeout=120)
    assert result.returncode == expected, (args, result.stdout, result.stderr)
    return result.stdout, (time.perf_counter() - start) * 1000


def proof(work, quick=False):
    work.mkdir(parents=True, exist_ok=True)
    metadata = json.loads((ROOT / 'runtime/metadata/runtime.json').read_text())
    publication = json.loads((ROOT / 'runtime/metadata/publication.json').read_text())
    publication['vectors'].pop('header', None)
    facts = ROOT / 'build/clang/native-layout/facts.json'
    context = facts.with_name('context.json')
    publication.pop('mt_segments', None)  # This proof also publishes without vectors.
    publication.pop('cli_helpers', None)  # CLI argument helpers require vector<string> and mixed.
    if quick:
        for family in ('hashes', 'boxed', 'async_frames'):
            publication.pop(family, None)
        # Removing the boxed provider also removes its result payload.
        publication['carriers']['specializations'] = [
            row for row in publication['carriers']['specializations'] if row['payload'] != 'mixed'
        ]
        publication['string']['functions'] = ['explode', 'implode']
    generator = ROOT / 'tools/api_generator/generate.php'
    mp, pp, output = work / 'metadata.json', work / 'publication.json', work / 'runtime'

    def emit(m, p, expected=0):
        mp.write_text(json.dumps(m)); pp.write_text(json.dumps(p))
        run(['php', generator, 'emit-runtime', mp, pp, facts, context, output], expected)
        if expected == 0:
            prepared = json.loads((output / 'prepared.json').read_text())
            raw, _ = run(['php', generator, 'prepare-runtime', mp, pp, facts, context])
            assert prepared == json.loads(raw), 'Emission changed prepared provider graph'
            headers, _ = run(['php', generator, 'provider-headers', mp, pp])
            expected_headers = prepared_provider_headers(prepared, output)
            assert json.loads(headers) == expected_headers, 'CMake inventory differs from published providers'
            return prepared

    def snapshot():
        return {str(p.relative_to(output)): p.read_bytes() for p in output.rglob('*') if p.is_file()}

    baseline = emit(metadata, publication)
    original = snapshot()
    compiler = work / 'compiler'
    run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
    compiler_before = {p.name: p.read_bytes() for p in compiler.rglob('*.php')}
    runner = work / 'resolve.php'
    compiler_root = ROOT / 'compiler'
    boot = (compiler_root / 'boot.php').read_text().split("require_once __DIR__ . '/generated/", 1)[0]
    runner.write_text(boot.replace('__DIR__', repr(str(compiler_root)))
        + "foreach (['int64','null','bool','uint8','float64','string','registry'] as $type) require $argv[1] . '/types/' . $type . '.php';\n"
        + "$type = \\scpp\\compiler\\type_registry::specialize('vector', \\scpp\\compiler\\type_registry::integer());\n"
        + "$queries = []; if ($type !== null) foreach (\\scpp\\compiler\\collection_cardinality::cases() as $op) {\n"
        + "    $queries[] = [$type->cardinality_result($op)->name, $type->lower_cpp_cardinality($op, 'receiver')]; }\n"
        + "echo json_encode($type === null ? null : [$type->name, $type->cpp_type(), $type->cpp_headers(), $queries]);\n")
    def binding():
        value, _ = run(['php', runner, compiler])
        return json.loads(value)
    observations = [['int64', '(receiver).size()'], ['bool_t', '(receiver).empty()']]
    assert binding() == ['vector<int64>', 'scpp::vector_int64', ['scpp/vectors.hpp'], observations]
    names = sorted(v['name'] for v in baseline['vectors'])
    assert names == ['vector_bool_t', 'vector_float64', 'vector_int64', 'vector_string']
    for name in names:
        assert baseline['submodules']['type_exports'][name] == {'symbol': 'scpp::' + name, 'provider': 'core.vectors'}
    assert baseline['submodules']['groups']['vectors']['types'] == names
    assert baseline['submodules']['nodes']['core.vectors']['requires'] == ['core.scalars', 'core.string']
    assert '#include <scpp/numeric.hpp>' not in (output / 'public/scpp/vectors.hpp').read_text()

    if not quick:
        reduced = copy.deepcopy(metadata)
        del reduced['vector']['transfer_assignment']
        mp.write_text(json.dumps(reduced))
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
        assert 'private_value_transfer_type' not in (compiler / 'types/vectors.php').read_text()
        assert b'private_value_transfer_type' in compiler_before['vectors.php']

        reduced = copy.deepcopy(metadata)
        del reduced['vector']['reserve']
        emit(reduced, publication, expected=1)
        without_helpers = copy.deepcopy(publication)
        del without_helpers['vectors']['capacity_helpers']
        without = emit(reduced, without_helpers)
        assert all('reserve' not in [m['name'] for m in v['methods']] for v in without['vectors'])
        assert 'void reserve(' not in (output / 'public/scpp/vectors.hpp').read_text()
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
        assert "'reserve' =>" not in (compiler/'types/vectors.php').read_text()
        assert "'resize' =>" not in (compiler/'types/vectors.php').read_text()
        assert 'general:func:vector_filled' not in (compiler/'types/registry.php').read_text()
        emit(metadata, publication)
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
        assert snapshot() == original and "'reserve' =>" in (compiler/'types/vectors.php').read_text()

    # Invalid provider/header and effective cycles fail before changing a successful publication.
    for kind in (('cycle',) if quick else ('missing', 'legacy_header', 'cycle', 'unpublished', 'duplicate')):
        m, p = copy.deepcopy(metadata), copy.deepcopy(publication)
        if kind == 'missing': m['vector']['provider'] = 'missing'
        if kind == 'legacy_header': p['vectors']['header'] = 'scpp/wrong.hpp'
        if kind == 'cycle': m['submodules']['core.scalars']['requires'] = ['core.vectors']
        if kind == 'unpublished':
            m['submodules']['core.unpublished'] = {'module': 'core', 'header': 'scpp/unpublished.hpp', 'requires': []}
            m['submodules']['core.vectors']['requires'] = ['core.unpublished']
        if kind == 'duplicate': p['vectors']['specializations'].append(p['vectors']['specializations'][0])
        emit(m, p, 1)
        assert snapshot() == original, kind
    emit(metadata, publication)
    assert snapshot() == original

    no_vectors = copy.deepcopy(publication)
    no_vectors.pop('vectors')
    no_vectors['carriers']['specializations'] = [
        carrier for carrier in publication['carriers']['specializations']
        if carrier['payload'] not in names
    ]
    emit(metadata, no_vectors, 1)  # Split/join still need vector<string>.
    vector_functions = {name for name, signature in metadata['string']['functions'].items()
                        if signature['result'] == 'vector<string>' or 'vector<string>' in signature['parameters']}
    no_vectors['string']['functions'] = [name for name in no_vectors['string']['functions'] if name not in vector_functions]
    absent = emit(metadata, no_vectors)
    assert not list((output / 'public/scpp').glob('*/string_vectors.hpp'))
    assert not (output / 'public/scpp/vectors.hpp').exists()
    assert not any(k.startswith('vector_') for k in absent['submodules']['type_exports'])
    assert 'core.vectors' not in absent['submodules']['published']
    run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
    assert binding() is None, 'Retired publication specialization still resolves'
    assert "'php:func:in_array'" in (compiler / 'types/registry.php').read_text()
    assert (output / 'public/scpp/collection_scan.hpp').is_file()
    assert "'php:func:array_map'" in (compiler / 'types/registry.php').read_text()
    assert (output / 'public/scpp/collection_map.hpp').is_file()
    assert "'php:func:array_filter'" in (compiler / 'types/registry.php').read_text()
    assert (output / 'public/scpp/collection_filter.hpp').is_file()
    assert 'class type_vector_' not in (compiler / 'types/vectors.php').read_text()
    emit(metadata, publication)
    assert snapshot() == original

    selected = copy.deepcopy(publication)
    selected['collection_transforms'] = ['sequence_map', 'sequence_filter']
    # On dev002 the isolated quick proof took 3.96 s with all three domain variants,
    # 3.43 s with filter-only. It still compiles and links one relocated native runtime at -O0.
    domains = [('sequence', ['filter'])]
    if not quick:
        domains.extend([('sequence', ['map']), ('collection', ['map', 'filter'])])
    for domain, operations in domains:
        variant = copy.deepcopy(metadata)
        variant['vector']['transform_domain'].update(kind=domain, operations=operations)
        plan = emit(variant, selected)
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
        registry = (compiler / 'types/registry.php').read_text()
        definitions = (compiler / 'types/vectors.php').read_text()
        for op in ('map', 'filter'):
            available = domain == 'sequence' and op in operations
            assert ('sequence_' + op in plan.get('collection_transforms', [])) == available
            assert (output / f'public/scpp/collection_{op}.hpp').is_file() == available
            assert (f"'general:func:sequence_{op}'" in registry) == available
            assert (f'sequence_{op}_source' in definitions) == available

    if not quick:
        # Element-specific dependencies: an int-only vector needs no string or optional numeric provider.
        minimal = copy.deepcopy(no_vectors)
        minimal.pop('hashes')
        minimal.pop('carriers')
        minimal.pop('string')
        minimal.pop('structural_decoder')
        minimal.pop('text_helpers')
        minimal.pop('text_builders')
        minimal.pop('boxed')
        minimal['vectors'] = {'specializations': [publication['vectors']['specializations'][0]]}
        narrow = emit(metadata, minimal)
        assert narrow['submodules']['nodes']['core.vectors']['requires'] == ['core.scalars']
        assert 'vector_string' not in narrow['submodules']['type_exports']

    report = {}
    for variant in (('relocated',) if quick else ('default', 'relocated', 'shared_string')):
        m = copy.deepcopy(metadata)
        if variant == 'relocated': m['submodules']['core.vectors']['header'] = 'scpp/collections/list.hpp'
        if variant == 'shared_string': m['vector']['provider'] = 'core.string'
        plan = emit(m, publication)
        provider = plan['submodules']['type_exports']['vector_int64']['provider']
        header = plan['submodules']['nodes'][provider]['header']
        if variant != 'default': assert not (output / 'public/scpp/vectors.hpp').exists()
        run(['php', generator, 'emit-compiler', mp, pp, facts, context, compiler])
        after = {p.name: p.read_bytes() for p in compiler.rglob('*.php')}
        assert {k: v for k, v in after.items() if k not in ('vectors.php', 'registry.php')} == {k: v for k, v in compiler_before.items() if k not in ('vectors.php', 'registry.php')}, 'Scalar compiler output changed'
        assert binding() == ['vector<int64>', 'scpp::vector_int64', [header], observations], 'Compiler ignored runtime export placement'
        normalized = b''.join(line.replace(header.encode(), b'scpp/vectors.hpp') if b'new runtime_function' in line and b'type_vector_' in line else line
                              for line in after['registry.php'].splitlines(keepends=True))
        assert normalized == compiler_before['registry.php'], 'Method bindings ignored provider relocation or unrelated registry output changed'
        for method in ('clear', 'remove', 'has'):
            refs, const_refs = (0, 1) if method == 'has' else (1, 0)
            assert f"'{method}', $this->cpp_headers()[0], reference_mask: {refs}, const_reference_mask: {const_refs}, receiver_method: true".encode() in after['vectors.php']
        for flavor in ('cpp', 'php', 'js'):
            adapter = output / f'public/scpp/{flavor}/string_vectors.hpp'
            assert f'#include "{header}"' in adapter.read_text()
        source = work / 'consumer.cpp'
        source.write_text(f'''#include <{header}>
#include <stdexcept>
int main() {{
    scpp::vector_int64 values;
    values.append(scpp::int64{{8}});
    auto copy = values;
    copy.set(scpp::int64{{0}}, scpp::int64{{9}});
    if (values.at(scpp::int64{{0}}) != 8 || copy.at(scpp::int64{{0}}) != 9) return 1;
    if (values.size() != 1 || values.empty()) return 2;
    try {{ values.at(scpp::int64{{-1}}); return 3; }} catch (const std::out_of_range&) {{}}
    scpp::vector_string strings;
    strings.append(scpp::string{{"a\\0b", 3}});
    if (strings.at(scpp::int64{{0}}).size() != 3) return 4;
    return 0;
}}
''')
        flags = ['clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-g0', '-I' + str(output / 'public')]
        # The public closure itself must not instantiate or include STL templates.
        probe = work / 'header.cpp'; probe.write_text(f'#include <{header}>\n')
        preprocessed, _ = run([*flags, '-E', '-P', probe])
        assert 'template<' not in preprocessed and 'template <' not in preprocessed
        rejected = work / 'rejected.cpp'
        rejected.write_text(f'#include <{header}>\nvoid f() {{ scpp::vector_int64 v; v.append(1.5); }}\n')
        run([*flags, '-fsyntax-only', rejected], 1)
        if quick:
            exe = work / 'consumer'
            run([*flags, '-O0', '-I' + str(ROOT / 'runtime/src/numeric'), '-I' + str(ROOT / 'runtime/src/sequence'),
                 '-I' + str(ROOT / 'runtime/src/ownership'), source, output / 'src/runtime.cpp', '-fuse-ld=mold', '-o', exe])
            run([exe])
            continue
        runtime_object = work / 'runtime.o'
        run([*flags, '-I' + str(ROOT / 'runtime/src/numeric'), '-I' + str(ROOT / 'runtime/src/sequence'), '-I' + str(ROOT / 'runtime/src/ownership'),
             '-c', output / 'src/runtime.cpp', '-o', runtime_object])
        obj = work / 'consumer.o'
        _, compile_ms = run([*flags, '-ftime-trace', '-ftime-trace-granularity=0', '-c', source, '-o', obj])
        _, link_ms = run(['clang++', '-stdlib=libc++', '-fuse-ld=mold', obj, runtime_object, '-o', work / 'consumer'])
        run([work / 'consumer'])
        events = json.loads(obj.with_suffix('.json').read_text())['traceEvents']
        totals = {e['name']: e.get('dur', 0) / 1000 for e in events if e['name'].startswith('Total ')}
        report[variant] = {'compile_ms': compile_ms, 'frontend_ms': totals.get('Total Frontend'),
                           'llvm_ms': totals.get('Total Backend'), 'link_ms': link_ms}
    emit(metadata, publication)
    assert snapshot() == original
    (work / 'results.json').write_text(json.dumps(report, indent=2))
    print(json.dumps(report, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--output', type=Path)
    parser.add_argument('--quick', action='store_true')
    args = parser.parse_args()
    if args.output:
        proof(args.output.resolve(), args.quick)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-vector-providers-') as directory:
            proof(Path(directory), args.quick)
