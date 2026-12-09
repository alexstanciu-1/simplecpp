"""Generate an ordinary PHS factory, then test opt-in construction with production weak::lock."""
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

here = Path(__file__).resolve().parent
repo = here.parents[4]
compiler = repo / 'compiler/tests/incremental_executable.php'

def emit(app, out):
    reply = subprocess.run(['php', compiler, app, out], input='"run"\n', text=True,
                           check=True, capture_output=True)
    return json.loads(reply.stdout)

with TemporaryDirectory() as temp:
    work = Path(temp)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    (app / 'main.phs').write_text('class Plain { public int $n; public function __construct(int $n) '
                                  '{ $this->n = $n; } } function ordinary(int $n): Plain '
                                  '{ return new Plain($n); } return 0;')
    out = work / 'plain'
    assert 'error' not in emit(app, out)
    model = app / 'model.phs'
    model.write_text('class Observer { public weak<Base> $parent; } class Base { '
                     'public function __construct(Observer $child) {} } class Derived extends Base {}')
    extended = work / 'extended'
    assert 'error' not in emit(app, extended)
    for path in ('units/app/main.cpp', 'units/support/handle_Plain.hpp', 'units/support/application_handles.hpp'):
        assert (extended / path).read_bytes() == (out / path).read_bytes(), path
    model.write_text(model.read_text().replace('Observer $child) {}', 'Observer $child) { $child->parent = weak($this); }'))
    reply = emit(app, work / 'as-written')
    assert 'error' not in reply, reply
    for defines in (['-DORDINARY_ONLY'], []):
        binary = work / 'probe'
        subprocess.run(['clang++', '-std=c++20', '-O0', '-Wall', '-Wextra', '-Werror',
                        '-fsanitize=address,undefined', '-fno-omit-frame-pointer',
                        '-ffunction-sections', '-Wl,--gc-sections', *defines,
                        '-I', extended, '-I', repo / 'runtime/generated/public',
                        here / 'constructor_weak_self.cpp', '-o', binary], check=True)
        subprocess.run([binary], check=True, env={**os.environ, "ASAN_OPTIONS": "detect_leaks=0"})
    print('Ordinary factory bytes and one allocation verified; 128 successful and 128 throwing constructions passed.')
