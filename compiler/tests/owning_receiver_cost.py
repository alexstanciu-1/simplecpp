"""Measure ordinary method retain/allocation counts and layout with an owning method on the same class."""
import json
import re
import sys
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from app_namespace_native import invoke, service

repo = Path(__file__).resolve().parents[2]
source = '''
interface Node { public function get(): int; }
class Item implements Node {
    public int $n;
    public function __construct(set:$n) {}
    public override function get(): int { return $this->n; }
    public function relay(): int { return $this->get(); }
    OWN_METHOD
}
function make_item(int $n): Item { return new Item($n); }
function ordinary(Item $item): int { return $item->get(); }
return 0;
'''
driver = '''
#include "units/app/main.cpp"
#include <cassert>
#include <cstdio>
#include <cstdlib>
#include <new>
static unsigned allocations;
void* operator new(std::size_t n) {
    if (void* p = std::malloc(n)) { ++allocations; return p; }
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { std::free(p); }
void scpp::throw_empty_owner() { std::abort(); }
int main() {
    auto owner = scpp_scalar::fn_make_item(73);
    auto* item = static_cast<scpp_scalar::r_Item*>(scpp_ir::require(owner));
    auto before = allocations;
    auto retains = scpp::test_retains;
    assert(scpp_scalar::fn_Q_4_Item_member_5_relay(*item) == 73);
    assert(allocations == before && scpp::test_retains == retains);
    assert(scpp_scalar::fn_ordinary(owner) == 73 && allocations == before);
    std::printf("%zu %zu %u\\n", sizeof(*item), sizeof(scpp_ir::allocation),
                scpp::test_retains - retains);
    scpp_ir::drop_shared(owner);
}
'''
with TemporaryDirectory() as tmp:
    work = Path(tmp)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'entry':'main.phs'}))
    (work / 'test.cpp').write_text(driver)
    inc = work / 'include/scpp'
    inc.mkdir(parents=True)
    header = (repo / 'runtime/generated/public/scpp/owner_access.hpp').read_text()
    assert header.count('++count;') == 1
    (inc / 'owner_access.hpp').write_text(header.replace('namespace scpp {', 'namespace scpp { inline unsigned test_retains;')
                                          .replace('++count;', '++test_retains; ++count;'))
    observations = []
    ordinary_bodies = []
    # Two instrumented Clang builds take about four seconds locally. The default
    # check compares the emitted ordinary methods; run without --quick for live counts.
    for name, method in [('plain', ''), ('owned', 'public function self_owner(): Item {return $this;}')]:
        (app / 'main.phs').write_text(source.replace('OWN_METHOD', method))
        out = work / name
        process = service(app, out)
        try:
            result = invoke(process)
            assert 'error' not in result, result
        finally:
            process.stdin.close()
            process.wait()
        unit = (out / 'units/app/main.cpp').read_text()
        ordinary_bodies.append([re.search(r'^int64_t ' + symbol + r'\(\[\[maybe_unused\]\][^;]+?\) \{\n.*?^\}', unit, re.S | re.M)[0]
                                for symbol in ('fn_Q_4_Item_member_5_relay', 'fn_ordinary')])
        if '--quick' in sys.argv:
            continue
        exe = work / 'check'
        subprocess.run(['clang++', '-std=c++20', '-O0', '-I', inc.parent, '-I', out, '-I', repo / 'runtime/generated/public',
                        work / 'test.cpp', '-o', exe], check=True)
        observations.append(subprocess.check_output([exe], text=True).strip())
    assert ordinary_bodies[0] == ordinary_bodies[1]
    if '--quick' in sys.argv:
        sys.exit(0)
    assert observations[0] == observations[1], observations
    print('Payload bytes, allocation bytes, by-value retains:', observations[0])
