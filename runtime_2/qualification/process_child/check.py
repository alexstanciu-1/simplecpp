"""Qualify installed managed children against fixed, local native-preview fixtures."""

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
parser.add_argument('--prior-shell', type=Path)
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


def app(name, filename='main.phs', replacement=None, config=None):
    root = work/name
    root.mkdir()
    manifest = json.loads((here/'module.json').read_bytes()) if config is None else config
    (root/'module.json').write_text(json.dumps({**manifest, 'sources':['main.phs']}))
    (root/'main.phs').write_text((here/filename).read_text() if replacement is None else replacement)
    return root


def build(project, archive, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *options, project).strip()))
    generated = project/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libc.so.6'}
    assert not any(term in run('nm', '-u', exe) for term in (b'__cxa_throw', b'__gxx_personality', b'_Z', b'popen@'))
    ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
    if project == lifecycle:
        shape = '%r_process_output = type { [3 x i64], [3 x i64], i64, i64, i64, i64 }'
        assert shape in ir, ir[:1000]
        assert re.search(r'%ir_result_record_\w+ = type \{ i64, %r_process_output, ptr \}', ir)
    return exe


lifecycle = app('installed lifecycle')
fault = app('installed fault controls', 'fault.phs')
original = json.loads(catalog.read_bytes())
assert 'process' not in original['modules']
run(launch, 'check', lifecycle, code=1, stderr=b'Unknown submodule: runtime::process')
generation = run(php, publisher, '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == {**original, 'modules':{**original['modules'], 'process':'process'}}
package = stage/'runtime_2/process'
metadata_path = package/generation/'interface.json'
metadata = json.loads(metadata_path.read_bytes())
assert hashlib.sha256(metadata_path.read_bytes()).hexdigest() == generation
records = {
    'process_handle':{'storage':'nullable-shared-owner-v3'},
    'process_output':{'storage':'inline-readonly-managed-v1', 'fields':[
        ['stdout_text','string'], ['stderr_text','string'], ['exit_code','int64'], ['signal','int64'],
        ['timed_out','bool_t'], ['stopped','bool_t'],
    ]},
}
if 'process-channel-posix-v1' in metadata['services']:
    records = {'process_channel':{'storage':'nullable-shared-owner-v3'}} | records
if 'process-fragment-posix-v1' in metadata['services']:
    assert metadata['records']['fragment_session'] == {'storage':'nullable-shared-owner-v3'}
    records = {key:metadata['records'][key] for key in ('fragment_session', 'function_fragment')} | records
assert metadata['records'] == records
assert metadata['functions']['managed_child_result']['result'] == 'result<process_output>'
assert metadata['functions']['managed_child_start_at']['abi'] == 'ordinary-opaque-record-v1'
assert re.fullmatch('[a-f0-9]{64}', metadata['requires']['collections'])
assert 'process-child-posix-v1' in metadata['services']
digest, = metadata['archives']
archive = metadata_path.with_name(digest+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
print('managed children', generation, digest, metadata['requires']['collections'], flush=True)
fixture = work/'child fixture'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', here/'fixture.c', '-o', fixture)

expected = b'process_start/exec: No such file or directory|127|snapshot|timeout|stop'
cases = [
    ('fork', b'process_start/fork: Resource temporarily unavailable', '3 files 1 pipes 1 forks 0 reaped 0 signals 0 preads 5/5 descriptors'),
    ('tempfile', b'process_start/tempfile: No space left on device', '3 files 0 pipes 0 forks 0 reaped 0 signals 0 preads 2/2 descriptors'),
    ('invalid', b'process_start: absolute executable/cwd paths without NUL and a nonnegative timeout are required|process_start: argument contains NUL',
     '0 files 0 pipes 0 forks 0 reaped 0 signals 0 preads 0/0 descriptors'),
    ('sigchld', b'process_start: requires default SIGCHLD disposition and exclusive ownership of child waits',
     '0 files 0 pipes 0 forks 0 reaped 0 signals 0 preads 0/0 descriptors'),
    ('lost', b'process_poll/waitid: No child processes|lost|closed', '3 files 1 pipes 1 forks 1 reaped 0 signals 0 preads 5/5 descriptors'),
    ('retire', b'retired', '3 files 1 pipes 1 forks 1 reaped 1 signals 0 preads 5/5 descriptors'),
    ('close-wait', b'process_close: Input/output error|signal|closed',
     '3 files 1 pipes 1 forks 1 reaped 2 signals 0 preads 5/5 descriptors'),
    ('read', b'process_result/read: Input/output error|prior', '6 files 2 pipes 2 forks 2 reaped 2 signals 4 preads 10/10 descriptors'),
]
with tempfile.TemporaryDirectory(prefix='scpp-child-hook-') as interposer:
    hook = Path(interposer)/'child.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)

    def simulate(exe):
        for mode, output, trace in cases:
            assert run(exe, mode, fixture, work, stderr=(trace+'\n').encode(), extra_env={
                'LD_PRELOAD':str(hook), 'SCPP_CHILD_TEST':mode, 'SCPP_CHILD_TEST_EXE':str(exe.resolve()),
            }) == output, mode

    if args.native_dir:
        native = args.native_dir.resolve()
        assert run(native/'native-child-main', fixture, work) == expected
        simulate(native/'native-child-fault')

    # The same diagnostic as a failed pread, but no native code was supplied.
    cases.append(('short-read', b'process_result/read: Input/output error|prior',
                  '6 files 2 pipes 2 forks 2 reaped 2 signals 4 preads 10/10 descriptors'))
    sources = stage/'process'
    detached = sources.rename(work/'detached authoring source')
    try:
        for mode in ('debug', 'release'):
            assert run(build(lifecycle, archive, mode), fixture, work) == expected
            simulate(build(fault, archive, mode))
    finally:
        detached.rename(sources)

manifest = package/'module.json'
selected = manifest.read_bytes()


def reject(mutate, reason):
    altered = json.loads(metadata_path.read_bytes())
    mutate(altered)
    bytes_ = json.dumps(altered).encode()
    pin = hashlib.sha256(bytes_).hexdigest()
    directory = package/pin
    directory.mkdir()
    (directory/'interface.json').write_bytes(bytes_)
    shutil.copyfile(archive, directory/archive.name)
    manifest.write_text(json.dumps({**json.loads(selected), 'publication':pin}))
    try:
        run(launch, 'check', lifecycle, code=1, stderr=reason)
    finally:
        manifest.write_bytes(selected)


reject(lambda data: data['records']['process_output']['fields'][4].__setitem__(1, 'int64'),
       b'Invalid Runtime 2 inline record interface: process_output')
reject(lambda data: data['records']['process_output']['fields'].reverse(), b'Invalid Runtime 2 inline record interface: process_output')
reject(lambda data: data['requires'].update(collections='0'*64), b'Incompatible Runtime 2 collections generation')

for name, text, failure in (
    ('private-host', 'process_child_signal(1);', b'Unknown function: process_child_signal'),
    ('readonly', '$args vector<string> = []; $h process_handle=process_start("/bin/true",$args,"",0);'
        ' $r process_output=process_result($h); $r->stopped=true;', b'readonly'),
):
    run(launch, 'check', app(name, replacement=text), code=1, stderr=failure)
run(launch, 'check', app('general api required', replacement='process_wait();', config={
    'name':'child_php_default', 'dependencies':{'runtime':{'modules':['process']}},
}), code=1, stderr=b'Unknown function: process_wait')

relocated = work/'detached process archive'
shutil.copytree(package, relocated)
program = (here/'main.phs').read_text()
program = program.replace('process_start($exe, $literal, $input, 0, $cwd)',
                          'managed_child_start_at($exe, $literal, $input, 0, $cwd)')
# Ordinary readonly parameters borrow stable locals. The installed aliases
# additionally allow temporary string operands.
program = program.replace('$missing string = $cwd . "/missing-program";', '$missing string = $cwd . "/missing-program";\n$empty string = "";')
program = program.replace('process_start($missing, $literal, "", 0)', 'managed_child_start($missing, $literal, $empty, 0)')
program = program.replace('$sleep vector<string> = ["10"];', '$sleep vector<string> = ["10"];\n$executable string = "/bin/sleep";')
program = program.replace('process_start("/bin/sleep", $sleep, "",', 'managed_child_start($executable, $sleep, $empty,')
for name in ('poll', 'wait', 'stop', 'result', 'close'):
    program = program.replace(f'process_{name}(', f'managed_child_{name}(')
ordinary = app('detached process client', replacement=program, config={
    'name':'child_detached', 'general_api':True, 'dependencies':{'runtime-process':{'path':str(relocated)}},
})
assert run(build(ordinary, relocated/generation/archive.name), fixture, work) == expected

if args.prior_shell:
    prior = args.prior_shell.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    assert pin == 'c59ae6b99ed22e9688bc128bb25135b2cf38cd8d7179477f071ff150c96fd538'
    shutil.copytree(prior/pin, package/pin)
    legacy = app('old process package', replacement='echo shell_exec("printf prior");')
    try:
        manifest.write_bytes(old)
        assert run(launch, 'run', legacy) == b'prior'
        run(launch, 'check', app('old managed role', replacement='process_wait();'), code=1,
            stderr=b'Unknown function: process_wait')
    finally:
        manifest.write_bytes(selected)

assert run(launch, 'run', lifecycle, '--', fixture, work) == expected
print('managed child startup, retirement, capture rollback and detached Boolean snapshots verified')
