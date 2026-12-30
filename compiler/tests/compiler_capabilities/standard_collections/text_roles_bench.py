"""On-demand RT3.1 comparison. Run in each built checkout with its own SDKs.
python3 -B .../text_roles_bench.py WORK [--rt32|--rt33]
WORK/sdk-{cpp,llvm} follow fields.py. On Linux, pin the process to one CPU for timing.
"""
import json
from pathlib import Path
import statistics
import sys
import tempfile
import time

from fields import clients
from run import FLAGS, run

# Include the same runtime input construction and result consumption on both sides.
# Each application entry is called from a separate object to prevent folding the loop.
CASES = ['strrev', 'str_rot13', 'urlencode', 'rawurlencode', 'urldecode', 'rawurldecode']
INPUT = 'Ab+%20_c ~12' * 8
EXPECTED = '96:96:144:144:80:80'
if '--rt32' in sys.argv:
    CASES = ['strtolower', 'strtoupper', 'trim', 'bin2hex', 'addslashes', 'quoted_printable_encode']
    EXPECTED = '96:96:96:192:96:99'
if '--rt33' in sys.argv:
    CASES = ['str_contains', 'strpos', 'strstr', 'strspn', 'htmlspecialchars', 'str_replace']
    EXPECTED = '1:2:94:2:96:104'
DRIVER = r'''
#include <chrono>
#include <cstdio>
#include <cstdint>
#include <cstdlib>
#include <new>
using namespace std;
#ifdef COUNT
static size_t calls, bytes;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    ++calls;
    bytes += n;
    return __real__Znwm(n);
}
#endif
DECLARATIONS
extern "C" int __wrap_main(int, char**) {
    struct Case { const char* name; int64_t (*call)(int64_t); };
    const Case cases[] = {CASES};
    for (auto [name, call] : cases) {
        auto check = call(0);
#ifdef COUNT
        calls = bytes = 0;
        if (call(1) != check + 1) return 1;
        printf("%s %zu %zu\n",name,calls,bytes);
#else
        constexpr int64_t n = 30000;
        int64_t total = 0;
        auto start = chrono::steady_clock::now();
        for (int64_t i=0; i<n; ++i) total += call(i);
        auto elapsed = chrono::steady_clock::now() - start;
        if (total != check*n + n*(n-1)/2) return 2;
        printf("%s %.3f\n",name,chrono::duration<double,nano>(elapsed).count()/n);
#endif
    }
    return 0;
}
'''


def probe(client):
    source = ''.join(f'function test_{name}(int $i):int {{ $s = "{INPUT}"; '
                     f'$r = {name}($s); return strlen($r) + $i; }}\n' for name in CASES)
    if '--rt33' in sys.argv:
        bodies = [
            'return $i + (str_contains($s,"+") ? 1 : 0);',
            'if (take($n) = strpos($s,"+")) {return $i+$n;} return -1;',
            'if (take($r) = strstr($s,"+")) {return $i+strlen($r);} return -1;',
            'return $i + strspn($s,"Ab",0,null);',
            'return $i + strlen(htmlspecialchars($s,3,null,true));',
            '$n=0; $r=str_replace("+","-",$s,$n); return $i + strlen($r) + $n;',
        ]
        source = ''.join(f'function test_{name}(int $i):int {{ $s = "{INPUT}"; {body} }}\n'
                         for name, body in zip(CASES, bodies, strict=True))
    source += 'echo ' + ',":",'.join(f'test_{name}(0)' for name in CASES) + ';'
    start = time.monotonic()
    out, report, paths = client.check('roles', source, EXPECTED)
    elapsed = time.monotonic() - start
    print(client.name, 'clean_ms', round(1000*elapsed, 2), 'bytes', (out/'bin/program').stat().st_size, flush=True)
    symbols = ''.join(f'int64_t fn_test_{name}(int64_t);\n' for name in CASES)
    library = 'namespace scpp_scalar' if client.target == 'cpp' else 'extern "C"'
    decl = library + ' {\n' + symbols + '}\n'
    if client.target == 'cpp':
        decl += 'using namespace scpp_scalar;\n'
    entries = ','.join(f'{{"{name}",fn_test_{name}}}' for name in CASES)
    driver = out/'probe.cpp'
    driver.write_text(DRIVER.replace('DECLARATIONS', decl).replace('CASES', entries))
    objects = list((out/'bin').rglob('*.o'))
    if client.target == 'llvm':
        paths += [client.pkg/'independent.a', client.pkg/'libscpp_llvm_support.a']
    for label, flags in [('count', ['-DCOUNT','-Wl,--wrap=_Znwm']), ('time', [])]:
        run('clang++', *FLAGS, '-O2', *flags, '-Wl,--wrap=main', driver, *objects,
            '-Wl,--start-group', *dict.fromkeys(paths), '-Wl,--end-group', '-o', out/label)
    print(client.name, 'operator new: calls and requested bytes', run(out/'count').stdout, flush=True)
    samples = {name: [] for name in CASES}
    for i in range(10):
        for row in run(out/'time').stdout.splitlines():
            name, ns = row.split()
            if i:
                samples[name].append(float(ns))
    print(client.name, 'ns', json.dumps({k: statistics.median(v) for k,v in samples.items()}), flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    for client, _ in clients(work, Path(tempfile.mkdtemp(dir=work, prefix='bench-'))):
        if client.name in ('cpp-cpp', 'llvm-llvm'):
            probe(client)
