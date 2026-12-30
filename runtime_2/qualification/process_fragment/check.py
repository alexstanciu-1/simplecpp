"""Qualify the installed Runtime 2 fragment client with the stock local worker."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

here = Path(__file__).resolve().parent
repo = here.parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native-failures', type=Path)
parser.add_argument('--native-success', type=Path)
parser.add_argument('--prior-channel', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launch = stage/'scpp'
php = shutil.which(os.getenv('PHP', 'php8.5'))
assert php is not None
catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/process'
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
default = {'general_api':True, 'dependencies':{'runtime':{'modules':['process']}}}


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, units, **config):
    root = work/name
    root.mkdir()
    for filename, text in units.items():
        (root/filename).write_text(text)
    (root/'module.json').write_text(json.dumps(default | config | {'name':name.replace(' ', '_'), 'sources':list(units)}))
    return root


def hash_file(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(project, archive, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *options, project).strip())).resolve()
    generated = project/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libc.so.6'}
    assert not any(term in run('nm', '-u', exe) for term in (b'__cxa_throw', b'__gxx_personality', b'_Z'))
    return exe


fixture = repo/'compiler/tests/fixtures/resource_modules/function_fragment.phs'
helper, source = fixture.read_text().split('try { abandon_build', 1)
helper += '''
function inspect_fragment(const fragment_session &$session, int $source, int $offset): function_fragment {
    return fragment_parse($session, $source, $offset);
}
'''
source = '$cli = cli_arguments();\n$php string = $cli[1];\n$worker string = $cli[2];\n$broken string = $cli[3];\ntry { abandon_build' + source
source = source.replace('PHP_BINARY_PATH', '$php').replace('FAILING_WORKER', '$broken').replace('WORKER_PATH', '$worker')
source = source.replace('$a = fragment_parse(', '$a = inspect_fragment(').replace('$c = fragment_parse(', '$c = inspect_fragment(')
success = app('fragment client', {'main.phs':source, 'session.phs':helper})
faults = app('fragment faults', {'main.phs':(here/'failures.phs').read_text()})

original = json.loads(catalog.read_bytes())
assert 'process' not in original['modules']
run(launch, 'check', success, code=1, stderr=b'Unknown submodule: runtime::process')
generation = run(php, stage/'publish_process_peak_rss.php', '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == original | {'modules':original['modules'] | {'process':'process'}}
metadata = package/generation/'interface.json'
report = json.loads(metadata.read_bytes())
assert hash_file(metadata) == generation and report['target'] == 'Linux-x86_64-lp64-tagged-v1'
assert report['records']['function_fragment'] == {
    'storage':'inline-readonly-managed-v1',
    'fields':[['ok','bool_t'], ['parameters','vector<string>'], ['body_start','int64'], ['body_end','int64'],
              ['resume_offset','int64'], ['error_path','string'], ['error_offset','int64'], ['error_message','string']],
}
assert report['records']['fragment_session'] == {'storage':'nullable-shared-owner-v3'}
assert report['functions']['fragment_parse']['result'] == 'inline<function_fragment>'
assert report['functions']['fragment_parse']['abi'] == 'ordinary-opaque-record-v1'
assert 'process-fragment-posix-v1' in report['services']
digest, = report['archives']
archive = metadata.with_name(digest + '.a')
assert hash_file(archive) == digest
print('fragment', generation, digest, report['requires']['collections'], flush=True)

worker_log = work/'worker pids'
real = work/'worker wrapper.php'
real.write_text('<?php file_put_contents(' + json.dumps(str(worker_log)) + ', getmypid()."\\n", FILE_APPEND); require '
                + json.dumps(str(stage/'compiler/host/fragment_worker.php')) + ';')
broken = work/'broken.php'
broken.write_text('<?php echo "SCPP-FN/1\\n"; fflush(STDOUT); fgets(STDIN); '
                  'fwrite(STDERR, str_repeat("x", 262144) . "fragment stderr marker"); exit(17);')
hook = work/'hook.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)

closed = b'|closed'
prefix = b'prior|process_fragment: '
tail = b'tail\0marker'
cases = {
    'version': b'process_fragment: unexpected worker version',
    **dict.fromkeys(('partial_header', 'overlong', 'nul'), b'process_fragment: invalid worker reply'),
    'length': prefix + b'invalid reply length' + closed,
    **dict.fromkeys(('short_body', 'short_params'), prefix + b'incomplete worker reply' + closed),
    'span': prefix + b'invalid fragment span or arity' + closed,
    **dict.fromkeys(('overflow', 'separator'), prefix + b'invalid worker number' + closed),
    'write_tail': prefix + b'worker disconnected or timed out: ' + b'x'*(4096 - len(tail)) + tail + closed,
    'valid_split': b'valid',
    'timeout': prefix + b'worker disconnected or timed out' + closed,
}
for name in cases:
    shutil.copyfile(here/'worker.php', work/(name + '.php'))


def success_run(exe):
    worker_log.write_bytes(b'')
    assert run(exe, php, real, broken) == b''
    pids = worker_log.read_text().splitlines()
    assert len(set(pids)) == len(pids) == 2, pids
    assert all(not Path('/proc', pid).exists() for pid in pids), pids


def failure_run(exe, native=False):
    if not native:
        output = run(exe, php, work/'valid_split.php', 'poll-error',
                     stderr=b'1 reaped 0 native timeouts 0 accelerated polls\n',
                     extra_env={'LD_PRELOAD':str(hook), 'SCPP_FRAGMENT_TEST_EXE':str(exe), 'SCPP_FRAGMENT_POLL_ERROR':'1'})
        assert output == b'process_fragment: worker disconnected or timed out', output
    for name, output in cases.items():
        trace = b'1 reaped 0 native timeouts 0 accelerated polls\n'
        extra = {'LD_PRELOAD':str(hook), 'SCPP_FRAGMENT_TEST_EXE':str(exe)}
        if name == 'timeout':
            extra['SCPP_FRAGMENT_TIMEOUT'] = '1'
            trace = (b'1 reaped 2 native timeouts 0 accelerated polls\n' if native
                     else b'1 reaped 0 native timeouts 1 accelerated polls\n')
        assert run(exe, php, work/(name + '.php'), name, stderr=trace, extra_env=extra) == output, name


if args.native_success:
    success_run(args.native_success.resolve())
if args.native_failures:
    failure_run(args.native_failures.resolve(), native=True)

sources = stage/'process'
detached_sources = sources.rename(work/'detached process source')
try:
    for mode in ('debug', 'release'):
        success_run(build(success, archive, mode))
        failure_run(build(faults, archive, mode))
    assert run(launch, 'run', success, '--', php, real, broken) == b''
finally:
    detached_sources.rename(sources)

paths = {'runtime-process':{'path':str(work/'detached process archive')}}
shutil.copytree(package, paths['runtime-process']['path'])
detached = app('detached fragment client', {'main.phs':'''
$cli = cli_arguments();
$php string = $cli[1];
$worker string = $cli[2];
$path string = "file.local";
$text string = "fn(x) { return x; }";
$session = fragment_open($php, $worker);
$id = fragment_register($session, $path, $text);
$part = fragment_parse($session, $id, 0);
fragment_close($session);
if (!$part->ok || $part->parameters[0] !== "x" || $part->body_start !== 6) { return 39; }
echo "detached";
'''}, dependencies=paths)
assert run(build(detached, Path(paths['runtime-process']['path'])/generation/archive.name), php,
           stage/'compiler/host/fragment_worker.php') == b'detached'

selection = package/'module.json'
selected = selection.read_bytes()


def reject(change, reason):
    altered = json.loads(metadata.read_bytes())
    change(altered)
    bytes_ = json.dumps(altered).encode()
    pin = hashlib.sha256(bytes_).hexdigest()
    directory = package/pin
    directory.mkdir(exist_ok=True)
    (directory/'interface.json').write_bytes(bytes_)
    shutil.copyfile(archive, directory/archive.name)
    selection.write_text(json.dumps(json.loads(selected) | {'publication':pin}))
    try:
        run(launch, 'check', success, code=1, stderr=reason)
    finally:
        selection.write_bytes(selected)


reject(lambda data: data['records']['function_fragment']['fields'].reverse(), b'Incompatible Runtime 2 function fragment fields')
reject(lambda data: data['records'].update(function_fragment={'storage':'nullable-shared-owner-v3'}),
       b'Incompatible Runtime 2 function fragment fields')
reject(lambda data: data['functions']['fragment_parse'].update(result='result<function_fragment>'),
       b'Incompatible Runtime 2 process lifecycle exports')
reject(lambda data: data['requires'].update(collections='0'*64), b'Incompatible Runtime 2 collections generation')

for name, text, failure, options in (
    ('no general', 'fragment_close();', b'Unknown function: fragment_close', {'general_api':False}),
    ('private stderr', 'process_fragment_stderr(0);', b'Unknown function: process_fragment_stderr', {}),
    ('readonly result',
     'function mutate(const fragment_session &$s): void { $part = fragment_parse($s, 0, 0); $part->ok = false; }',
     b'readonly', {}),
    ('unrelated void', 'export function fragment_close(int $session): void {}',
     b'Unsupported export', {'kind':'library', 'dependencies':{}}),
):
    run(launch, 'build', app(name, {'main.phs':text}, **options), code=1, stderr=failure)

if args.prior_channel:
    prior = args.prior_channel.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_meta = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_meta['archives']
    control = app('prior channel client', {'main.phs':'''
$args vector<string> = ["10"];
$channel = new process_channel("/bin/sleep", $args, "");
$channel->renew(1000);
$channel->close();
echo "channel";
'''})
    try:
        selection.write_bytes(old)
        assert run(build(control, package/pin/(old_archive + '.a'))) == b'channel'
        run(launch, 'check', success, code=1, stderr=b'Unknown')
    finally:
        selection.write_bytes(selected)

success_run(build(success, archive))
print('fragment cross-unit results, repeated exchanges, rollback, timeout and worker reaping verified')
