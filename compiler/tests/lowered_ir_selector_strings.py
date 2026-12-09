"""Check owning selector rows after the model dies and binary-safe JSON projections."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/selector_strings'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--sanitize-owners', action='store_true', help='Instrument the native payload lifecycle probe')
parser.add_argument('--json', type=Path, help='JSON runtime archive for this configured checkout')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
args = parser.parse_args()
selection = fixture / 'catalog/receipt.phs'

def check(mode, work):
    out = work / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, fixture, out,
                    *([] if mode == 'current-cpp' else [selection])], cwd=root, check=True)
    units = []
    if mode == 'current-cpp':
        model, = (p for p in (out / 'units').rglob('*.cpp') if 'make_receipt_()' in p.read_text())
        with (out / 'catalog.hpp').open('w') as stream:
            subprocess.run([args.php, 'compiler/main.php', 'selector-writer', 'php', fixture / 'model.phs',
                            args.archive.parent / 'native-layout/facts.json', 'receipt', selection, '--legacy-cpp'],
                           cwd=root, stdout=stream, check=True)
        setup = f'#include "{model}"\n#include "catalog.hpp"\nnamespace receipt = App::selectors::catalog_receipt;\n'
    else:
        ext = '.cpp' if mode == 'cpp' else '.ll'
        units = [out / ('model' + ext), out / 'selectors' / ('receipt' + ext)]
        setup = '#include "owner_support.hpp"\n#include "selectors/receipt.hpp"\nnamespace receipt = scpp_ir::selectors::catalog_receipt;\n'
        if mode == 'cpp':
            setup += 'namespace scpp_scalar { scpp_ir::control* fn_make_receipt(); scpp_ir::control* fn_empty_receipt(); scpp_ir::control* fn_blank_receipt(); } using scpp_scalar::fn_make_receipt; using scpp_scalar::fn_empty_receipt; using scpp_scalar::fn_blank_receipt;\n'
        else:
            for unit in units:
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
            units += [root / 'compiler/05_backend/emit_llvm/native' / f for f in ('owners.cpp', 'cleanup.cpp', 'packs.cpp', 'errors.cpp')]
            setup += 'extern "C" { scpp_ir::control* fn_make_receipt(); scpp_ir::control* fn_empty_receipt(); scpp_ir::control* fn_blank_receipt(); }\n'
    native = root / 'compiler/05_backend/native'
    host = out / 'host.cpp'
    host.write_text(setup + r'''
#include <cassert>
enum class receipt_visit_error { after_lines };
using namespace std::literals;
#ifdef CURRENT_CPP
constexpr auto selected = receipt::selection::use_receipt;
#define READ receipt::decode_selected<selected>
#else
#define READ receipt::decode_selected
#endif
std::string_view bytes(const scpp::string& value) {
    return {value.data(), static_cast<size_t>(value.size())};
}
int main() {
    App::selected::row_batch batch;
    {
        #ifdef CURRENT_CPP
        auto owner = App::make_receipt_();
        auto& model = *owner.operator->();
        auto bind = [&](auto identity) { receipt::bind_rows(model, selected, 37, batch, identity); };
#ifdef CHECK_JSON
        auto json = receipt::encode_selected(model, selected).value();
#endif
#else
        auto* owner = fn_make_receipt();
        scpp_ir::scope_drop guard{owner, scpp_ir::drop_shared};
        auto* model = receipt::borrow(owner);
        auto bind = [&](auto identity) { receipt::bind_rows(model, 37, batch, identity); };
#ifdef CHECK_JSON
        auto json = receipt::encode_selected(model).value();
#endif
#endif
        bind(App::selected::identity_reader{});
        App::selected::identity_reader fail{&batch, [](void* context, std::string_view type, const void*) -> std::optional<scpp::int64> {
            if (type == "ReceiptTotal") {
                const auto& b = *static_cast<App::selected::row_batch*>(context);
                assert(b.rows.size() == 3 && b.cells.size() == 11 && b.sequences.size() == 2);
                assert(bytes(std::get<scpp::string>(b.cells.back().value)) == "a separately allocated line with Z\0Y"sv);
                throw receipt_visit_error::after_lines;
            }
            return std::nullopt;
        }};
        try { bind(fail); assert(false); }
        catch (receipt_visit_error e) { assert(e == receipt_visit_error::after_lines); }
#ifdef CHECK_JSON
        assert(bytes(json) == R"({"label":"a heap-backed label containing A\u0000B","lines":["first","","a separately allocated line with Z\u0000Y"],"total":{"amount":17,"tax":-2.75},"memo":"copied heap-backed memo with M\u0000N"})");
        auto projection = READ(json).value();
        assert(projection.total && projection.total->tax == -2.75);
        assert(projection.memo && *projection.memo && bytes(**projection.memo) == "copied heap-backed memo with M\0N"sv);
        auto null_memo = READ(scpp::string(R"({"memo":null})")).value();
        auto blank_memo = READ(scpp::string(R"({"memo":""})")).value();
        assert(null_memo.memo && !*null_memo.memo);
        assert(blank_memo.memo && *blank_memo.memo && bytes(**blank_memo.memo).empty());
        assert(!READ(scpp::string(R"({"memo":false})")));
        assert(!READ(scpp::string(R"({"total":{"tax":false}})")));
        assert(bytes(*projection.label) == "a heap-backed label containing A\0B"sv);
        assert(projection.lines && projection.lines->size() == 3);
        assert(bytes(projection.lines->back()) == "a separately allocated line with Z\0Y"sv);
        auto missing = READ(scpp::string("{}")).value();
        auto empty = READ(scpp::string(R"({"lines":[]})")).value();
        assert(!missing.memo);
        assert(!missing.lines && empty.lines && empty.lines->empty());
        assert(!READ(scpp::string(R"({"lines":["ok",1]})")));
#endif
    }
    assert(batch.rows.size() == 2 && batch.rows[0].root_id == 37 && batch.rows[1].parent == 0);
    assert(batch.sequences.size() == 1 && batch.sequences[0].size == 3 && batch.sequences[0].field == "lines");
    assert(batch.cells.size() == 7 && std::get<scpp::int64>(batch.cells[4].value) == 17);
    assert(batch.cells[5].field == "tax" && std::get<double>(batch.cells[5].value) == -2.75);
    assert(bytes(std::get<scpp::string>(batch.cells[6].value)) == "copied heap-backed memo with M\0N"sv);
    App::selected::row_batch empty_batch;
    for (bool blank : {false,true}) {
#ifdef CURRENT_CPP
        auto empty_owner = blank ? App::blank_receipt_() : App::empty_receipt_();
        receipt::bind_rows(*empty_owner.operator->(), selected, 38, empty_batch);
#else
        auto* empty_owner = blank ? fn_blank_receipt() : fn_empty_receipt();
        receipt::bind_rows(receipt::borrow(empty_owner), 38, empty_batch);
        scpp_ir::drop_shared(empty_owner);
#endif
        const auto& memo = empty_batch.cells.back();
        assert(memo.field == "memo");
        if (blank) assert(bytes(std::get<scpp::string>(memo.value)).empty());
        else assert(std::holds_alternative<std::nullptr_t>(memo.value));
    }
    assert(empty_batch.cells.size() == 8 && bytes(std::get<scpp::string>(empty_batch.cells[0].value)).empty());
    assert(std::get<double>(empty_batch.cells[2].value) == 0.125);
    assert(empty_batch.sequences.size() == 2 && empty_batch.sequences[0].size == 0);
    std::string_view expected[]{"a heap-backed label containing A\0B"sv, "first", "", "a separately allocated line with Z\0Y"sv};
    for (int i = 0; i < 4; ++i) {
        const auto& cell = batch.cells[i];
        assert(cell.row == 0 && cell.index == i - 1 && cell.field == (i ? "lines" : "label"));
        assert(bytes(std::get<scpp::string>(cell.value)) == expected[i]);
    }
}
''')
    exe = out / 'test'
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    *(['-fsanitize=address,undefined'] if args.sanitize_owners else []),
                    '-I', native, *(['-DCURRENT_CPP'] if mode == 'current-cpp' else []),
                    host, *units, *(['-DCHECK_JSON', args.json] if args.json else []), args.archive, '-o', exe], check=True)
    subprocess.run([exe], check=True, timeout=5)

with tempfile.TemporaryDirectory() as work, ThreadPoolExecutor(max_workers=3) as pool:
    out = Path(work)
    jobs = [pool.submit(check, mode, out) for mode in ('current-cpp', 'cpp', 'llvm')]
    for job in jobs:
        job.result()
    probe = out / 'owner_lifetime'
    subprocess.run([args.clang, '-O2', '-std=c++23', '-stdlib=libc++',
                    *(['-fsanitize=address,undefined'] if args.sanitize_owners else []),
                    '-I', root / 'compiler/05_backend/native', '-I', root / 'runtime/generated/public',
                    fixture / 'owner_lifetime.cpp', root / 'compiler/05_backend/emit_llvm/native/owners.cpp',
                    args.archive, '-o', probe], check=True)
    subprocess.run([probe], check=True, timeout=5)
