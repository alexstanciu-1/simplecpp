"""Check indexed record rows, shared identity and rollback on each selector backend."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/selector_record_lists'
selection = fixture / 'catalog/charges.phs'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--mode', action='append', choices=('current-cpp', 'cpp', 'llvm'))
parser.add_argument('--sanitize-owners', action='store_true')
parser.add_argument('--json', type=Path, help='JSON runtime archive for this configured checkout')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
archive = args.archive


def check(mode, work):
    out = work / mode
    current = mode == 'current-cpp'
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, fixture, out,
                    *([] if current else [selection])], cwd=root, check=True)
    units = []
    if current:
        model, = (file for file in (out / 'units').rglob('*.cpp') if 'make_charges_()' in file.read_text())
        with (out / 'catalog.hpp').open('w') as stream:
            subprocess.run([args.php, 'compiler/main.php', 'selector-writer', 'php', fixture / 'model.phs',
                            archive.parent / 'native-layout/facts.json', 'charges', selection, '--legacy-cpp'],
                           stdout=stream, cwd=root, check=True)
        setup = f'#include "{model}"\n#include "catalog.hpp"\nnamespace catalog = App::selectors::catalog_charges;\n'
    else:
        ext = '.cpp' if mode == 'cpp' else '.ll'
        units = [out / ('model' + ext), out / 'selectors' / ('charges' + ext)]
        setup = '#include "owner_support.hpp"\n#include "selectors/charges.hpp"\nnamespace catalog = scpp_ir::selectors::catalog_charges;\n'
        declarations = 'scpp_ir::control* fn_make_charges(); scpp_ir::control* fn_empty_charges();'
        if mode == 'cpp':
            setup += 'namespace scpp_scalar {' + declarations + '} using namespace scpp_scalar;\n'
        else:
            for unit in units:
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
            native = root / 'compiler/05_backend/emit_llvm/native'
            units.extend(native / file for file in ('owners.cpp', 'packs.cpp', 'cleanup.cpp'))
            setup += 'extern "C" {' + declarations + '}\n'
    host = out / 'host.cpp'
    host.write_text(setup + r"""
#include <cassert>
using namespace App::selected;
int main() {
#ifdef CHECK_JSON
    const auto largest = UINT64_MAX;
    auto encoded = scpp::json::encode_fields(&largest, [](const void* input, scpp::Encoder& out) {
        out.write_unsigned(*static_cast<const std::uint64_t*>(input));
    }).value();
    assert(std::string_view(encoded.data(), encoded.size()) == "18446744073709551615");
#endif
    row_batch batch;
    for (bool empty : {true, false}) {
#ifdef CURRENT_CPP
        auto owner = empty ? App::empty_charges_() : App::make_charges_();
        auto bind = [&](auto ids) { catalog::bind_rows(*owner.operator->(), catalog::selection::use_charges, 7, batch, ids); };
#else
        auto* owner = empty ? fn_empty_charges() : fn_make_charges();
        scpp_ir::scope_drop guard{owner, scpp_ir::drop_shared};
        auto bind = [&](auto ids) { catalog::bind_rows(catalog::borrow(owner), 7, batch, ids); };
#endif
#ifdef CHECK_JSON
#ifdef CURRENT_CPP
        constexpr auto selection = catalog::selection::use_charges;
        auto json = catalog::encode_selected(*owner.operator->(), selection).value();
        auto decode = catalog::decode_selected<selection>;
#else
        auto json = catalog::encode_selected(catalog::borrow(owner)).value();
        auto decode = catalog::decode_selected;
#endif
        std::string_view wire(json.data(), json.size());
        auto projected = decode(json).value();
        assert(projected.items && projected.references && projected.code == (empty ? 17 : 255));
        assert(!decode(scpp::string(R"({"code":256})")));
        assert(!decode(scpp::string(R"({"code":-1})")));
        if (empty) {
            assert(wire == R"({"items":[],"references":[],"code":17})");
            assert(projected.items->empty() && projected.references->empty());
            auto missing = decode(scpp::string("{}")).value();
            assert(!missing.items && !missing.references);
        } else {
            assert(wire == R"({"items":[{"amount":11},{"amount":23}],"references":[{"amount":37},null,{"amount":37}],"code":255})");
            assert(projected.items->size() == 2 && projected.items->at(0).amount == 11 && projected.items->at(1).amount == 23);
            const auto& refs = *projected.references;
            assert(refs.size() == 3 && refs[0] && refs[0]->amount == 37 && !refs[1] && refs[2] && refs[2]->amount == 37);
            assert(!decode(scpp::string(R"({"items":[null]})")));
            assert(!decode(scpp::string(R"({"references":[{},false]})")));
        }
#endif
        struct state { const void* ptrs[5]{}; int count{}; bool fail{}; } seen;
        identity_reader ids{&seen, [](void* ctx, std::string_view model, const void* object) -> std::optional<scpp::int64> {
            auto& s = *static_cast<state*>(ctx);
            int i = s.count++;
            assert(i < 5 && object && model == (i ? "Charge" : "Charges"));
            if (s.ptrs[i]) assert(s.ptrs[i] == object);
            s.ptrs[i] = object;
            if (i == 4 && s.fail) throw 37;
            return i == 4 ? 3 : i;
        }};
        if (empty) {
            bind(ids);
            assert(seen.count == 1 && batch.rows.size() == 1 && batch.cells.size() == 1);
            assert(batch.sequences.size() == 2 && !batch.sequences[0].size && !batch.sequences[1].size);
            continue;
        }
        seen.fail = true;
        try { bind(ids); assert(false); } catch (int error) { assert(error == 37); }
        assert(seen.count == 5 && batch.rows.size() == 1 && batch.cells.size() == 1 && batch.sequences.size() == 2);
        seen.count = 0;
        seen.fail = false;
        bind(ids);
        assert(seen.count == 5 && seen.ptrs[1] != seen.ptrs[2] && seen.ptrs[3] == seen.ptrs[4]);
    }
    assert(batch.rows.size() == 6 && batch.cells.size() == 7 && batch.sequences.size() == 4);
    assert(std::get<std::uint64_t>(batch.cells[0].value) == 17 && std::get<std::uint64_t>(batch.cells[6].value) == 255);
    for (int i = 0; i < 4; ++i) {
        const auto& row = batch.rows[2+i];
        assert(row.parent == 1 && row.root_id == 7 && row.relationship == (i < 2 ? "items" : "references"));
        assert(row.index == (i < 2 ? i : (i == 2 ? 0 : 2)));
    }
    assert(batch.sequences[2].size == 2 && batch.sequences[3].size == 3);
    assert(std::get<scpp::int64>(batch.cells[1].value) == 11 && std::get<scpp::int64>(batch.cells[2].value) == 23);
    assert(std::get<scpp::int64>(batch.cells[3].value) == 37 && std::get<scpp::int64>(batch.cells[5].value) == 37);
    assert(std::holds_alternative<std::nullptr_t>(batch.cells[4].value) && batch.cells[4].index == 1 && batch.cells[4].row == 1);
}
""")
    exe = out / 'check'
    subprocess.run([args.clang, '-O2', *(['-fsanitize=address,undefined', '-fno-omit-frame-pointer'] if args.sanitize_owners else []), '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    '-I', root / 'compiler/05_backend/native', *(['-DCURRENT_CPP'] if current else []),
                    host, *units, *(['-DCHECK_JSON', args.json] if args.json else []), archive, '-o', exe], check=True)
    subprocess.run([exe], check=True, timeout=5)


with tempfile.TemporaryDirectory() as work, ThreadPoolExecutor(max_workers=3) as pool:
    jobs = [pool.submit(check, mode, Path(work)) for mode in args.mode or ('current-cpp', 'cpp', 'llvm')]
    for job in jobs:
        job.result()
