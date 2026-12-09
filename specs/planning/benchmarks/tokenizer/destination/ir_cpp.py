"""Time the published tokenizer with both C++ emitters, selecting only scan."""
import json
import statistics
import subprocess
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[4]
BUILD = ROOT / 'build/clang'
DRIVER = '''
#include <scpp/string.hpp>
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#ifdef IR_CPP
namespace scpp_scalar { int64_t fn_checked_scan(scpp::string&, int64_t); }
using scpp_scalar::fn_checked_scan;
#else
namespace App { scpp::int64 checked_scan_(scpp::string, scpp::int64); }
using App::checked_scan_;
#define fn_checked_scan checked_scan_
#endif
int main(int argc, char** argv) {
    if (argc != 2) return 2;
    std::string bytes;
    for (int i = 0; i < 512; ++i) bytes += "if === while xyz ";
    scpp::string text(bytes.data(), bytes.size()), invalid("if ?", 4);
    int hint = std::atoi(argv[1]);
    if (fn_checked_scan(invalid, hint) != -4) return 3;
    constexpr int expected = 2048 + 1 + 3;
    if (fn_checked_scan(text, hint) != expected) return 4;
    auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < 128; ++i)
        if (fn_checked_scan(text, hint) != expected) return 5;
    std::printf("%.3f\\n", std::chrono::duration<double, std::micro>(
        std::chrono::steady_clock::now() - start).count() / 128);
}
'''


def prepare_scanner(work):
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    (app / 'main.phs').write_text('return 0;')
    (app / 'scan.phs').write_bytes((HERE.parent / 'scanner.phs').read_bytes())
    (app / 'check.phs').write_text("""
function checked_scan(string $text, int $hint):int {
    $r=scan($text,$hint);
    if ($r->error >= 0) { return -1-$r->error; }
    $n=count($r->tokens);
    $last=$r->tokens[$n-1];
    return $n+$last->kind+$last->length;
}
""")
    return app


def benchmark(work):
    app = prepare_scanner(work)
    driver = work / 'driver.cpp'
    driver.write_text(DRIVER)
    samples = {}
    for mode in ('current', 'ir'):
        for selected in (False, True):
            name = mode + ('-on' if selected else '-off')
            out = work / ('out-' + name)
            flags = ['--ir-cpp'] if mode == 'ir' else []
            if selected:
                flags += ['--optimize-function=scan']
            subprocess.run(['php', ROOT / 'compiler/main.php', 'project', app, BUILD / 'native-layout/facts.json',
                            out, *flags], check=True, stdout=subprocess.DEVNULL)
            manifest = json.loads((out / 'manifest.json').read_text())
            src = [out / path for key, path in manifest['sources'].items() if Path(key).stem in ('scan', 'check')]
            scan = next(p for p in src if p.stem == 'scan').read_text()
            assert (('scpp_ir::append_fields<' if mode == 'ir' else 'destination_') in scan) == selected
            subprocess.run(['clang++', '-std=c++23', '-O2', '-g0', '-stdlib=libc++',
                            '-I', ROOT / 'runtime/generated/public', *(['-DIR_CPP'] if mode == 'ir' else []),
                            *src, driver, BUILD / 'libscpp_runtime.a', '-o', work / name], check=True)
            samples[name] = {'0': [], '2048': []}
    names = list(samples)
    for round_index in range(12):
        # Balance each executable's position in a round and alternate the capacity hint.
        for name in names[round_index % 4:] + names[:round_index % 4]:
            for hint in (('0', '2048') if round_index % 2 == 0 else ('2048', '0')):
                value = subprocess.check_output([work / name, hint], text=True)
                samples[name][hint].append(float(value))
    print(json.dumps({'unit': 'microseconds/scan', 'samples': samples, 'median': {
        name: {h: statistics.median(v) for h, v in hints.items()} for name, hints in samples.items()}}, indent=2))


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        benchmark(Path(directory))
