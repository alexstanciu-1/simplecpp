"""Compile the first four complete stub files and exercise them from another unit."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

repo = Path(__file__).resolve().parents[5]
files = ('05_backend/cpp_support/strings.phs', 'host/regex.phs', 'host/fragment_worker.phs', 'types/conversion.phs')
with tempfile.TemporaryDirectory(prefix='scpp-declarations-') as tmp:
    work = Path(tmp)
    app = work / 'app'
    app.mkdir()
    for path in files:
        dest = app / path
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(repo / 'compiler-scpp' / path, dest)
    (app / 'module.json').write_text('{"dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / 'main.phs').write_text(r'''
use scpp\compiler\Cpp_String_Literals;
use scpp\compiler\value_conversion;
use scpp\compiler\conversion_context;
use scpp\compiler\constant_evaluation;
use scpp\compiler\constant_fact;
use scpp\compiler\constant_fact_kind;
class FactSlot {public constant_fact $fact;}
function default_fact():constant_fact {$fact constant_fact; return $fact;}
function round_trip(FactSlot $slot, constant_fact $fact):constant_fact {
    $slot->fact = $fact;
    return $slot->fact;
}
use function scpp\compiler\regex_find_span;
$headers hash<bool,string> = [];
$end = 12;
echo Cpp_String_Literals::equal_bytes("a","b",$headers), Cpp_String_Literals::bytes("x"), fragment_bytes(4);
echo value_conversion::name(value_conversion::identity);
if ((int)enum_value(conversion_context::value_argument) !== 6 || (int)enum_value(constant_evaluation::unavailable) !== 0) {return 1;}
if (regex_find_span("a","b",0,$end) !== 0 || $end !== 12 || count($headers) !== 0) {return 2;}
$slot = new FactSlot();
$fact = default_fact();
if ($slot->fact->kind !== constant_fact_kind::unknown || $fact->kind !== constant_fact_kind::unknown) {return 3;}
$fact->kind = constant_fact_kind::known_null;
if (round_trip($slot, $fact)->kind !== constant_fact_kind::known_null) {return 4;}
$fact->kind = constant_fact_kind::boolean_value;
$fact->boolean_value = false;
if (round_trip($slot, $fact)->kind !== constant_fact_kind::boolean_value || $slot->fact->boolean_value) {return 5;}
$fact->kind = constant_fact_kind::integer_value;
$fact->integer_value = 9223372036854775807;
if (round_trip($slot, $fact)->integer_value !== 9223372036854775807 || $slot->fact->kind !== constant_fact_kind::integer_value) {return 6;}
$fact->kind = constant_fact_kind::floating_value;
$fact->floating_value = 0.0;
if (round_trip($slot, $fact)->floating_value !== 0.0 || $slot->fact->kind !== constant_fact_kind::floating_value) {return 7;}
return 0;
''')
    out = work / 'out'
    subprocess.run(['php', 'compiler/main.php', 'project', app, 'build/clang/native-layout/facts.json',
                    out, '--force'], cwd=repo, check=True, stdout=subprocess.DEVNULL)
    units = json.loads((out / 'manifest.json').read_text())['translation_units']
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-Iruntime/generated/public',
                    *(out / path for path in units), 'build/clang/libscpp_runtime.a', '-o', work / 'probe'],
                   cwd=repo, check=True)
    header, = out.rglob('record_constant_fact.hpp')
    layout = work / 'layout.cpp'
    layout.write_text(f'#include "{header}"\n' + r"""
#include <cstdio>
#include <type_traits>
using Fact = App::scpp_escape_app_73637070::compiler::constant_fact;
static_assert(std::is_trivially_copyable_v<Fact>);
int main() { std::printf("constant_fact sizeof=%zu alignof=%zu\n", sizeof(Fact), alignof(Fact)); }
""")
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-Iruntime/generated/public',
                    layout, '-o', work / 'layout'], cwd=repo, check=True)
    subprocess.run([work / 'layout'], check=True)
    assert subprocess.check_output([work / 'probe']) == b''
    print(f'{len(files)} whole stub files, {len(units)} C++ units, linked probe passed')
