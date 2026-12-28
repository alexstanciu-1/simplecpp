"""Install and qualify the Runtime 2 read role from a fresh disposable stage."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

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

def run(command, code=0, stdout=None, error=b''):
    child = subprocess.run(command, cwd=stage, env=env, capture_output=True, timeout=30)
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

def verify_queue(inputs):
    queue = work/'queue-report'
    shutil.copytree(repo/'examples/queue-report', queue)
    deny(queue, 'Unknown function: explode')
    config_fields = work/'fields.json'
    config_fields.write_text(json.dumps(dict(json.loads(config.read_text()), runtime_sources=['collections', 'fields'])))
    report = build(queue, work/'queue-development', config_fields)
    queue_report = Path(report['native']['executable'])
    for args, code, output in (
        ([queue/'snapshot.txt'], 0, (queue/'expected.txt').read_bytes()),
        ([], 2, b'usage: queue-report SNAPSHOT\n'),
        ([inputs/'absent'], 1, b'unable to read snapshot\n'),
        ([inputs/'empty'], 0, b'waiting 0 running 0 failed 0 invalid 0\n'),
    ):
        run([queue_report,*args], code=code, stdout=output)
    print('Unchanged queue-report passed all 4 original CLI cases with development fields', flush=True)

catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/filesystem'
original_catalog = catalog.read_bytes()
assert not package.exists() and 'filesystem' not in json.loads(original_catalog)['modules']
deny(program, 'Unknown submodule: runtime::filesystem')

# Even a source library with the installation's name has no private read authority.
spoof = work/'unprivileged-library'
shutil.copytree(stage/'filesystem', spoof)
reject([compiler, stage/'compiler/main.php', 'build', spoof, facts, work/'spoof-gen', work/'spoof-bin',
        config, '--ir-llvm'], 'Unknown function: filesystem_read_bytes')

def verify_installed():
    # Also verify the actual libc profile of the Linux host runner without linking C.
    run(['clang', '-target', 'x86_64-pc-linux-gnu', '-std=c17', '-fsyntax-only', here/'stdio_abi.c'])
    generation = run([compiler, stage/'publish_filesystem.php']).decode().strip()
    interface = package/generation/'interface.json'
    metadata = json.loads(interface.read_text())
    assert len(metadata['functions']) == 4 and {'filesystem-read', 'authored-result-string', 'canonical-string'} <= set(metadata['services'])
    row = metadata['functions'][r'filesystem\read_bytes']
    assert row['parameters'] == [dict(name='path', mode='readonly_reference', type='string')]
    assert row['result'] == 'result<string>' and row['abi'] == 'ordinary-v2'
    php_row = metadata['functions'][r'filesystem\read_bytes_or_false']
    assert php_row['parameters'] == row['parameters']
    assert php_row['result'] == 'result_or_false<string>' and php_row['abi'] == 'ordinary-v2'
    assert json.loads(catalog.read_bytes()).get('defaults', []) == json.loads(original_catalog).get('defaults', [])
    archive, = [interface.parent/(digest+'.a') for digest in metadata['archives']]
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    assert set(('fopen', 'fread', 'ferror', 'fclose')) <= set(re.findall(r' U (\w+)', subprocess.check_output(['nm', '-u', archive], text=True)))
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
            archive.write_bytes(archive_bytes[:-1]+bytes([archive_bytes[-1]^1]))
            deny(program, 'Missing or stale archive for runtime-filesystem', binary)
            deny(php_alias, 'Missing or stale archive for runtime-filesystem', binary)
        finally:
            archive.write_bytes(archive_bytes)
        launch(program, empty, stdout=b'ok:0:|done|delivered')
        launch(php_alias, empty, stdout=b'ok:0:|done|delivered')

        invalid = work/'wrong-result'
        shutil.copytree(detached, invalid)
        (invalid/'read.phs').write_text('namespace filesystem; export function read_bytes(const string &$path): string {return "";}')
        wrong = work/'wrong-package'
        build(invalid, wrong)
        installed = work/'installed-filesystem'
        package.rename(installed)
        try:
            shutil.copytree(wrong/'bin', package)
            deny(program, 'Incompatible Runtime 2 filesystem read export', empty)
        finally:
            if package.exists():
                shutil.rmtree(package)
            installed.rename(package)
        launch(program, empty, stdout=b'ok:0:|done|delivered')
        verify_queue(inputs)
        if '--sanitize' in sys.argv[2:]:
            for fixture in (program, php_alias):
                subprocess.run([sys.executable, '-B', here/'ownership.py', work, fixture.name],
                               cwd=stage, env=env, check=True, timeout=90)
    finally:
        detached.rename(source)

    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    print('Runtime 2 installed general and PHP filesystem reads passed', flush=True)


try:
    verify_installed()
finally:
    catalog.write_bytes(original_catalog)
