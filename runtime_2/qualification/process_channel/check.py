"""Qualify a disposable, explicitly activated Runtime 2 process-channel install."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--prior-process', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launch = stage/'scpp'
catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/process'
publisher = stage/'publish_process_peak_rss.php'
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
manifest = json.loads((here/'module.json').read_text())
main = (here/'main.phs').read_text()


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, source=main, **config):
    root = work/name
    root.mkdir()
    (root/'module.json').write_text(json.dumps(manifest | {'name': name.replace(' ', '_')} | config))
    (root/'main.phs').write_text(source)
    return root


def build(project, archive, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *options, project).strip())).resolve()
    generated = project/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
    link = json.loads(generated.read_bytes())
    assert link['link_inputs'] == [str(archive)], link
    assert not any(link.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), link
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libc.so.6'}
    assert not any(term in run('nm', '-u', exe) for term in (b'__cxa_throw', b'__gxx_personality', b'_Z', b'popen@'))
    return exe


project = app('installed process channel')
original = json.loads(catalog.read_bytes())
assert 'process' not in original['modules']
run(launch, 'check', project, code=1, stderr=b'Unknown submodule: runtime::process')
generation = run(os.getenv('PHP', 'php8.5'), publisher, '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == original | {'modules': original['modules'] | {'process':'process'}}
metadata = package/generation/'interface.json'
report = json.loads(metadata.read_bytes())
assert hashlib.sha256(metadata.read_bytes()).hexdigest() == generation
assert report['target'] == 'Linux-x86_64-lp64-tagged-v1'
assert report['records']['process_channel'] == {'storage':'nullable-shared-owner-v3'}
assert 'process-channel-posix-v1' in report['services']
word, text, channel = 'int64', 'string', 'opaque<process_channel>'
shapes = {
    'channel_open': (channel, [('executable', 'readonly_reference', text), ('args', 'readonly_reference', 'vector<string>'),
                               ('cwd', 'readonly_reference', text)]),
    'channel_renew': ('void', [('channel', 'readonly_reference', channel), ('timeout_ms', 'value', word)]),
    'channel_step': (text, [('channel', 'readonly_reference', channel), ('wire', 'readonly_reference', text),
                            ('sent', 'reference', word)]),
    'channel_close': ('void', [('channel', 'readonly_reference', channel)]),
}
for name, (result, inputs) in shapes.items():
    export = report['functions'][name]
    assert export['abi'] == 'ordinary-opaque-record-v1' and export['result'] == result
    assert [(p['name'], p['mode'], p['type']) for p in export['parameters']] == inputs
archive_digest, = report['archives']
archive = metadata.with_name(archive_digest + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive_digest
print('channel', generation, archive_digest, report['requires']['collections'], flush=True)

worker, hook = work/'channel worker', work/'hook.so'
c = ('clang', '-std=c17', '-Wall', '-Wextra', '-Werror')
run(*c, here/'worker.c', '-o', worker)
run(*c, '-fPIC', '-shared', here/'interpose.c', '-o', hook)

closed = b'|rollback|closed'
normal_cleanup = '1 sockets 1 pipes 1 forks 1 reaped 1 signals'
cases = {
    'retire': (b'retire', normal_cleanup, '0 polls 0 reads 0 writes 4/4 descriptors'),
    'timeout': (b'finally|process_channel: timed out' + closed, normal_cleanup, '1 polls 0 reads 0 writes 4/4 descriptors'),
    'unrenewed': (b'finally|process_channel: timed out' + closed, normal_cleanup, '0 polls 0 reads 0 writes 4/4 descriptors'),
    'eof': (b'finally|process_channel: worker closed its output' + closed, normal_cleanup, '1 polls 1 reads 0 writes 4/4 descriptors'),
    'invalid': (b'process_start: absolute executable/cwd paths without NUL and a nonnegative timeout are required|'
                b'process_start: argument contains NUL', '0 sockets 0 pipes 0 forks 0 reaped 0 signals', '0 polls 0 reads 0 writes 0/0 descriptors'),
    'fork': (b'process_start/fork: Resource temporarily unavailable', '1 sockets 1 pipes 1 forks 0 reaped 0 signals', '0 polls 0 reads 0 writes 4/4 descriptors'),
    'socketpair': (b'process_start/socketpair: Too many open files', '1 sockets 0 pipes 0 forks 0 reaped 0 signals', '0 polls 0 reads 0 writes 0/0 descriptors'),
    'exec': (b'process_start/exec: No such file or directory', normal_cleanup, '0 polls 0 reads 0 writes 4/4 descriptors'),
    'progress': (b'empty|progress', normal_cleanup, '1 polls 0 reads 1 writes 4/4 descriptors'),
    'poll-error': (b'finally|process_channel/poll: Input/output error' + closed, normal_cleanup, '2 polls 0 reads 0 writes 4/4 descriptors'),
    'read-error': (b'finally|process_channel/read: Input/output error' + closed, normal_cleanup, '1 polls 1 reads 0 writes 4/4 descriptors'),
    'write-error': (b'finally|process_channel/write: Broken pipe' + closed, normal_cleanup, '1 polls 0 reads 1 writes 4/4 descriptors'),
}


def compare(exe):
    assert run(exe, 'duplex', worker, work, stderr=b'inherited\n') == b'duplex|closed'
    assert run(exe, 'replace', worker, work) == b'prior|closed'
    for mode, (output, cleanup, calls) in cases.items():
        assert run(exe, mode, worker, work, stderr=f'{cleanup} {calls}\n'.encode(), extra_env={
            'LD_PRELOAD':str(hook), 'SCPP_CHANNEL_TEST':mode, 'SCPP_CHANNEL_TEST_EXE':str(exe),
        }) == output, mode


def allocation_failure(exe, diagnostic):
    trace = b'1 sockets 1 pipes 1 forks 1 reaped 1 signals 1 polls 1 reads 0 writes 4/4 descriptors\n'
    assert run(exe, 'output-allocation', worker, work, code=1, stderr=b'inherited\n' + diagnostic + b'\n' + trace, extra_env={
        'LD_PRELOAD':str(hook), 'SCPP_CHANNEL_TEST':'output-allocation', 'SCPP_CHANNEL_TEST_EXE':str(exe),
    }) == b'prior'


sources = stage/'process'
detached_sources = sources.rename(work/'detached authoring source')
try:
    if args.native:
        compare(args.native.resolve())
        allocation_failure(args.native.resolve(), b'std::bad_alloc')
    # An explicit close reports its failure. During transfer unwind the first
    # failure survives and cleanup still retries the failed wait.
    cases['read-close-error'] = cases['read-error']
    cases['close-error'] = (b'process_close: Operation not permitted|retried',
                            normal_cleanup, '0 polls 0 reads 0 writes 4/4 descriptors')
    for mode in ('debug', 'release'):
        exe = build(project, archive, mode)
        compare(exe)
        allocation_failure(exe, b'allocation_failed')
    assert run(launch, 'run', project, '--', 'duplex', worker, work, stderr=b'inherited\n') == b'duplex|closed'
finally:
    detached_sources.rename(sources)

ordinary = work/'detached process archive'
shutil.copytree(package, ordinary)
direct = app('detached process channel', '''
$exe string = "/bin/cat";
$args vector<string> = [];
$cwd string = "";
$wire string = "detached\\0";
$sent = 0;
$channel process_channel = channel_open($exe, $args, $cwd);
channel_renew($channel, 1000);
$read string = "";
while (strlen($read) < strlen($wire)) { $read .= channel_step($channel, $wire, $sent); }
channel_close($channel);
if ($read !== $wire || $sent !== strlen($wire)) { return 20; }
echo "detached";
''', dependencies={'runtime-process':{'path':str(ordinary)}})
assert run(build(direct, ordinary/generation/archive.name)) == b'detached'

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
        run(launch, 'check', project, code=1, stderr=reason)
    finally:
        selection.write_bytes(selected)


reject(lambda data: data['functions']['channel_step']['parameters'][2].update(mode='value'),
       b'Incompatible Runtime 2 process lifecycle exports')
reject(lambda data: data['requires'].update(collections='0'*64), b'Incompatible Runtime 2 collections generation')

archive_bytes = archive.read_bytes()
try:
    archive.write_bytes(b'changed')
    run(launch, 'check', project, code=1, stderr=b'archive')
finally:
    archive.write_bytes(archive_bytes)

missing = archive.with_suffix('.withdrawn')
archive.rename(missing)
try:
    run(launch, 'check', project, code=1, stderr=b'archive')
finally:
    missing.rename(archive)

for name, source, diagnostic in (
    ('private channel helper', 'process_channel_receive(0);', b'Unknown function: process_channel_receive'),
    ('constructor arity', '$x = new process_channel("/bin/true");', b'Argument count mismatch'),
    ('receiver arity', 'function use_it(const process_channel &$x): void { $x->renew(); }', b'Argument count mismatch'),
    ('readonly offset binding',
     'function use_it(const process_channel &$x, const int &$sent): void { $x->step("", $sent); }', b'readonly'),
    ('invalid offset binding', 'function use_it(const process_channel &$x): void { $x->step("", 0); }', b'Reference argument requires stable variable storage'),
):
    run(launch, 'check', app(name, source), code=1, stderr=diagnostic)
if 'process-fragment-posix-v1' not in report['services']:
    run(launch, 'check', app('fragment denied', 'fragment_close();'), code=1, stderr=b'Unknown function: fragment_close')

unrelated = app('unrelated void archive', 'export function channel_close(int $channel): void {}',
                kind='library', dependencies={})
run(launch, 'build', unrelated, code=1, stderr=b'Unsupported export')

no_general = app('constructor without general', '''
function open_child(const string &$exe, const vector<string> &$args): process_channel {
    return new process_channel($exe, $args, "");
}
$handle ?process_channel = null;
$args vector<string> = ["10"];
$exe string = "/bin/sleep";
$handle = open_child($exe, $args);
if ($handle !== null) { $handle->close(); }
echo "nullable";
''', general_api=False)
assert run(build(no_general, archive)) == b'nullable'

if args.prior_process:
    prior = args.prior_process.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_meta = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_meta['archives']
    control = app('prior process handle', '''
$args vector<string> = [];
$child process_handle = process_start("/bin/true", $args, "", 0);
$ready bool = process_wait($child);
$output process_output = process_result($child);
if (!$ready || $output->exit_code !== 0 || !is_success(process_close($child))) { return 21; }
echo "prior";
''')
    try:
        selection.write_bytes(old)
        assert run(build(control, package/pin/(old_archive + '.a'))) == b'prior'
        run(launch, 'check', app('prior lacks channel', 'process_channel_close();'), code=1,
            stderr=b'Unknown function: process_channel_close')
    finally:
        selection.write_bytes(selected)

assert run(launch, 'run', project, '--', 'retire', worker, work) == b'retire'
print('channel duplex, alias retirement, failures, detached archive and recovery verified')
