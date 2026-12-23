"""Use the compiler's composed descriptor test with both local and fallback storage."""
from run import src, root, cc, run
import re

base = 'compiler/tests/compiler_capabilities/shared_generics/lifetime.cpp'
for b in ('cpp', 'llvm'):
    for mode in ('shared', 'force', 'fixed', 'both'):
        inp = root / ('split' + b + mode) / 'split'
        flags = cc + ['-Icompiler/05_backend/native', '-fsanitize=address,undefined', '-fno-sanitize-recover=all']
        objects = []
        for part in ('leaf', 'mid'):
            path = inp / (part + ('.cpp' if b == 'cpp' else '.ll'))
            if b == 'llvm':
                text = re.sub(r'^(define [^\n]*?)( personality| \{)', r'\1 sanitize_address\2',
                              path.read_text(), flags=re.M)
                path = root / (part + '.asan.ll')
                path.write_text(text)
            obj = root / (part + '.asan.o')
            run(flags + ['-c', path, '-o', obj])
            objects.append(obj)
        for alignment, extra in [(16, 0), (16, 64), (128, 0)]:
            with open(base) as f:
                text = f.read().replace('alignas(128)', f'alignas({alignment})')
            if extra:
                text = text.replace('int serial;', f'int serial; char pad[{extra}];')
            test = root / 'lifetime.cpp'
            test.write_text(text)
            run(flags + [test, *objects, '-o', root / 'lifetime'])
            run([root / 'lifetime'])
        print(b, mode, 'passed', flush=True)
