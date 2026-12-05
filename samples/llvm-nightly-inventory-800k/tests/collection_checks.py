"""Exercise collection copy, checked updates, live traversal and cleanup on loop exits."""
import argparse
import hashlib
import os
import shutil
import sys
from pathlib import Path
import re
import subprocess
import tempfile
from scenario import archive, build, repo, sample

sys.path.insert(0, str(repo/'compiler/tools/llvm'))
from native_build import build as build_native

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++')
parser.add_argument('--sanitize', action='store_true')
args = parser.parse_args()
env = dict(os.environ, ASAN_OPTIONS="detect_leaks=1", UBSAN_OPTIONS="halt_on_error=1")

with tempfile.TemporaryDirectory() as work:
    work = Path(work)
    app = work/'app'
    shutil.copytree(sample/'tests/collections', app)
    inputs = [archive]
    flags = []
    link_flags = []
    if args.sanitize:
        flags = ['-fsanitize=address,undefined', '-fno-omit-frame-pointer']
        link_flags = [*flags, '-static-libstdc++']
        names = ['llvm_fresh', 'llvm_fresh_elements'] if os.environ.get('SCPP_LLVM_BACKEND') == 'fresh' else ['llvm_record']
        for name in names:
            bridge = work/(name+'.o')
            subprocess.run([args.clang, '-std=c++23', '-stdlib=libc++', '-O1', '-g', *flags,
                            '-I', repo/'runtime/generated/public', '-c', repo/'runtime/src/output'/(name+'.cpp'),
                            '-o', bridge], check=True)
            inputs.insert(0, bridge)
    for backend in ('cpp', 'llvm'):
        exe = build(app, work/backend, backend, args.php, args.clang)
        if backend == 'llvm' and args.sanitize:
            exe = build_native(work/'llvm/generated', work/'instrumented', inputs, clang=args.clang,
                               flags=flags, link_flags=link_flags)['executable']
        run = subprocess.run([exe], capture_output=True, env=env)
        assert (run.returncode, run.stdout, run.stderr) == (0, b'firstA\0B/firstA\0B', b''), run
    gen = work/'llvm/generated'
    unit = 'calendar-collections/operations.phs'
    ir = gen/(hashlib.sha256(unit.encode()).hexdigest()+'.ll')
    symbol, = re.findall(r'define i64 @(\w+' + 'func:increment_missing'.encode().hex() + r'(?:_r)?)\(', ir.read_text())
    harness = work/'checked.cpp'
    harness.write_text(f'''#include <scpp/hashes.hpp>
#include <stdexcept>
#include <string_view>
extern "C" long {symbol}(scpp::hash_int64_int64*);
int main() {{
    scpp::hash_int64_int64 stock;
    stock.set(scpp::int64(3), scpp::int64(7));
    try {{ {symbol}(&stock); }}
    catch (const std::out_of_range& error) {{
        return !(std::string_view(error.what()) == "hash_missing_key"
                 && stock.size() == 1 && stock.at(scpp::int64(3)) == 7 && !stock.has(scpp::int64(99)));
    }}
    return 2;
}}
''')
    exe = work/'checked'
    subprocess.run([args.clang,'-w','-std=c++23','-stdlib=libc++','-I',repo/'runtime/generated/public',
                    *flags,harness,ir,*inputs,*link_flags,'-o',exe],check=True)
    subprocess.run([exe], check=True, env=env)
    print('Both backends passed copy, single evaluation and traversal. Failed LLVM update preserved stock.')
