"""Qualify installed PHP shell_exec with fixed local commands and a traced pipe."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native-dir', type=Path)
parser.add_argument('--prior-rss', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launch = stage/'scpp'
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
catalog = stage/'runtime_2/module.json'
publisher = stage/'publish_process_peak_rss.php'


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, filename='main.phs', replacement=None, config=None, extension='phs'):
    root = work/name
    root.mkdir()
    manifest = json.loads((here/'module.json').read_bytes()) if config is None else config
    manifest = {**manifest, 'sources':['main.' + extension]}
    (root/'module.json').write_text(json.dumps(manifest))
    (root/('main.' + extension)).write_text((here/filename).read_text() if replacement is None else replacement)
    return root


def build(project, archive, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *options, project).strip()))
    generated = project/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == ([] if archive is None else [str(archive)]), manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libc.so.6'}
    symbols = run('nm', '-u', exe)
    assert not any(term in symbols for term in (b'__cxa_throw', b'__gxx_personality', b'_Z', b'getrusage', b'__isoc99_fscanf'))
    for symbol in (b'popen@', b'fread@', b'ferror@', b'pclose@'):
        assert (symbol in symbols) == (archive is not None), (exe, symbols)
    return exe


literal = app('literal shell output')
fault = app('faulted shell output', 'fault.phs')
validation = app('before shell entry', 'validation.phs')
original = json.loads(catalog.read_bytes())
assert 'process' not in original['modules']
run(launch, 'check', literal, code=1, stderr=b'Unknown submodule: runtime::process')
generation = run(php, publisher, '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == {**original, 'modules':{**original['modules'], 'process':'process'}}
package = stage/'runtime_2/process'
metadata_path = package/generation/'interface.json'
metadata = json.loads(metadata_path.read_bytes())
assert hashlib.sha256(metadata_path.read_bytes()).hexdigest() == generation
row = metadata['functions'][r'process\shell_output']
assert row['parameters'] == [{'name':'command', 'mode':'readonly_reference', 'type':'string'}]
assert (row['result'], row['abi']) == ('result_or_false<string>', 'ordinary-v2')
assert 'process-shell-pipe-v1' in metadata['services']
digest, = metadata['archives']
archive = metadata_path.with_name(digest+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
print('PHP shell_exec', generation, digest, flush=True)

expected = b'arg|literal stdout|A\0B|empty|16386'
invalid = b'|caught|finally' * 3
cases = [
    ('open', False, b'open\n'),
    ('read', False, b'open\nread:0\nerror:1\nclose:1792\n'),
    ('partial', False, b'open\nread:3\nread:0\nerror:1\nclose:1792\n'),
    ('close', False, b'open\nread:3\nread:0\nerror:0\nclose:-1\n'),
    ('ok', True, b'open\nread:3\nread:0\nerror:0\nclose:1792\n'),
]

with tempfile.TemporaryDirectory(prefix='scpp-shell-hook-') as interposer:
    hook = Path(interposer)/'pipe.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)

    def simulate(exe, validate):
        assert run(validate, extra_env={'LD_PRELOAD':str(hook), 'SCPP_SHELL_TRACE':'validation'}) == invalid
        for mode, ok, trace in cases:
            observed = run(exe, stderr=trace, extra_env={'LD_PRELOAD':str(hook), 'SCPP_SHELL_TRACE':mode})
            assert observed == (b'once|true|A\0B' if ok else b'once|false|prior'), (mode, observed)

    if args.native_dir:
        native = args.native_dir.resolve()
        assert run(native/'native-process-literal', stderr=b'inherited stderr\n') == expected
        simulate(native/'native-process-fault', native/'native-process-validation')

    authoring = stage/'process'
    detached = authoring.rename(work/'detached authoring source')
    try:
        for mode in ('debug', 'release'):
            exe, inject, check = [build(project, archive, mode) for project in (literal, fault, validation)]
            assert run(exe, stderr=b'inherited stderr\n') == expected
            simulate(inject, check)
            assert run(inject, code=1, stderr=b'open\nread:8192\nalloc:denied\nclose:1792\nallocation_failed\n',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_SHELL_TRACE':'alloc'}) == b'once|prior'

        contents = archive.read_bytes()
        try:
            archive.unlink()
            run(launch, 'build', literal, code=1, stderr=b'Missing or stale archive for runtime-process')
            archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
            run(launch, 'build', '--release', literal, code=1, stderr=b'Missing or stale archive for runtime-process')
        finally:
            archive.write_bytes(contents)
        assert run(launch, 'run', literal, stderr=b'inherited stderr\n') == expected
    finally:
        detached.rename(authoring)

catalog_stamp = catalog.read_bytes()
manifest = package/'module.json'
selected = manifest.read_bytes()
facts = stage/'compiler/metadata/process_shell.json'
verified_facts = facts.read_bytes()
try:
    facts.write_text(json.dumps(dict(json.loads(verified_facts), mode='r')))
    run(php, publisher, '--activate', code=1, stderr=b'Incompatible Runtime 2 process shell facts')
    assert manifest.read_bytes() == selected and catalog.read_bytes() == catalog_stamp
finally:
    facts.write_bytes(verified_facts)

controls = [
    ('no-selection', 'shell_exec("true");', b'Unknown function: shell_exec', {}, 'phs'),
    ('no-arguments', 'shell_exec();', b'Argument count mismatch', None, 'phs'),
    ('cpp', 'shell_exec("true");', b'Unknown function: shell_exec', None, 'cpp'),
    ('private-host', 'process_pipe_open("true");', b'Unknown function: process_pipe_open', None, 'phs'),
    ('private-export', r'process\shell_output("true");', rb'Unknown function: process\shell_output', None, 'phs'),
]
for name, text, failure, config, extension in controls:
    run(launch, 'check', app(name, replacement=text, config=config, extension=extension), code=1, stderr=failure)

core = build(app('core', replacement='echo "core";', config={}), None)
assert run(core) == b'core'

relocated = work/'detached shell archive'
shutil.copytree(package, relocated)
ordinary = app('ordinary dependency', replacement=r'''
$command string = "printf 'A\\000B'; exit 7";
$out string = process\shell_output($command);
echo $out;
''', config={'name':'shell_detached', 'dependencies':{'runtime-process':{'path':str(relocated)}}})
assert run(build(ordinary, relocated/generation/archive.name)) == b'A\0B'

if args.prior_rss:
    prior = args.prior_rss.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    prior_meta = json.loads((prior/pin/'interface.json').read_bytes())
    assert len(prior_meta['functions']) == 4 and r'process\shell_output' not in prior_meta['functions']
    shutil.copytree(prior/pin, package/pin)
    rss = app('prior process RSS roles', replacement='echo memory_get_usage() > 0, "|", memory_get_peak_usage() > 0;')
    try:
        manifest.write_bytes(old)
        assert run(launch, 'run', rss) == b'true|true'
        run(launch, 'check', literal, code=1, stderr=b'Unknown function: shell_exec')
    finally:
        manifest.write_bytes(selected)

assert run(launch, 'run', literal, stderr=b'inherited stderr\n') == expected
print('PHP shell output, preview status, failed destination, detached archive and pipe cleanup verified')
