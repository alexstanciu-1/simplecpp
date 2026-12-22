"""Compile the same fixed-batch index contract through both source flavors."""
from pathlib import Path
import subprocess
import sys
import tempfile

from compiler_capabilities.standard_collections.position_cases import cases

root = Path(__file__).resolve().parents[2]
emit = ['php', root/'tests/vector_storage/emit.php', root/'compiler']
cxx, linker, archive = sys.argv[1:]


with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    for ext in ('phs', 'cpp'):
        source = work/f'main.{ext}'
        source.write_text(cases(ext == 'phs'))
        generated = subprocess.check_output([*emit, source, '--numeric'], text=True)
        assert '::scpp::index_positions(' in generated and '.find(' in generated
        assert all(f'::scpp::position_index<{kind}_t>(' in generated for kind in ('int32', 'uint32'))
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
        (init + '$copy = $idx;', 'requires Copyable: position_index'),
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
