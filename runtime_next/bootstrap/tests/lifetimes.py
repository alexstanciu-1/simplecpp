"""Isolated lifetime checks shared by the two checkpoint runs and final acceptance."""
import os
from pathlib import Path
import re
import resource
import signal
import subprocess


def instrument(mode, gen, package):
    # Instrument the actual emitted client separately from the normal qualified build.
    # Compile the matching physical provider once per run so accesses inside
    # archive-only helpers are instrumented as well as emitted client code.
    provider = package.parent / 'sanitized-provider.o'
    flags = ['-std=c++23', '-stdlib=libc++', '-O1', '-fsanitize=address,undefined',
             '-fno-sanitize-recover=all', '-fno-omit-frame-pointer']
    if not provider.exists():
        base = Path(__file__).resolve().parents[1]
        backend = base.parents[1] / 'compiler/05_backend'
        native = backend / 'emit_llvm/native'
        objects = []
        for source in [base / (name + '.cpp') for name in
                       ('core', 'ownership', 'buffer', 'handle_elements', 'destructor')] + [native / 'inline_buffer.cpp']:
            obj = provider.with_name(source.stem + '.o')
            subprocess.run(['clang++', *flags, '-I', package, '-I', base, '-I', native,
                            '-I', backend / 'native', '-c', source, '-o', obj], check=True)
            objects.append(obj)
        subprocess.run(['ld', '-r', *objects, '-o', provider], check=True)
    scratch = gen.parent / 'sanitized'
    scratch.mkdir(exist_ok=True)
    sources = list(gen.rglob('*.cpp'))
    if mode == 'llvm':
        assert not sources
        for index, source in enumerate(gen.rglob('*.ll')):
            target = scratch / f'unit{index}.ll'
            target.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                     source.read_text(), flags=re.M))
            sources.append(target)
    assert sources
    program = scratch / 'program'
    # Ubuntu libc++abi 18's shared exception destructor calls free for a
    # std::domain_error allocation observed as operator new by ASan. Static
    # linkage keeps the interceptors paired without disabling mismatch checks.
    runtime = (['-nostdlib++', '-Wl,-Bstatic', '-lc++', '-lc++abi', '-lunwind', '-Wl,-Bdynamic']
               if os.environ.get('SCPP_TEST_STATIC_LIBCXX') == '1' else [])
    subprocess.run(['clang++', *flags, '-Wno-override-module',
                    '-I', package, '-I', gen, *sources, provider, '-Wl,--start-group', *sorted(package.glob('*.a')),
                    '-Wl,--end-group', *runtime, '-o', program], check=True)
    return program


def no_core():
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))


def verify_lifetimes(mode, work, package, app, module, save, build, check, checkpoint, sanitize):
    def fixture(name):
        return Path(__file__).with_name(name + '.phs').read_text()

    def observe(label, source, expected, error=''):
        image = check(source, expected, error, label=label)
        if sanitize:
            program = instrument(mode, work / label / 'gen', package)
            env = dict(os.environ, ASAN_OPTIONS='detect_leaks=1', UBSAN_OPTIONS='halt_on_error=1')
            result = subprocess.run([program], capture_output=True, text=True, env=env)
            assert (result.returncode, result.stdout, result.stderr) == (int(bool(error)), expected, error), result
        print(mode, label, len(image), 'bytes', 'sanitized' if sanitize else 'OK', flush=True)
        return image

    source = fixture('destructors')
    observe('destructors', source, '3214')
    throwing = source.replace('show_id(3);', 'show_id(3 / ($this->last->id - 2));')
    report = build(throwing, label='terminate')
    result = subprocess.run([report['native']['executable']], capture_output=True, preexec_fn=no_core)
    assert result.returncode == -signal.SIGABRT, result
    build(source.replace('show_id(3);', 'echo "unavailable";'), label='unavailable-body',
          reject='Unavailable in the scalar bootstrap SDK')
    source = fixture('bytes')
    observe('bytes', source, '780780')
    observe('bounds', source.replace('exercise(64, 1)', 'exercise(64, 2)'), '78078', 'buffer_index_out_of_range\n')
    build(source.replace('transferred($space)', 'missing($space)'), label='bytes', reject='missing')
    changed = source.replace('(byte)8', '(byte)9')
    assert check(changed, '790790', label='bytes') == check(changed, '790790', label='bytes-clean')
    print(mode, 'storage checkpoint OK', flush=True)
    if checkpoint == 1:
        return

    source = fixture('pending')
    observe('pending', source, '1237')
    observe('pending-error', source.replace('new Watched($observer, 2)', 'new Watched($observer, 0)'),
            '17', 'division_by_zero\n')

    # Allocate in one translation unit, retain, lock and release in the other.
    other = app / 'resource.phs'
    api = fixture('escape_api')
    other.write_text(api)
    module.update(entry='main.phs', sources=['main.phs', other.name])
    save(app / 'module.json', module)
    source = fixture('escapes')
    observe('escapes', source, '113442')
    other.write_text(api.replace('function inspect(', 'function deleted('))
    build(source, label='escapes', reject='inspect')
    other.write_text(api.replace('return $item->id;', 'return $item->id + 7;'))
    assert check(source, '813442', label='escapes') == check(source, '813442', label='escapes-clean')
    other.write_text(api)
    print(mode, 'ownership checkpoint OK', flush=True)
    if checkpoint != 2:
        observe('managed', fixture('managed'), '1342668675')
        observe('handles', fixture('handles'), '4546')
        for kind in ['shared', 'unique']:
            observe('partial-' + kind, fixture('partial').replace('shared<Partial>', kind + '<Partial>'),
                    '6', 'division_by_zero\n')
    other.unlink()
    module.pop('entry')
    module['sources'] = ['main.phs']
    save(app / 'module.json', module)
    if checkpoint != 2:
        # This client must link without the ownership factory translation unit.
        observe('nested', fixture('nested'), '78')
