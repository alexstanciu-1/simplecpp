"""Compare opaque selector adapters with the generated current-C++ catalog.

Compiling all three native hosts took 3.49 s at O2 and 3.12 s at O0 in isolation
on WSL. CTest runs the opaque LLVM host by default. Run this script without
--quick for the three-path matrix, adding --json ARCHIVE for selected encoding.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixture = root / 'compiler/tests/fixtures/lowered_ir/selector_model'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--quick', action='store_true')
parser.add_argument('--opt', choices=['0', '1', '2'], default='0')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--json', type=Path, help='JSON runtime archive for this publication')
args = parser.parse_args()
row_checks = r'''
#include <cassert>
#include <cstring>
#include <stdexcept>
using namespace App::selected;

#ifdef CHECK_JSON
void check_json(const scpp::string& value, bool discounted) {
    std::string_view expected = discounted
        ? R"({"id":4,"price":{"amount":17},"discount":{"amount":23},"same_discount":{"amount":23},"booked":true,"credit":0,"approved":false,"factor":1.25})"
        : R"({"id":4,"price":{"amount":17},"discount":null,"same_discount":null,"booked":false,"credit":null,"approved":null,"factor":null})";
    assert((std::string_view{value.data(),static_cast<size_t>(value.size())} == expected));
}

template<class Decode> void check_decode(Decode decode) {
    auto read = [&](std::string_view input) { return decode(scpp::string(input.data(), input.size())); };
    auto partial = read(R"({"price":{"amount":17,"hidden":[1,2]},"discount":null})");
    assert(partial && !partial->approved && !partial->factor && !partial->credit && !partial->id && !partial->same_discount);
    assert(partial->price && partial->price->amount == 17);
    assert(partial->discount && !*partial->discount);
    auto typed = read(R"({"approved":false,"factor":1.25})");
    assert(typed && typed->approved && *typed->approved && !**typed->approved);
    assert(typed->factor && *typed->factor && **typed->factor == 1.25);
    auto cleared = read(R"({"approved":null,"factor":null})");
    assert(cleared && cleared->approved && !*cleared->approved && cleared->factor && !*cleared->factor);
    auto zero = read(R"({"credit":0})");
    assert(zero && zero->credit && *zero->credit && **zero->credit == 0);
    auto absent = read(R"({"credit":null})");
    assert(absent && absent->credit && !*absent->credit);
    auto present = read(R"({"booked":false,"id":-5,"discount":{"amount":23},"internal":{"extra":0}})");
    assert(present && present->id == -5 && present->discount && *present->discount);
    assert((*present->discount)->amount == 23 && present->booked && !*present->booked);
    for (auto invalid : {R"({"internal":0,"internal":1})", R"({"price":{"unknown":1}})",
                         R"({"id":2,"id":2})", R"({"booked":0})", R"({"approved":0})", R"({"factor":true})", R"({"internal":[1,]})", R"({} false)"}) assert(!read(invalid));
}
#endif

template<class Bind> void check_rows(const void* root, bool discounted, Bind bind) {
    struct state { const void* root; const void* discount{}; int calls{}; int fail_at{}; } seen{root};
    identity_reader identity{&seen, [](void* context, std::string_view model, const void* object) -> std::optional<scpp::int64> {
        auto& s = *static_cast<state*>(context);
        ++s.calls;
        if (s.calls == s.fail_at) throw std::runtime_error("identity failed");
        if (s.calls == 1) { assert(object == s.root && model == "Invoice"); return 71; }
        assert(object && object != s.root && model == "Price");
        if (s.calls == 3) s.discount = object;
        if (s.calls == 4) assert(s.discount == object);
        return s.calls == 2 ? 72 : 73;
    }};
    row_batch batch;
    batch.sequences.push_back({0, "previous", 9});
    bind(batch, identity);
    const auto rows = discounted ? 4u : 2u;
    assert(batch.rows.size() == rows && batch.cells.size() == 8);
    assert(batch.rows[0].parent == -1 && batch.rows[0].root_id == 41 && batch.rows[0].source_id == 71);
    assert(batch.rows[1].relationship == "price" && batch.rows[1].source_id == 72);
    assert(batch.cells[0].field == "id" && std::get<scpp::int64>(batch.cells[0].value) == 4);
    assert(batch.cells[1].field == "amount" && std::get<scpp::int64>(batch.cells[1].value) == 17);
    for (unsigned i = 2; i < 4; ++i) {
        const auto label = i == 2 ? "discount" : "same_discount";
        if (discounted) {
            assert(batch.rows[i].parent == 0 && batch.rows[i].index == -1 && batch.rows[i].source_id == 73);
            assert(batch.rows[i].relationship == label && batch.cells[i].row == i);
            assert(std::get<scpp::int64>(batch.cells[i].value) == 23);
        } else {
            assert(batch.cells[i].row == 0 && batch.cells[i].field == label);
            assert(std::holds_alternative<std::nullptr_t>(batch.cells[i].value));
        }
    }
    assert(batch.cells[4].field == "booked" && std::get<bool>(batch.cells[4].value) == discounted);
    assert(batch.cells[5].field == "credit");
    if (discounted) assert(std::get<scpp::int64>(batch.cells[5].value) == 0);
    else assert(std::holds_alternative<std::nullptr_t>(batch.cells[5].value));
    assert(batch.cells[6].field == "approved" && batch.cells[7].field == "factor");
    if (discounted) {
        assert(!std::get<bool>(batch.cells[6].value));
        assert(std::get<double>(batch.cells[7].value) == 1.25);
    } else {
        assert(std::holds_alternative<std::nullptr_t>(batch.cells[6].value));
        assert(std::holds_alternative<std::nullptr_t>(batch.cells[7].value));
    }
    seen.calls = 0;
    seen.fail_at = discounted ? 4 : 2;
    try { bind(batch, identity); assert(false); }
    catch (const std::runtime_error& e) { assert(std::strcmp(e.what(), "identity failed") == 0); }
    assert(batch.rows.size() == rows && batch.cells.size() == 8);
    assert(batch.sequences.size() == 1 && batch.sequences.front().field == "previous");
    seen.calls = seen.fail_at = 0;
    bind(batch, identity);
    assert(batch.rows.size() == 2 * rows && batch.cells.size() == 16);
    assert(batch.rows[rows + 1].parent == rows && batch.cells[8].row == rows);
}
'''


def verify(mode, work):
    out = work / mode
    cmd = [args.php, 'compiler/tools/lowered_ir.php', mode, fixture, out]
    selection = fixture / 'catalog/invoice.phs'
    if mode != 'current-cpp':
        cmd.append(selection)
    subprocess.run(cmd, check=True, cwd=root)
    host = out / 'host.cpp'
    units = []
    if mode == 'current-cpp':
        model, = [p for p in (out / 'units').rglob('*.cpp') if 'make_invoice_()' in p.read_text()]
        catalog = out / 'catalog.hpp'
        with catalog.open('w') as stream:
            subprocess.run([args.php, 'compiler/main.php', 'selector-writer', 'php', fixture / 'model.phs',
                            args.archive.parent / 'native-layout/facts.json', 'invoice', selection, '--legacy-cpp'],
                           stdout=stream, cwd=root, check=True)
        host.write_text(f'#include "{model}"\n#include "catalog.hpp"\n' + row_checks + '''
int main() {
    namespace invoice = App::selectors::catalog_invoice;
    for (bool discounted : {false,true}) {
        auto owner = discounted ? App::make_discounted_() : App::make_invoice_();
        auto& model = *owner.operator->();
#ifdef CHECK_JSON
        check_decode(invoice::decode_selected<invoice::selection::use_invoice>);
        check_json(invoice::encode_selected(model,invoice::selection::use_invoice).value(),discounted);
#endif
        check_rows(&model, discounted, [&](auto& batch, auto identity) {
            invoice::bind_rows(model, invoice::selection::use_invoice, 41, batch, identity);
        });
    }
}
''')
    else:
        if mode == 'cpp':
            wrong = 'scpp_scalar::fn_make_price()'
            get = 'discounted ? scpp_scalar::fn_make_discounted() : scpp_scalar::fn_make_invoice()'
            declaration = 'namespace scpp_scalar { scpp_ir::control* fn_make_invoice(); scpp_ir::control* fn_make_discounted(); scpp_ir::control* fn_make_price(); }'
        else:
            wrong = 'fn_make_price()'
            get = 'discounted ? fn_make_discounted() : fn_make_invoice()'
            declaration = 'extern "C" { scpp_ir::control* fn_make_invoice(); scpp_ir::control* fn_make_discounted(); scpp_ir::control* fn_make_price(); }'
        host.write_text('#include "owner_support.hpp"\n#include "selectors/invoice.hpp"\n' + declaration + row_checks + '''
int main() {
    namespace invoice = scpp_ir::selectors::catalog_invoice;
    try { invoice::borrow(nullptr); return 1; }
    catch (const std::runtime_error& e) { assert(std::strcmp(e.what(), "ownership_empty_access") == 0); }
    constexpr scpp::application_control::lifecycle foreign_ops{};
    scpp::application_control foreign(foreign_ops);
    try { invoice::borrow(&foreign); return 3; }
    catch (const std::runtime_error& e) { assert(std::strcmp(e.what(), "invalid_object_cast") == 0); }
    auto* unrelated = ''' + wrong + ''';
    try { invoice::borrow(unrelated); return 2; }
    catch (const std::runtime_error& e) { assert(std::strcmp(e.what(), "invalid_object_cast") == 0); }
    scpp_ir::drop_shared(unrelated);
    for (bool discounted : {false,true}) {
    auto* owner = ''' + get + ''';
    const auto* handle = invoice::borrow(owner);
#ifdef CHECK_JSON
    check_decode(invoice::decode_selected);
    check_json(invoice::encode_selected(handle).value(),discounted);
#endif
    check_rows(scpp_ir::require(owner), discounted, [&](auto& batch, auto identity) { invoice::bind_rows(handle, 41, batch, identity); });
    scpp_ir::drop_shared(owner);
    }
}
''')
        ext = '.cpp' if mode == 'cpp' else '.ll'
        units = [out / ('model' + ext), out / 'selectors' / ('invoice' + ext)]
        if mode == 'llvm':
            for unit in units:
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
            units.append(root / 'compiler/05_backend/emit_llvm/native/owners.cpp')
    exe = out / 'test'
    subprocess.run([args.clang, '-O' + args.opt, '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    '-I', root / 'compiler/05_backend/native', host, *units, *(['-DCHECK_JSON', args.json] if args.json else []), args.archive, '-o', exe], check=True)
    p = subprocess.run([exe], capture_output=True, timeout=5)
    assert (p.returncode, p.stdout, p.stderr) == (0, b'', b''), (mode, p)


with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    jobs = [pool.submit(verify, mode, Path(tmp)) for mode in (('llvm',) if args.quick else ('current-cpp', 'cpp', 'llvm'))]
    for job in jobs:
        job.result()
