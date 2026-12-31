"""Install and qualify the Runtime 2 filesystem byte roles from a fresh disposable stage."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

import deletion
import path_mutation
import realpath

here = Path(__file__).resolve().parent
repo = here.parents[2]
stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
compiler = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off')
facts = stage / 'compiler/metadata/linux-x86_64.json'
config = work / 'config.json'
config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'],
                                  cache=str(work/'cache'))))
grant = {'runtime': {'modules': ['filesystem']}}
module = dict(name='observe', sources=['main.phs'], general_api=True, dependencies=grant)
program = work / 'observe'
program.mkdir()
(program/'module.json').write_text(json.dumps(module))
shutil.copyfile(here/'main.phs', program/'main.phs')
php_alias = work / 'php-alias'
php_alias.mkdir()
(php_alias/'module.json').write_text(json.dumps(module))
shutil.copyfile(here/'php_alias.phs', php_alias/'main.phs')

put = work / 'put'
put.mkdir()
(put/'module.json').write_text(json.dumps(module))
shutil.copyfile(here/'put.phs', put/'main.phs')

put_alias = work / 'put-alias'
put_alias.mkdir()
(put_alias/'module.json').write_text(json.dumps(module))
shutil.copyfile(here/'put_alias.phs', put_alias/'main.phs')

metadata_fixtures = []
for name in ('metadata_checked', 'metadata_alias'):
    fixture = work/name
    fixture.mkdir()
    (fixture/'module.json').write_text(json.dumps(module))
    shutil.copyfile(here/(name+'.phs'), fixture/'main.phs')
    metadata_fixtures.append(fixture)


def run(command, code=0, stdout=None, error=b'', umask=-1):
    child = subprocess.run(command, cwd=stage, env=env, capture_output=True, timeout=30, umask=umask)
    assert child.returncode == code and (stdout is None or child.stdout == stdout) and child.stderr == error, (
        command, child.returncode, child.stdout[:150], child.stderr[:950])
    return child.stdout

def reject(command, diagnostic):
    child = subprocess.run(command, cwd=stage, env=env, capture_output=True, timeout=30)
    assert child.returncode == 1 and not child.stdout and diagnostic.encode() in child.stderr         and b'Fatal error' not in child.stderr, (command, child.returncode, child.stdout[:150], child.stderr[:950])
    print(child.stderr.decode().strip(), flush=True)

def launch(app, *args, **expected):
    return run([compiler, stage/'scpp', 'run', app, '--', *args], **expected)

def deny(app, diagnostic, *args):
    reject([compiler, stage/'scpp', 'run', app, '--', *args], diagnostic)

def check_source(name, source, diagnostic, *, dependencies=grant, general_api=True, suffix='phs'):
    app = work/name
    app.mkdir()
    filename = 'main.' + suffix
    (app/'module.json').write_text(json.dumps(dict(module, sources=[filename], general_api=general_api,
                                                  dependencies=dependencies)))
    (app/filename).write_text(source)
    deny(app, diagnostic)

def build(project, output, toolchain=config):
    return json.loads(run([compiler, stage/'compiler/main.php', 'build', project, facts,
                           output/'gen', output/'bin', toolchain, '--ir-llvm']))

def verify_queue(inputs, archive):
    queue = work/'queue-report'
    shutil.copytree(repo/'examples/queue-report', queue)
    deny(queue, 'Unknown function: explode')
    config_fields = work/'fields.json'
    config_fields.write_text(json.dumps(dict(json.loads(config.read_text()), runtime_sources=['collections', 'fields'])))
    development = work/'queue-development'
    reject([compiler, stage/'compiler/main.php', 'build', queue, facts,
            development/'gen', development/'bin', config_fields, '--ir-llvm'],
           'Incompatible Runtime 2 collections generation for runtime-filesystem')
    run([compiler, stage/'publish_fields.php'])
    for args, code, output in (
        ([queue/'snapshot.txt'], 0, (queue/'expected.txt').read_bytes()),
        ([], 2, b'usage: queue-report SNAPSHOT\n'),
        ([inputs/'absent'], 1, b'unable to read snapshot\n'),
        ([inputs/'empty'], 0, b'waiting 0 running 0 failed 0 invalid 0\n'),
    ):
        launch(queue, *args, code=code, stdout=output)
    generated = queue/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    links = set(map(Path, manifest['link_inputs']))
    assert archive in links and len(links) == 2, links
    [fields] = links - {archive}
    assert fields.is_relative_to(stage/'runtime_2/fields') and fields.is_file(), fields
    print('Unchanged queue-report passed all 4 original CLI cases with installed fields and filesystem', flush=True)

def verify_write(inputs, archive, row):
    expected_bytes = b'A\0B\xff' * 4000
    destination = inputs/'output'
    launch(put, destination, 'binary', stdout=b'ok:16000|done|16000')
    assert destination.read_bytes() == expected_bytes
    symlink = inputs/'output-link'
    symlink.symlink_to(destination)
    launch(put, symlink, 'empty', stdout=b'ok:0|done|0')
    assert symlink.is_symlink() and destination.read_bytes() == b''
    launch(put, destination, 'binary', stdout=b'ok:16000|done|16000')
    launch(put, destination, 'nul', stdout=b'fs_put: path contains a NUL byte|done|-37')
    assert destination.read_bytes() == expected_bytes
    for invalid in ('', inputs, inputs/'absent-parent/child'):
        launch(put, invalid, 'binary', stdout=b'fs_put: cannot open file|done|-37')
    assert not (inputs/'absent-parent').exists()

    path_literal = json.dumps(str(destination))
    check_source('put-no-module', f'fs_put({path_literal}, "");', 'Unknown function: fs_put', dependencies={})
    check_source('put-no-general', f'fs_put({path_literal}, "");', 'Unknown function: fs_put', general_api=False)
    check_source('put-private-intrinsic', f'filesystem_write_bytes({path_literal}, "");',
                 'Unknown function: filesystem_write_bytes')
    check_source('put-private-export', fr'filesystem\write_bytes({path_literal}, "");',
                 r'Unknown function: filesystem\write_bytes')
    ordered = work/'put-ordered'
    ordered.mkdir()
    (ordered/'module.json').write_text(json.dumps(module))
    (ordered/'main.phs').write_text(r'''
function payload(string &$path, int &$calls): string {
    $path .= ".changed";
    ++$calls;
    return "snapshot\0bytes";
}
''' + f'''
$path = {path_literal};
$calls = 0;
$result = fs_put($path, payload($path, $calls));
if (!is_success($result) || $path !== {path_literal} . ".changed" || $calls !== 1) {{return 1;}}
''')
    launch(ordered, stdout=b'')
    assert destination.read_bytes() == b'snapshot\0bytes'
    assert not destination.with_suffix('.changed').exists()
    for flavor in ('cpp', 'js', 'py'):
        app = work/('put-'+flavor)
        app.mkdir()
        main = f'main.{flavor}'
        (app/'module.json').write_text(json.dumps(dict(module, sources=[main], general_api=flavor != 'cpp')))
        call = f'is_success(fs_put({path_literal}, "byte"))'
        source = f'if {call}:\n    return 0\nreturn 1\n' if flavor == 'py' else f'if ({call}) {{return 0;}} return 1;'
        (app/main).write_text(source)
        launch(app, stdout=b'')
        assert destination.read_bytes() == b'byte'

    generated = put/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)] and not any(
        manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    ir = '\n'.join(path.read_text() for path in generated.glob('llvm-*.ll'))
    assert 'declare { i64, i64 } @' + row['symbol'] + '(ptr %p0, ptr %p1)' in ir
    print('Staged fs_put passed exact binary and empty output, failure provenance, and source visibility', flush=True)


def verify_php_write(inputs, archive, row):
    destination = inputs/'php-output'
    expected = b'A\0B\xff' * 4000
    launch(put_alias, destination, 'binary', stdout=b'ok:16000|done|16000')
    assert destination.read_bytes() == expected
    launch(put_alias, destination, 'nul', stdout=b'false|done|-37')
    assert destination.read_bytes() == expected
    for invalid in ('', inputs, inputs/'absent-parent/child'):
        launch(put_alias, invalid, 'binary', stdout=b'false|done|-37')
    launch(put_alias, destination, 'empty', stdout=b'ok:0|done|0')
    assert destination.read_bytes() == b''

    path = json.dumps(str(destination))
    call = f'file_put_contents({path}, "")'
    php = work/'put-alias-default'
    php.mkdir()
    (php/'module.json').write_text(json.dumps(dict(module, general_api=False)))
    (php/'main.phs').write_text(f'$value = {call}; take($count, $ok) = $value; '
                               'if (!$ok || $count !== 0 || $value === false) {return 1;}')
    launch(php, stdout=b'')

    denial = 'Unknown function: file_put_contents'
    check_source('put-alias-ambient', call+';', denial, dependencies={}, general_api=False)
    check_source('put-alias-ordinary', call+';', denial, dependencies={'runtime-filesystem': {'path': str(package)}})
    check_source('put-alias-arity', 'file_put_contents("unused");', 'Argument count mismatch')
    check_source('put-alias-private-export', fr'filesystem\write_bytes_or_false({path}, "");',
                 r'Unknown function: filesystem\write_bytes_or_false')
    for flavor in ('cpp', 'js', 'py'):
        check_source('put-alias-denied-'+flavor, call if flavor == 'py' else call+';', denial, suffix=flavor)
    assert destination.read_bytes() == b''

    generated = put_alias/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)] and not any(
        manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    ir = '\n'.join(path.read_text() for path in generated.glob('llvm-*.ll'))
    assert 'declare { %ir_false_int64, i64 } @' + row['symbol'] + '(ptr %p0, ptr %p1)' in ir
    print('Staged PHP file_put_contents passed successful zero, ordinary false and PHP-only visibility', flush=True)


def verify_predicates(inputs, archive):
    paths = inputs/'predicates'
    paths.mkdir()
    (paths/'file').touch()
    (paths/'dir').mkdir()
    (paths/'dir/child').touch()
    (paths/'sealed').mkdir()
    (paths/'sealed/child').touch()
    for name, target in (('file-link', 'file'), ('dir-link', 'dir'), ('dangling', 'missing'),
                         ('chain', 'file-link'), ('loop', 'loop')):
        (paths/name).symlink_to(target)
    os.link(paths/'file', paths/'hard-link')
    os.mkfifo(paths/'fifo')
    with open(os.fsencode(paths/'raw-') + b'\xff', 'wb'):
        pass

    # Frozen Linux preview rows in exists, regular, directory, symlink order.
    cases = [
        ('file', '1100'), ('dir', '1010'), ('file-link', '1101'), ('dir-link', '1011'),
        ('dangling', '0001'), ('missing', '0000'), ('', '0000'), ('file\0ignored', '0000'),
        ('dir/', '1010'), ('dir-link/', '1010'), ('file-link/', '0000'), ('dangling/', '0000'),
        ('chain', '1101'), ('loop', '0001'), ('dir-link/child', '1100'), ('hard-link', '1100'),
        ('fifo', '1000'), ('/dev/null', '1000'), ('file/child', '0000'), ('sealed', '1010'),
        ('sealed/child', '0000'), (None, '1100'),
    ]
    php_names = ('file_exists', 'is_file', 'is_dir', 'is_link')
    general_names = ('fs_exists', 'fs_is_file', 'fs_is_dir', 'fs_is_link')
    def path_expression(name):
        prefix = str(paths) + '/'
        if name is None:
            return json.dumps(prefix + 'raw-') + ' . chr(255)'
        if not name or name.startswith('/'):
            return json.dumps(name)
        return json.dumps(prefix + name).replace('\\u0000', r'\0')

    (paths/'file').chmod(0)
    (paths/'sealed').chmod(0)
    try:
        # Privileged runners can continue through the unreadable intermediate directory.
        if os.access(paths/'sealed/child', os.F_OK):
            cases.remove(('sealed/child', '0000'))
        for label, names, use_general in (('php', php_names, False), ('general', general_names, True)):
            app = work/('predicates-'+label)
            app.mkdir()
            (app/'module.json').write_text(json.dumps(dict(module, general_api=use_general)))
            source = [
                'echo ' + ', '.join(f'({name}({path_expression(case)}) ? "1" : "0")' for name in names) + r', "\n";'
                for case, _ in cases
            ]
            (app/'main.phs').write_text('\n'.join(source))
            expected = ''.join(bits+'\n' for _, bits in cases).encode()
            launch(app, stdout=expected)
            generated = app/'.scpp/debug/compiler/generated'
            manifest = json.loads((generated/'llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(archive)] and not any(
                manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            native = app/'.scpp/debug/compiler/native/program'
            dynamic = subprocess.check_output(['readelf', '--dyn-syms', '-W', native], text=True)
            version = re.search(r'\bfstatat@GLIBC_(\d+)\.(\d+)\s', dynamic)
            assert version and tuple(map(int, version.groups())) <= (2, 33), dynamic
            assert not re.search(r'\b(?:stat|lstat|statx)@', dynamic), dynamic
    finally:
        (paths/'file').chmod(0o600)
        (paths/'sealed').chmod(0o700)

    pathname = path_expression('file')
    check_source('predicate-no-module', f'echo file_exists({pathname});', 'Unknown function: file_exists', dependencies={})
    check_source('predicate-no-general', f'echo fs_exists({pathname});', 'Unknown function: fs_exists', general_api=False)
    check_source('predicate-ordinary', f'echo file_exists({pathname});', 'Unknown function: file_exists',
                 dependencies={'runtime-filesystem': {'path': str(package)}})
    check_source('predicate-private-intrinsic', f'echo filesystem_path_exists({pathname});',
                 'Unknown function: filesystem_path_exists')
    check_source('predicate-private-export', fr'echo filesystem\exists({pathname});',
                 r'Unknown function: filesystem\exists')
    for flavor in ('cpp', 'js', 'py'):
        call = f'file_exists({pathname})'
        check_source('predicate-php-denied-'+flavor, call if flavor == 'py' else call+';',
                     'Unknown function: file_exists', suffix=flavor)
    print(f'{len(cases)} preview pathname rows matched for both general and PHP predicates, with qualified fstatat', flush=True)



def verify_platform(archive):
    for flavor in ('phs', 'cpp', 'js', 'py'):
        app = work/('platform-' + flavor)
        app.mkdir()
        entry = 'main.' + flavor
        (app/'module.json').write_text(json.dumps(dict(module, sources=[entry], general_api=flavor != 'cpp')))
        source = 'if fs_is_windows():\n    return 1\nreturn 0\n' if flavor == 'py' else 'if (fs_is_windows()) { return 1; } return 0;'
        (app/entry).write_text(source)
        launch(app, stdout=b'')
        generated = app/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        native = app/'.scpp/debug/compiler/native/program'
        dynamic = subprocess.check_output(['readelf', '-d', native], text=True)
        assert re.findall(r'\(NEEDED\).*?\[(.*?)\]', dynamic) == ['libc.so.6'], dynamic

    check_source('platform-no-module', 'fs_is_windows();', 'Unknown function: fs_is_windows', dependencies={})
    check_source('platform-no-general', 'fs_is_windows();', 'Unknown function: fs_is_windows', general_api=False)
    check_source('platform-ordinary-archive', 'fs_is_windows();', 'Unknown function: fs_is_windows',
                 dependencies={'runtime-filesystem': {'path': str(archive.parent.parent)}})
    check_source('platform-private-export', r'filesystem\is_windows();', r'Unknown function: filesystem\is_windows')
    check_source('platform-no-php-alias', 'is_windows();', 'Unknown function: is_windows')
    check_source('platform-bad-arity', 'fs_is_windows(".");', 'Argument count mismatch')
    print('Linux platform query returned false through the installed filesystem archive', flush=True)


def verify_metadata(inputs, archive):
    paths = inputs/'predicates'
    (paths/'file').write_bytes(b'A\0B')
    (paths/'empty').touch()
    with (paths/'large').open('wb') as sparse:
        sparse.truncate(5368709137)
    high = os.fsencode(paths/'raw-') + b'\xff'
    with open(high, 'wb') as raw:
        raw.write(b'raw!')
    for path, ns in ((paths/'file', -500_000_000), (paths/'empty', 999_999_999),
                     (paths/'large', 2_147_483_648_987_654_321), (paths/'dir', 321_001_000_000),
                     (paths/'file-link', 44_000_000_000), (paths/'fifo', 456_500_000_000),
                     (high, -7_000_000_001)):
        os.utime(path, ns=(ns, ns), follow_symlinks=False)

    # Frozen preview scalar outcomes. None in a result column means ordinary failure.
    cases = [
        ('file', 3, -1), ('empty', 0, 0), ('large', 5368709137, 2147483648),
        ('file-link', 3, -1), ('hard-link', 3, -1), ('dir', None, 321),
        ('dir-link', None, 321), ('dir-link/', None, 321), ('fifo', None, 456),
        (None, 4, -8),
    ] + [(path, None, None) for path in
         ('dangling', 'loop', 'missing', 'file/', 'file-link/', 'file/child', '', 'file\0ignored')]

    def path_expression(name):
        prefix = str(paths) + '/'
        if name is None:
            return json.dumps(prefix + 'raw-') + ' . chr(255)'
        if not name:
            return '""'
        return json.dumps(prefix + name).replace('\\u0000', r'\0')

    (paths/'sealed').chmod(0)
    try:
        # Privileged runners can continue through the unreadable intermediate directory.
        if not os.access(paths/'sealed/child', os.F_OK):
            cases.append(('sealed/child', None, None))
        for label, names, use_general in (('php', ('filesize', 'filemtime'), False), ('general', ('fs_size', 'fs_mtime'), True)):
            app = work/('metadata-'+label)
            app.mkdir()
            (app/'module.json').write_text(json.dumps(dict(module, general_api=use_general)))
            functions = []
            for name in names:
                probe = f'''function test_{name}(const string &$path): void {{
    $observed = {name}($path);
    $prior = -37;
'''
                if use_general:
                    probe += '''    take($prior, $error, $present) = $observed;
    if (is_success($observed) !== $present || (!$present && $prior !== -37)) { echo "invalid"; return; }
    if ($present) { if ($error) {echo "invalid"; return;} echo $prior; }
    else { if (!$error) {echo "invalid"; return;} echo $error->get_message(), "[", $error->get_file(), "]:", $error->get_line(); }
}
'''
                else:
                    probe += '''    take($prior, $present) = $observed;
    if ($present !== is_success($observed) || ($observed === false) === $present
        || (!$present && $prior !== -37)) { echo "invalid"; return; }
    if ($present) { echo $prior; } else { echo "false"; }
}
'''
                functions.append(probe)
            statements = []
            expected = []
            failures = ('fs_size: cannot determine file size[]:0', 'fs_mtime: cannot stat path[]:0') if use_general else ('false', 'false')
            for path, size, seconds in cases:
                statements.append(f'$path = {path_expression(path)};')
                statements.append(f'test_{names[0]}($path); echo "|"; test_{names[1]}($path); echo "\\n";')
                expected.append('|'.join(str(result) if result is not None else failure
                                         for result, failure in zip((size,seconds), failures))+'\n')
            (app/'main.phs').write_text('\n'.join(functions + statements))
            launch(app, stdout=''.join(expected).encode())
            generated = app/'.scpp/debug/compiler/generated'
            manifest = json.loads((generated/'llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(archive)] and not any(
                manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    finally:
        (paths/'sealed').chmod(0o700)

    pathname = path_expression('file')
    check_source('metadata-no-module', f'echo filesize({pathname});', 'Unknown function: filesize', dependencies={})
    check_source('metadata-no-general', f'echo fs_mtime({pathname});', 'Unknown function: fs_mtime', general_api=False)
    check_source('metadata-ordinary', f'echo filesize({pathname});', 'Unknown function: filesize',
                 dependencies={'runtime-filesystem': {'path': str(package)}})
    check_source('metadata-private', f'echo filesystem_path_mtime({pathname});', 'Unknown function: filesystem_path_mtime')
    check_source('metadata-private-export', fr'echo filesystem\size({pathname});', r'Unknown function: filesystem\size')
    for flavor in ('cpp', 'js', 'py'):
        call = f'filemtime({pathname})'
        check_source('metadata-php-denied-'+flavor, call if flavor == 'py' else call+';',
                     'Unknown function: filemtime', suffix=flavor)
    print(f'{len(cases)} preview pathname rows matched for general and PHP scalar metadata roles', flush=True)



def verify_file_stamp(archive):
    app = work/'file-stamp'
    app.mkdir()
    (app/'module.json').write_text(json.dumps(dict(module, sources=['main.phs', 'forward.phs'])))
    (app/'forward.phs').write_text('''
function stamp_for(const string &$path): result<file_stamp> {
    return fs_file_stamp($path);
}
''')
    (app/'main.phs').write_text(r'''
$args=cli_arguments();
$path string=$args[1];
$link string=$args[2];
$missing string=$args[3];
$nul string=$path . "\0other";
$stamp file_stamp=["mtime"=>-99,"size"=>-98];
take($stamp,$error,$ok)=stamp_for($path);
if (!$ok) { return 1; }
echo $stamp->mtime,":",$stamp->size,"|";
take($stamp,$error,$ok)=stamp_for($link);
if (!$ok) { return 2; }
echo $stamp->mtime,":",$stamp->size,"|";
take($stamp,$error,$ok)=stamp_for($missing);
if ($ok) { return 3; }
echo $error->get_message(),":",$stamp->mtime,":",$stamp->size,"|";
take($stamp,$error,$ok)=stamp_for($nul);
if ($ok) { return 4; }
echo $error->get_message(),":",$stamp->mtime,":",$stamp->size;
''')
    path, link, missing = (work/name for name in ('stamp-source', 'stamp-link', 'stamp-absent'))
    path.write_bytes(b'ab\0')
    os.utime(path, ns=(-5_000_000_000, -4_000_000_000))
    link.symlink_to(path.name)
    expected = b'-4:3|-4:3|fs_file_stamp: cannot stat path:-4:3|fs_file_stamp: cannot stat path:-4:3'
    for profile, flags in (('debug', []), ('release', ['--release'])):
        run([compiler, stage/'scpp', 'run', *flags, app, '--', path, link, missing], stdout=expected)
        manifest = json.loads((app/f'.scpp/{profile}/compiler/generated/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    check_source('stamp-no-general', 'fs_file_stamp("no path");', 'Unknown function: fs_file_stamp', general_api=False)
    check_source('stamp-no-grant', '$stamp file_stamp;', 'Unknown or unsupported type: file_stamp', dependencies={})
    check_source('stamp-private-stat', '$mtime=0; $size=0; $regular=0; filesystem_path_stat_words("",$mtime,$size,$regular);',
                 'Unknown function: filesystem_path_stat_words')
    print('Installed nominal file_stamp passed across units in debug and release', flush=True)


catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/filesystem'
original_catalog = catalog.read_bytes()
assert not package.exists() and 'filesystem' not in json.loads(original_catalog)['modules']
deny(program, 'Unknown submodule: runtime::filesystem')

# Even a source library with the installation's name has no private read authority.
spoof = work/'unprivileged-library'
spoof.mkdir()
publisher = stage/'filesystem'
spoof_module = json.loads((publisher/'module.json').read_text())
spoof_module['sources'] = ['read.phs']
(spoof/'module.json').write_text(json.dumps(spoof_module))
shutil.copyfile(publisher/'read.phs', spoof/'read.phs')
reject([compiler, stage/'compiler/main.php', 'build', spoof, facts, work/'spoof-gen', work/'spoof-bin',
        config, '--ir-llvm'], 'Unknown function: filesystem_read_bytes')

def verify_installed():
    # Also verify the actual libc profile of the Linux host runner without linking C.
    run(['clang', '-target', 'x86_64-pc-linux-gnu', '-std=c17', '-fsyntax-only', here/'stdio_abi.c'])
    publisher = [compiler, stage/'publish_filesystem.php']
    saved_catalog = catalog.with_suffix('.saved.json')
    catalog.rename(saved_catalog)
    try:
        run(publisher, code=1, stdout=b'', error=b'Expected the staged Runtime 2 catalog\n')
        assert not catalog.exists()
    finally:
        saved_catalog.rename(catalog)
    generation = run(publisher).decode().strip()
    interface = package/generation/'interface.json'
    metadata = json.loads(interface.read_text())
    assert {'filesystem-read', 'authored-result-string', 'canonical-string'} <= set(metadata['services'])
    assert metadata['records']['file_stamp'] == {'storage': 'inline-readonly-words-v1', 'fields': ['mtime', 'size']}
    stamp = metadata['functions']['filesystem_stamp']
    assert (stamp['result'], stamp['abi']) == ('result<file_stamp>', 'ordinary-inline-record-v1')
    row = metadata['functions'][r'filesystem\read_bytes']
    assert row['parameters'] == [dict(name='path', mode='readonly_reference', type='string')]
    assert row['result'] == 'result<string>' and row['abi'] == 'ordinary-v2'
    php_row = metadata['functions'][r'filesystem\read_bytes_or_false']
    assert php_row['parameters'] == row['parameters']
    assert php_row['result'] == 'result_or_false<string>' and php_row['abi'] == 'ordinary-v2'
    for export, result in (('resolve_path', 'result<string>'), ('resolve_path_or_false', 'result_or_false<string>')):
        resolve = metadata['functions']['filesystem\\' + export]
        assert resolve['parameters'] == row['parameters'] and resolve['abi'] == 'ordinary-v2' and resolve['result'] == result
    assert 'filesystem-realpath' in metadata['services']
    platform = metadata['functions'][r'filesystem\is_windows']
    assert platform['parameters'] == [] and platform['result'] == 'bool' and platform['abi'] == 'ordinary-v2'
    put_row = metadata['functions'][r'filesystem\write_bytes']
    assert {'filesystem-write', 'authored-result-int'} <= set(metadata['services'])
    assert put_row['result'] == 'result<int64>' and put_row['abi'] == 'ordinary-v2'
    assert put_row['parameters'] == [*row['parameters'], dict(name='data', mode='readonly_reference', type='string')]
    put_alias_row = metadata['functions'][r'filesystem\write_bytes_or_false']
    assert put_alias_row['parameters'] == put_row['parameters']
    assert put_alias_row['result'] == 'result_or_false<int64>' and put_alias_row['abi'] == 'ordinary-v2'
    assert {'filesystem-status', 'filesystem-measure', 'filesystem-mutation'} <= set(metadata['services'])
    for name in ('rename', 'mkdir', 'rmdir', 'remove', 'unlink'):
        mutation = metadata['functions']['filesystem\\' + name]
        assert mutation['abi'] == 'ordinary-v2' and mutation['result'] == 'bool'
        expected = ['source', 'destination'] if name == 'rename' else ['path']
        assert mutation['parameters'] == [dict(name=label, mode='readonly_reference', type='string') for label in expected]
    for name in ('size', 'mtime'):
        for suffix, carrier in (('', 'result<int64>'), ('_or_false', 'result_or_false<int64>')):
            measurement = metadata['functions']['filesystem\\' + name + suffix]
            assert measurement['parameters'] == row['parameters']
            assert measurement['result'] == carrier and measurement['abi'] == 'ordinary-v2'
    for name in ('exists', 'is_file', 'is_dir', 'is_link'):
        predicate = metadata['functions']['filesystem\\' + name]
        assert predicate['parameters'] == row['parameters']
        assert predicate['result'] == 'bool' and predicate['abi'] == 'ordinary-v2'
    assert json.loads(catalog.read_bytes()).get('defaults', []) == json.loads(original_catalog).get('defaults', [])
    archive, = [interface.parent/(digest+'.a') for digest in metadata['archives']]
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    assert set(('fopen', 'fread', 'fwrite', 'ferror', 'fclose')) <= set(re.findall(r' U (\w+)', subprocess.check_output(['nm', '-u', archive], text=True)))
    provider_ir = '\n'.join(path.read_text() for path in (stage/'filesystem-build/library-llvm').glob('*.ll'))
    assert 'define internal i64 @filesystem.read(' in provider_ir and 'declare i64 @fread(ptr, i64, i64, ptr)' in provider_ir

    inputs = work/'input'
    inputs.mkdir()
    empty = inputs/'empty'
    empty.touch()
    binary = inputs/'data'
    binary.write_bytes(bytes(range(256))*66+b'edge\0')
    exact_chunks = inputs/'exact-chunks'
    exact_chunks.write_bytes(binary.read_bytes()[:16384])
    link = inputs/'link'
    link.symlink_to(binary)

    source = stage/'filesystem'
    detached = work/'detached-filesystem'
    source.rename(detached)
    try:
        check_source('ambient', 'echo fs_get("unused");', 'Unknown function: fs_get', dependencies={})
        check_source('ordinary', 'echo fs_get("unused");', 'Unknown function: fs_get',
                     dependencies={'runtime-filesystem': {'path': str(package)}})
        check_source('php-no-general', 'echo fs_get("unused");', 'Unknown function: fs_get', general_api=False)
        check_source('php-alias-ambient', 'echo file_get_contents("unused");', 'Unknown function: file_get_contents',
                     dependencies={}, general_api=False)
        check_source('php-alias-ordinary', 'echo file_get_contents("unused");', 'Unknown function: file_get_contents',
                     dependencies={'runtime-filesystem': {'path': str(package)}})
        check_source('php-alias-private-export', r'echo filesystem\read_bytes_or_false("unused");',
                     r'Unknown function: filesystem\read_bytes_or_false')
        check_source('php-alias-arity', 'echo file_get_contents("unused", true);', 'Argument count mismatch')
        check_source('internal-operation', 'echo filesystem_read_bytes("unused");', 'Unknown function: filesystem_read_bytes')
        check_source('private-export', r'echo filesystem\read_bytes("unused");', r'Unknown function: filesystem\read_bytes')
        for path in (empty, binary, link, exact_chunks):
            data = path.read_bytes()
            expected = f'ok:{len(data)}:'.encode()+data+b'|done|delivered'
            launch(program, path, stdout=expected)
            launch(php_alias, path, stdout=expected)
        launch(program, '', stdout=b'error:keep:fs_get: cannot open file|done|keep')
        launch(program, inputs/'absent', stdout=b'error:keep:fs_get: cannot open file|done|keep')
        launch(program, inputs, stdout=b'error:keep:fs_get: cannot read file|done|keep')
        launch(program, binary, 'nul', stdout=b'error:keep:fs_get: path contains a NUL byte|done|keep')
        for args in (('',), (inputs/'absent',), (inputs,), (binary, 'nul')):
            launch(php_alias, *args, stdout=b'false|done|keep')
        print('8 launcher observations for each filesystem read role passed', flush=True)

        path_literal = json.dumps(str(empty))
        php_default = work/'php-default'
        php_default.mkdir()
        (php_default/'module.json').write_text(json.dumps(dict(module, general_api=False)))
        (php_default/'main.phs').write_text(f'$value = file_get_contents({path_literal}); '
                                            'if (!is_success($value)) {return 1;} echo $value;')
        launch(php_default, stdout=b'')
        for flavor in ('cpp', 'js', 'py'):
            app = work/('flavor-'+flavor)
            app.mkdir()
            main = f'main.{flavor}'
            (app/'module.json').write_text(json.dumps(dict(module, sources=[main], general_api=flavor != 'cpp')))
            call = f'is_success(fs_get({path_literal}))'
            flavor_source = (f'if {call}:\n    return 0\nreturn 1\n' if flavor == 'py'
                      else f'if ({call}) {{return 0;}} return 1;')
            (app/main).write_text(flavor_source)
            launch(app, stdout=b'')
            check_source('alias-denied-'+flavor, f'file_get_contents({path_literal});' if flavor != 'py'
                         else f'file_get_contents({path_literal})', 'Unknown function: file_get_contents', suffix=flavor)
        print('General read passed all admitted flavors; file_get_contents is PHP-only', flush=True)

        verify_write(inputs, archive, put_row)
        verify_php_write(inputs, archive, put_alias_row)
        verify_predicates(inputs, archive)
        verify_metadata(inputs, archive)
        verify_file_stamp(archive)
        verify_platform(archive)
        path_mutation.verify(work, module, archive, launch, check_source)
        path_mutation.verify_touch(work, module, archive, launch)
        path_mutation.verify_copy(work, module, archive, launch)
        deletion.verify(work, module, archive, launch, check_source)
        realpath.verify(work, module, archive, launch, check_source, '--sanitize' in sys.argv[2:])
        for fixture in metadata_fixtures:
            launch(fixture, empty, 'size', stdout=b'ok:0|done|0')

        generated = program/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        php_generated = php_alias/'.scpp/debug/compiler/generated'
        php_manifest = json.loads((php_generated/'llvm-manifest.json').read_text())
        assert php_manifest['link_inputs'] == [str(archive)] and not any(
            php_manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        php_ir = '\n'.join(path.read_text() for path in php_generated.glob('llvm-*.ll'))
        assert 'declare i64 @' + php_row['symbol'] + '(ptr %out, ptr %p0)' in php_ir
        executable = program/'.scpp/debug/compiler/native/program'
        needed = re.findall(r'\(NEEDED\).*?\[(.*?)\]', subprocess.check_output(['readelf', '-d', executable], text=True))
        assert needed == ['libc.so.6'], needed

        archive_bytes = archive.read_bytes()
        try:
            archive.unlink()
            deny(program, 'Missing or stale archive for runtime-filesystem', binary)
            deny(work/'realpath', 'Missing or stale archive for runtime-filesystem', binary)
            check_source('predicate-archive-recovery', 'echo file_exists("");',
                         'Missing or stale archive for runtime-filesystem', general_api=False)
            archive.write_bytes(archive_bytes[:-1]+bytes([archive_bytes[-1]^1]))
            deny(program, 'Missing or stale archive for runtime-filesystem', binary)
            deny(php_alias, 'Missing or stale archive for runtime-filesystem', binary)
            deny(work/'realpath', 'Missing or stale archive for runtime-filesystem', binary)
            deny(put, 'Missing or stale archive for runtime-filesystem', inputs/'output', 'binary')
            assert (inputs/'output').read_bytes() == b'byte'
            deny(put_alias, 'Missing or stale archive for runtime-filesystem', inputs/'php-output', 'binary')
            assert (inputs/'php-output').read_bytes() == b''
        finally:
            archive.write_bytes(archive_bytes)
        launch(program, empty, stdout=b'ok:0:|done|delivered')
        launch(php_alias, empty, stdout=b'ok:0:|done|delivered')
        launch(work/'realpath', empty, stdout=realpath.success(empty))
        launch(put, inputs/'output', 'empty', stdout=b'ok:0|done|0')
        assert (inputs/'output').read_bytes() == b''
        launch(put_alias, inputs/'php-output', 'empty', stdout=b'ok:0|done|0')
        launch(work/'predicate-archive-recovery', stdout=b'false')

        invalid = work/'wrong-result'
        shutil.copytree(detached, invalid)
        manifest_path = invalid/'module.json'
        malformed = json.loads(manifest_path.read_text())
        malformed['sources'] = ['lexical.phs', 'read.phs']
        manifest_path.write_text(json.dumps(malformed))
        (invalid/'read.phs').write_text('namespace filesystem; export function read_bytes(const string &$path): string {return "";}')
        wrong = work/'wrong-package'
        build(invalid, wrong)
        installed = work/'installed-filesystem'
        package.rename(installed)
        try:
            shutil.copytree(wrong/'bin', package)
            deny(program, 'Incompatible Runtime 2 filesystem read export', empty)
            for name, result, abi, operation in (
                (r'filesystem\is_dir', 'int64', 'managed-v1', 'predicate'),
                (r'filesystem\mtime_or_false', 'result<int64>', 'ordinary-v2', 'metadata'),
                (r'filesystem\mkdir', 'int64', 'managed-v1', 'path mutation'),
                (r'filesystem\unlink', 'int64', 'managed-v1', 'path mutation'),
                (r'filesystem\resolve_path_or_false', 'result<string>', 'ordinary-v2', 'canonical path'),
                (r'filesystem\is_windows', 'result<int64>', 'ordinary-v2', 'platform'),
            ):
                shutil.rmtree(package)
                malformed = json.loads((installed/generation/'interface.json').read_text())
                malformed['functions'][name].update(result=result, abi=abi)
                modified = json.dumps(malformed).encode()
                pin = hashlib.sha256(modified).hexdigest()
                wrong_generation = package/pin
                wrong_generation.mkdir(parents=True)
                (wrong_generation/'interface.json').write_bytes(modified)
                shutil.copyfile(installed/generation/archive.name, wrong_generation/archive.name)
                (package/'module.json').write_text(json.dumps(dict(name='runtime-filesystem', kind='archive', publication=pin)))
                deny(work/'predicate-archive-recovery', f'Incompatible Runtime 2 filesystem {operation} export')
            shutil.rmtree(package)
            malformed = json.loads((installed/generation/'interface.json').read_text())
            malformed['records']['file_stamp']['fields'].reverse()
            modified = json.dumps(malformed).encode()
            pin = hashlib.sha256(modified).hexdigest()
            wrong_generation = package/pin
            wrong_generation.mkdir(parents=True)
            (wrong_generation/'interface.json').write_bytes(modified)
            shutil.copyfile(installed/generation/archive.name, wrong_generation/archive.name)
            (package/'module.json').write_text(json.dumps(dict(name='runtime-filesystem', kind='archive', publication=pin)))
            deny(work/'file-stamp', 'Incompatible Runtime 2 filesystem lexical exports')
        finally:
            if package.exists():
                shutil.rmtree(package)
            installed.rename(package)
        launch(program, empty, stdout=b'ok:0:|done|delivered')
        launch(work/'predicate-archive-recovery', stdout=b'false')
        verify_queue(inputs, archive)
        if '--sanitize' in sys.argv[2:]:
            for fixture in (program, php_alias, put, put_alias, *metadata_fixtures):
                subprocess.run([sys.executable, '-B', here/'ownership.py', work, fixture.name],
                               cwd=stage, env=env, check=True, timeout=90)
    finally:
        detached.rename(source)

    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    print('Runtime 2 installed filesystem qualification passed', flush=True)


try:
    verify_installed()
finally:
    catalog.write_bytes(original_catalog)
