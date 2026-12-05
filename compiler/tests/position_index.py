"""Compile the same fixed-batch index contract through both source flavors."""
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[2]
emit = ['php', root/'tests/vector_storage/emit.php', root/'compiler']



def cases(php):
    var = '$' if php else ''
    def decl(name, kind):
        return f'{var}{name} {kind}' if php else f'{kind} {name}'
    auto = '' if php else 'auto '
    lines = []
    for i, (kind, first, second) in enumerate((
        ('int64', 42, 7), ('int32', -2147483648, -2147483646),
        ('uint32', 4294967295, 4294967293),
    )):
        ids = f'{var}ids{i}'
        lines += [f'{decl(f"ids{i}", f"vector<{kind}>")} = [{first},{second}];']
        for j, mode in enumerate(('hash', 'direct')):
            table = f'{var}lookup{i}_{j}'
            size = '' if j == 0 else f', {4 * (abs(first-second)+1)}'
            lines.append(f'{auto}{table} = index_positions({ids}, index_strategy::{mode}{size});')
            for value, expected in ((first, 0), (second, 1), (second+1, 23)):
                lines.append(f'if (({table}->find(({kind}){value}) ?? 23) != {expected}) {{return 9;}}')
    # Observably order both calls, and keep an independently stored nullable usable.
    trace = f'{var}trace'
    lines.insert(0, ('function tick(int &$trace, int $digit, int $key): int'
                     if php else 'int tick(int &trace, int digit, int key)') +
                 f' {{ {trace} = {trace} * 10 + {var}digit; return {var}key; }}')
    lines.append(f'{decl("trace", "int")} = 0;')
    for j in (0, 1):
        table = f'{var}lookup0_{j}'
        for key, result, order in ((42, 0, 1), (99, 34, 12)):
            lines.append(f'{trace} = 0;')
            lines.append(f'if (({table}->find(tick({trace}, 1, {key})) ?? tick({trace}, 2, 34)) != {result}) {{return 12;}}')
            lines.append(f'if ({trace} != {order}) {{return 13;}}')
        lines.extend([f'{auto}{var}saved{j} = {table}->find(7);',
                      f'if (({table}->find(99) ?? {var}saved{j}) != 1) {{return 14;}}',
                      f'if (({var}saved{j} ?? 34) != 1) {{return 15;}}'])
    # The direct index owns its table. A later source mutation cannot alter its lookup.
    lines.extend([f'{decl("batch", "vector<int>")} = [];', f'{var}batch[] = 7;',
        f'{auto}{var}independent = index_positions({var}batch, index_strategy::direct, 4);',
        f'{var}batch->clear();', f'if (({var}independent->find(7) ?? 23) != 0) {{return 10;}}'])
    if php:
        lines.insert(0, 'class Row { public int $value; }')
        lines.extend([
            '$keys vector<int> = [42,7,19];',
            '$first = new Row(); $second = new Row(); $third = new Row();',
            '$rows vector<Row> = [$first,$second,$third];',
            '$byId = index_positions($keys, index_strategy::hash);',
            '$rows[$byId->find(7) ?? 99]->value = 81;',
            'if ($rows[1] !== $second || $second->value != 81 || $first->value != 0) {return 11;}',
        ])
    return '\n'.join(lines) + '\nreturn 0;'


if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
    flavor = sys.argv[2]
    base = cases(flavor == 'php')
    manifest = {'module.json': '{"dependencies":{"runtime":{"modules":["numeric"]}}}'}
    clear = '$ids0->clear();' if flavor == 'php' else 'ids0->clear();'
    rejected = base.replace('index_strategy::hash);', 'index_strategy::hash);' + clear, 1)
    with tempfile.TemporaryDirectory() as tmp:
        revisions(Path(tmp), flavor, {'main': base}, [(None, None, (0, b'', b'')),
            ('main', base.replace('42,7', '42,42', 1), (1, b'', b'duplicate_index_id\n')),
            ('main', base.replace(', 144);', ', 3);', 1), (1, b'', b'index_direct_budget_exceeded\n')),
            ('main', base, (0, b'', b'')), ('main', rejected, 'stable ID storage'),
            ('main', base, (0, b'', b'')), (None, None, (0, b'', b''))],
            support_sources=manifest, rebuilt={1: ['main'], 2: ['main'], 3: ['main'], 5: [], 6: []})
        ir = next((Path(tmp) / (flavor + '-ir')).glob('*.ll')).read_text()
        for key in ('int64', 'int32', 'uint32'):
            assert 'call i32 @scpp_llvm_find_position_' + key in ir
        assert 'call ptr @scpp_llvm_find_' in ir  # The independently saved nullable remains observable.
    sys.exit(0)

cxx, linker, archive = sys.argv[1:]
with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    for ext in ('phs', 'cpp'):
        source = work/f'main.{ext}'
        source.write_text(cases(ext == 'phs'))
        generated = subprocess.check_output([*emit, source, '--numeric'], text=True)
        assert '.find_position(' in generated and '.find(' in generated
        native = work/'unit.cc'
        native.write_text(generated)
        subprocess.run([cxx, '-std=c++23', '-stdlib=libc++', '-I', root/'runtime/generated/public',
                        native, archive, '-Wl,--gc-sections', f'--ld-path={linker}', '-o', work/'app'], check=True)
        subprocess.run([work/'app'], check=True)

    source = work/'invalid.phs'
    init = '$ids vector<int> = [7]; $idx = index_positions($ids, index_strategy::hash);'
    for program, diagnostic in (
        (init + '$ids[] = 9;', 'stable ID storage'),
        (init.replace('$idx =', '$alias = &$ids; $idx ='), 'stable ID storage'),
        (init + '$ids[0] = 9;', 'stable ID storage'),
        (init + '$ids->clear();', 'stable ID storage'),
        (init + '$copy = $idx;', 'stable ID storage'),
        (init + '$idx->find(true);', 'requires int64'),
        ('$ids vector<float> = []; $idx = index_positions($ids, index_strategy::hash);', 'ID vector'),
        ('$ids vector<int> = []; $idx = index_positions($ids, 0);', 'index_strategy'),
    ):
        source.write_text(program + 'return 0;')
        result = subprocess.run([*emit, source], capture_output=True, text=True)
        assert result.returncode and diagnostic in result.stderr, result.stderr

    # Assert precise runtime failures including signed-distance overflow, and exact budget boundaries.
    native.write_text('''
#include <scpp/position_index.hpp>
#include <cassert>
#include <string_view>
int main() {
    scpp::vector_int64 ids;
    assert(!scpp::index_positions(ids, 0).find(0).has_value());
    assert(!scpp::index_positions(ids, 1, 0).find(0).has_value());
    ids.append(INT64_MIN);
    assert(scpp::index_positions(ids, 1, 4).find(INT64_MIN).value() == 0);
    for (auto budget : {-1, 0, 3}) {
        try { scpp::index_positions(ids, 1, budget); return 1; }
        catch (const std::length_error& e) { assert(std::string_view(e.what()) == "index_direct_budget_exceeded"); }
    }
    ids.append(INT64_MAX);
    try { scpp::index_positions(ids, 1, INT64_MAX); return 2; }
    catch (const std::length_error& e) { assert(std::string_view(e.what()) == "index_direct_budget_exceeded"); }
    ids.clear();
    ids.append(scpp::int64{7});
    ids.append(scpp::int64{7});
    for (int mode : {0, 1}) {
        try { scpp::index_positions(ids, mode); return 3; }
        catch (const std::invalid_argument& e) { assert(std::string_view(e.what()) == "duplicate_index_id"); }
        assert(ids.size() == 2);
    }
}
''')
    subprocess.run([cxx, '-std=c++23', '-stdlib=libc++', '-I', root/'runtime/generated/public',
                    native, archive, '-Wl,--gc-sections', f'--ld-path={linker}', '-o', work/'check'], check=True)
    subprocess.run([work/'check'], check=True)
