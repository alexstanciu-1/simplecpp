"""Frozen preview outcomes and checked ownership for canonical path exports."""

import json
import os
from pathlib import Path
import re
import subprocess


SOURCE = r'''
function once(int &$calls, const string &$path): string {
    $calls += 1;
    return $path;
}
$args = cli_arguments();
$path = $args[1];
if (count($args) > 2) { $path = $path . chr(0) . "ignored"; }
$text string = "prior";
$calls = 0;
try {
    take($text, @ERROR@$ok) = @NAME@(once($calls, $path));
    if ($ok) { echo "ok|", $text; }
    else { @FAILURE@ }
} catch (Exception $failure) {
    echo "caught";
} finally {
    echo "|finally:", $text, "|", $calls;
}
'''


def verify(work, module, archive, launch, check_source, sanitize):
    files = work/'canonical-paths'
    files.mkdir()
    regular = files/'file'
    regular.touch()
    directory = files/'dir'
    directory.mkdir()
    (directory/'child').touch()
    for link, target in [('link', 'file'), ('chain', 'link'), ('dir-link', 'dir'),
                         ('dangling', 'missing'), ('loop', 'loop')]:
        (files/link).symlink_to(target)
    sealed = files/'sealed'
    sealed.mkdir()
    (sealed/'child').touch()
    unreadable = files/'unreadable'
    unreadable.touch()
    unreadable.chmod(0)
    fifo = files/'fifo'
    os.mkfifo(fifo)
    raw_name = b'raw-\xff'
    raw = os.fsencode(files) + b'/' + raw_name
    with open(raw, 'wb'):
        pass
    # Paths and normal failure channels were measured on the installed preview.
    cases = [(['file'], regular), ([regular], regular), ([''], files), (['.'], files),
             (['dir/..'], files), (['..'], work), (['dir'], directory), (['dir/'], directory),
             (['link'], regular), (['chain'], regular), (['dir-link/'], directory),
             (['dir-link/child'], directory/'child'), (['dir-link/../file'], regular),
             (['dangling'], None), (['loop'], None), (['missing'], None), (['missing/..'], None),
             (['file/'], None), (['file/..'], None), (['link/'], None), (['file', 'nul'], None),
             (['x'*256], None), (['fifo'], fifo), (['unreadable'], unreadable),
             ([raw_name], raw), (['//'], '/'), (['sealed/child'], None)]
    sealed.chmod(0)
    if os.access(sealed, os.X_OK):
        cases.pop()
    try:
        for general, name in [(True, 'fs_realpath'), (False, 'realpath')]:
            app = work/name
            app.mkdir()
            (app/'module.json').write_text(json.dumps(module))
            failure = ('echo $error->get_message(), "[", $error->get_file(), "]:", $error->get_line();'
                       if general else 'echo "false";')
            failed = (b'fs_realpath: cannot resolve path[]:0' if general else b'false') + b'|finally:prior|1'
            source = SOURCE.replace('@NAME@', name).replace('@ERROR@', '$error, ' if general else '')
            (app/'main.phs').write_text(source.replace('@FAILURE@', failure))
            launch(app, regular, stdout=success(regular))
            generated = app/'.scpp/debug/compiler/generated'
            manifest = json.loads((generated/'llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(archive)] and not any(
                manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            native = app/'.scpp/debug/compiler/native/program'
            symbols = subprocess.check_output(['readelf', '--dyn-syms', '-W', native], text=True)
            assert ' realpath@GLIBC_2.3 ' in symbols
            for args, result in cases:
                observed = subprocess.run([native, *args], cwd=files, capture_output=True, timeout=5)
                expected = failed if result is None else success(result)
                assert (observed.returncode, observed.stdout, observed.stderr) == (0, expected, b''), (name, args, observed)
            if sanitize:
                verify_faults(work, generated, name, regular, failed)
    finally:
        sealed.chmod(0o700)
        unreadable.chmod(0o600)

    alias = work/'realpath-no-general-positive'
    alias.mkdir()
    (alias/'module.json').write_text(json.dumps(dict(module, general_api=False)))
    literal = json.dumps(str(regular))
    (alias/'main.phs').write_text(f'''
$value = realpath({literal});
$text string;
take($text, $ok) = $value;
if (!$ok) {{return 1;}}
echo $text;
''')
    launch(alias, stdout=os.fsencode(regular))
    for name in ('fs_realpath', 'realpath'):
        check_source(name+'-no-grant', f'{name}(".");', f'Unknown function: {name}', dependencies={})
        for count, args in [(0, ''), (2, '".", "."')]:
            check_source(f'{name}-arity-{count}', f'{name}({args});', 'Argument count mismatch')
    check_source('realpath-no-general', 'fs_realpath(".");', 'Unknown function: fs_realpath', general_api=False)
    check_source('realpath-ordinary', 'realpath(".");', 'Unknown function: realpath',
                 dependencies={'runtime-filesystem': {'path': str(archive.parent.parent)}})
    check_source('realpath-private', 'filesystem_resolve_path(".");', 'Unknown function: filesystem_resolve_path')
    check_source('realpath-private-export', r'filesystem\resolve_path(".");', r'Unknown function: filesystem\resolve_path')
    for flavor in ('cpp', 'js', 'py'):
        general = work/f'fs-realpath-{flavor}'
        general.mkdir()
        entry = 'main.' + flavor
        (general/'module.json').write_text(json.dumps(dict(module, sources=[entry], general_api=flavor != 'cpp')))
        checked = f'is_success(fs_realpath({literal}))'
        source = f'if {checked}:\n    return 0\nreturn 1\n' if flavor == 'py' else f'if ({checked}) {{return 0;}} return 1;'
        (general/entry).write_text(source)
        launch(general, stdout=b'')
        call = 'realpath(".")' + ('' if flavor == 'py' else ';')
        check_source('realpath-php-only-'+flavor, call, 'Unknown function: realpath', suffix=flavor)
    print(f'{len(cases)} preview canonical paths matched for both installed result protocols', flush=True)


def success(path):
    value = os.fsencode(path)
    return b'ok|' + value + b'|finally:' + value + b'|1'


def verify_faults(work, generated, name, regular, failed):
    folder = work/(name+'-instrumented')
    folder.mkdir()
    flags = ['-O1', '-Wno-override-module', '-fsanitize=address,undefined', '-fno-omit-frame-pointer']
    provider = sorted(Path('filesystem-build/library-llvm').glob('*.ll'))
    app = sorted(generated.glob('llvm-*.ll'))
    units = []
    for index, file in enumerate(provider + app):
        ir = folder/f'{index}.ll'
        text = file.read_text()
        text, count = re.subn(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', r'\1 sanitize_address {', text, flags=re.M)
        assert count == len(re.findall(r'^define ', text, re.M)), file
        ir.write_text(text)
        units.append(ir)
    executable = folder/'program'
    probe = Path(__file__).with_name('realpath_fault.c')
    subprocess.run(['clang', *flags, *units, probe, '-Wl,--wrap=realpath,--wrap=malloc,--wrap=free', '-o', executable],
                   check=True, timeout=30)
    for mode, code, output, error in (
        ('success', 0, success(regular), b'raw path freed\n'),
        ('enomem', 0, failed, b''),
        ('eacces', 0, failed, b''),
        ('copy', 1, b'|finally:prior|1', b'raw path freed\nallocation_failed\n'),
        ('nul', 0, failed, b''),
    ):
        env = dict(os.environ, R2_REALPATH_FAULT=mode, ASAN_OPTIONS='halt_on_error=1:detect_leaks=1',
                   UBSAN_OPTIONS='halt_on_error=1')
        args = [regular, 'nul'] if mode == 'nul' else [regular]
        observed = subprocess.run([executable, *args], env=env, capture_output=True, timeout=5)
        assert (observed.returncode, observed.stdout, observed.stderr) == (code, output, error), (name, mode, observed)
    print(name, 'host NULL, guarded copy, finally and exactly-once free passed with sanitizers', flush=True)
