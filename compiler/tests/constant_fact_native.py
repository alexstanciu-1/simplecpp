"""Compile the by-value evaluator specimen, check scalar identity and measure its ABI."""
import json
import os
from pathlib import Path
import statistics
import subprocess
import tempfile

from app_namespace_native import ROOT, invoke, service, write_build


SOURCE = Path(__file__).with_name('constant_fact') / 'main.phs'
FACT = ROOT / 'compiler/examples/constant_evaluation/constant_fact.phs'
PREPARE = r'''
require $argv[1];
use scpp\compiler\{Parser, Preparation, Tokenizer, entry_target, flavor, source_file};
$text = file_get_contents($argv[2]);
$target = new entry_target(31);
$samples = [];
for ($i = 0; $i < 22; ++$i) {
    $source = new source_file('entry', $text, flavor::php);
    $file = (new Parser((new Tokenizer($source))->tokenize()))->parse();
    $start = hrtime(true);
    (new Preparation())->prepare($file, $target);
    if ($i >= 1) $samples[] = (hrtime(true) - $start) / 1e6;
}
echo json_encode($samples);
'''

NATIVE = r'''
#include <algorithm>
#include <array>
#include <bit>
#include <chrono>
#include <cstdint>
#include <cstdio>
#include <limits>
#include <type_traits>

int main() {
#ifdef LOWERED_IR
    using namespace scpp_scalar;
    using Fact = r_constant_fact;
    const auto make_float = [](double value) { return fn_floatFact(std::bit_cast<std::int64_t>(value)); };
    if (entry() != 8) return 1;
    auto unknown = fn_evaluateFact(fn_unavailableFact(), true);
    auto none = fn_evaluateFact(fn_nullFact(), true);
    auto f = fn_evaluateFact(fn_boolFact(false), true);
    auto zero = fn_evaluateFact(fn_intFact(0), true);
    auto max = fn_evaluateFact(fn_intFact(std::numeric_limits<std::int64_t>::max()), true);
    auto negative = fn_evaluateFact(make_float(-0.0), true);
    auto declined = fn_evaluateFact(none, false);
    auto copy = max;
    copy.f_integerValue = 1;
    constexpr auto kind = &Fact::f_kind;
    constexpr auto integer = &Fact::f_integerValue;
    constexpr auto boolean = &Fact::f_booleanValue;
    constexpr auto floating = &Fact::f_floatValue;
    decltype(&fn_evaluateFact) volatile evaluate = &fn_evaluateFact;
#else
    using namespace App;
    using Fact = scpp_records::constant_fact;
    if (scpp_entry_body() != 8) return 1;
    auto unknown = evaluateFact_(unavailableFact_(), true);
    auto none = evaluateFact_(nullFact_(), true);
    auto f = evaluateFact_(boolFact_(false), true);
    auto zero = evaluateFact_(intFact_(0), true);
    auto max = evaluateFact_(intFact_(std::numeric_limits<std::int64_t>::max()), true);
    auto negative = evaluateFact_(floatFact_(-0.0), true);
    auto declined = evaluateFact_(none, false);
    auto copy = max;
    copy.integerValue = 1;
    constexpr auto kind = &Fact::kind;
    constexpr auto integer = &Fact::integerValue;
    constexpr auto boolean = &Fact::booleanValue;
    constexpr auto floating = &Fact::floatValue;
    decltype(&evaluateFact_) volatile evaluate = &evaluateFact_;
#endif
    static_assert(std::is_trivially_copyable_v<Fact>);
    if (unknown.*kind != 0 || none.*kind != 1 || f.*kind != 2 || f.*boolean) return 2;
    if (zero.*kind != 3 || zero.*integer != 0 || max.*kind != 3 ||
        max.*integer != std::numeric_limits<std::int64_t>::max()) return 3;
    if (negative.*kind != 4 || std::bit_cast<std::uint64_t>(negative.*floating) != (UINT64_C(1) << 63)) return 4;
    if (declined.*kind != 0 || none.*kind != 1 || copy.*integer == max.*integer) return 5;
    std::printf("sizeof=%zu alignof=%zu\n", sizeof(Fact), alignof(Fact));
    std::array<Fact, 6> inputs{unknown, none, f, zero, max, negative};
    constexpr int calls = 240000;
    std::array<double, 11> samples{};
    for (int run = -1; run < static_cast<int>(samples.size()); ++run) {
        unsigned checksum = 0;
        auto start = std::chrono::steady_clock::now();
        for (int i = 0; i < calls; ++i) {
            checksum += evaluate(inputs[i % inputs.size()], (i % 12) < 6).*kind;
        }
        auto elapsed = std::chrono::duration<double, std::nano>(std::chrono::steady_clock::now() - start);
        if (checksum != (calls / 12) * (0 + 1 + 2 + 3 + 3 + 4)) return 6;
        if (run >= 0) samples[run] = elapsed.count() / calls;
    }
    std::sort(samples.begin(), samples.end());
    std::printf("native identity/decline median %.2f ns/call (%d calls/sample)\n", samples[5], calls);
}
'''


def prove(work):
    app = work / 'app'
    app.mkdir()
    specimen = app / 'main.phs'
    specimen.write_bytes(FACT.read_bytes() + b'\n' + SOURCE.read_bytes())
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    out = work / 'out'
    with service(app, out) as proc:
        result = invoke(proc)
        assert 'error' not in result, result
        assert invoke(proc)['preparation']['prepared'] == 0
        proc.stdin.close()
    units = [out / u for u in json.loads((out / 'manifest.json').read_text())['translation_units']]
    body, = [u for u in units if 'fn_evaluateFact(' in u.read_text() or 'int scpp_entry_body()\n{' in u.read_text()]
    probe = work / 'probe.cpp'
    selection = '#define LOWERED_IR\n' if 'fn_evaluateFact(' in body.read_text() else ''
    probe.write_text(f'#include "{body}"\n' + selection + NATIVE)
    cmd = write_build(work, [probe, *(u for u in units if u != body and u.name != 'entry.cpp')])
    subprocess.run(cmd, cwd=work, check=True)
    subprocess.run([work / 'program'], check=True)
    output = subprocess.check_output(['php', '-r', PREPARE, ROOT / 'compiler/boot.php', specimen],
                                     env={**os.environ, 'XDEBUG_MODE': 'off'})
    samples = json.loads(output)
    print(f'{specimen.stat().st_size} bytes, {len(samples)} warm-process fresh preparations: '
          f'median {statistics.median(samples):.3f} ms, range {min(samples):.3f}–{max(samples):.3f} ms')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        prove(Path(tmp))
