"""Verify same-type local, argument, strong and weak return paths and failed construction.

Run python3 -B compiler/tests/compiler_capabilities/rt2b/boundaries.py [--sanitize].
"""
import argparse
from pathlib import Path
import re
import tempfile

from check import HERE, ROOT, run


def verify(mode, work, args):
    cpp = mode == 'cpp'
    source = work / ('main.cpp' if cpp else 'main.ll')
    run(args.php, 'compiler/tools/lowered_ir.php', mode, HERE / 'boundaries/main.phs', source)
    code = source.read_text()
    exact = 'exact::fresh<r_Managed>' if cpp else '@scpp_owner_exact_construct_record('
    dynamic = 'default_record<r_Managed,' if cpp else '@scpp_owner_dynamic_record('
    for name in ('local', 'escaped', 'sent', 'weak_escape'):
        match = re.search(rf'^(?:define [^\n]*@|\S+ )fn_{name}\([^;\n]*\) [^\n]*\{{\n(.*?)^\}}', code, re.M | re.S)
        assert match, (mode, name)
        body = match[1]
        assert (body.count(exact), body.count(dynamic)) == ((1, 0) if name == 'local' else (0, 1)), (mode, name)
    flags = ['-std=c++23', '-stdlib=libc++', '-O1', '-Wno-override-module', '-I', ROOT / 'runtime/generated/public']
    if args.sanitize:
        flags.extend(['-fsanitize=address,undefined', '-fno-sanitize-recover=all'])
        if not cpp:
            source.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2', code, flags=re.M))
    libs = [args.build / 'libscpp_runtime.a']
    if not cpp:
        libs.insert(0, args.build / 'libscpp_llvm_support.a')
    run('clang++', *flags, source, *libs, '-o', work / 'app')
    trace = run(work / 'app')
    assert trace == 'D1D2D3D4rollback', (mode, trace)
    print(mode, 'verified one closed and three escaping groups, trace', trace)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--build', type=Path, default=ROOT / 'build/clang')
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--sanitize', action='store_true')
    with tempfile.TemporaryDirectory() as work:
        args = parser.parse_args()
        for mode in ('cpp', 'llvm'):
            verify(mode, Path(work), args)
