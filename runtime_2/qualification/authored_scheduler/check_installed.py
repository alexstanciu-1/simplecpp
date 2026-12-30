"""Qualify the private direct task archive through the installed launcher."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent
REPO = ROOT.parents[2]
FIXTURE = ROOT / 'full'
SOURCE_DIGESTS = {
    'main.phs': '12d2cc66ecb00b672234083e2c8556083ad3e433177d2691f4ea3c93ca33679b',
    'module.json': '14fbba01711ae0b2e52c2ff836b44e3205e81ba9fa1718c93b990d977122ffb4',
    'producer.phs': '9667f9e609beba5f2e48bce3ce9f67d1e1b055749416b89666a5ac6f6b6a7ebe',
}
SUCCESS = b'N1N2F00R00D1V2[10]D2|11'
REPLACED = b'N1N2F00R00D2C[replacement]V1[01]D1|11'
RETURNED = b'FRV[returned]|41'
ESCAPED = b'FRC[escaping]|41'
OUTPUTS = (SUCCESS, REPLACED, SUCCESS, REPLACED, RETURNED, ESCAPED, RETURNED, ESCAPED)


def run(*args, expected=0, env=None, cwd=None):
    result = subprocess.run(args, cwd=cwd, env=os.environ | {'XDEBUG_MODE': 'off'} | (env or {}),
                            capture_output=True, timeout=15)
    assert result.returncode == expected, (args, result)
    return result


def stage(where, *profile):
    run('bash', REPO / 'runtime_2/stage.sh', where)
    run('php8.5', where / 'compiler/metadata/publish.php', where / 'compiler/generated', *profile)
    assert not (where / 'compiler/05_backend/emit_cpp').exists()
    assert not (where / 'compiler/05_backend/emit_llvm/tasks.php').exists()
    return where / 'scpp'


def rejected(launcher, project, message):
    result = run(launcher, 'build', project, expected=1)
    assert not result.stdout and message in result.stderr, result


def installed_build(launcher, project, *profile):
    result = run(launcher, 'build', project, *profile)
    assert not result.stderr, result
    return Path(os.fsdecode(result.stdout.strip()))


def check_cooperative_links(manifest, sdk, worker_pin=None):
    links = set(map(Path, manifest['link_inputs']))
    cooperative = sdk / 'compiler/generated/private-cooperative' / manifest['private_cooperative_pin'].strip()
    archive, = [path for path in links if path.parent == cooperative]
    expected = {archive}
    catalog = json.loads((sdk / 'runtime_2/module.json').read_text())
    if 'fields' in catalog.get('defaults', []):
        fields = sdk / 'runtime_2/fields'
        publication = json.loads((fields / 'module.json').read_text())['publication']
        package = fields / publication
        interface = (package / 'interface.json').read_bytes()
        assert hashlib.sha256(interface).hexdigest() == publication
        expected.update(package / (digest + '.a') for digest in json.loads(interface)['archives'])
    if worker_pin is not None:
        worker, = links - expected
        assert worker.parent == sdk / 'runtime_2/worker-probe' / worker_pin, manifest
        expected.add(worker)
    assert links == expected, manifest
    for path in links:
        assert hashlib.sha256(path.read_bytes()).hexdigest() == path.stem, path
    return archive


def check_manifest(project, profile, archive, pin, *, sdk=None):
    manifest = project / f'.scpp/{profile}/compiler/generated/llvm-manifest.json'
    data = json.loads(manifest.read_text())
    assert data['format'] == 'scpp-llvm-text-v1', data
    assert not any(data[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), data
    assert not any(data['adapters'].values()), data
    assert data.get('private_cooperative_pin') == pin, data
    assert 'runtime_text_archive' not in data, data
    if sdk is None or archive is None:
        assert data['link_inputs'] == ([] if archive is None else [str(archive)]), data
    else:
        assert check_cooperative_links(data, sdk) == archive, data
    if archive is None:
        return
    assert '@runtime_2/text' in data['sources'], data
    verifier = shutil.which('opt-18') or shutil.which('opt')
    assert verifier, 'Expected LLVM opt to check direct-frame SSA'
    module = json.loads((project / 'module.json').read_text())['name']
    files = data['sources']
    for name in ('main.phs', 'producer.phs'):
        unit = manifest.parent / (files[name] if name in files else files[f'{module}/{name}'])
        assert 'llvm.coro.' not in unit.read_text()
        assert 'presplitcoroutine' not in unit.read_text()
        run(verifier, '-passes=verify', '-disable-output', unit)



def check_text_delivery(launcher, work, profile, flags, archive, pin):
    text = work / 'text'
    if not text.exists():
        shutil.copytree(ROOT / 'text', text)
    payload = b'A\0B' * 24
    prior = b'retained original destination longer than inline'
    outcomes = (b'ok|' + payload, b'ordinary failure|' + prior, b'replacement|' + prior)
    for mode in range(6):
        result = run(launcher, 'run', text, *flags, '--', *(['mode'] * mode))
        prefix = b'SFRC' if mode >= 3 else b'SFR'
        assert (result.stdout, result.stderr) == (prefix + outcomes[mode % 3], b''), (profile, mode, result)
    check_manifest(text, profile, archive, pin, sdk=launcher.parent)
    product = installed_build(launcher, text, *flags)
    assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', run('readelf', '-d', product).stdout) == [b'libc.so.6']

    nullable = work / 'nullable-text'
    if not nullable.exists():
        shutil.copytree(ROOT / 'nullable_text', nullable)
    outcomes = (b'|false|absent', b'|true|', b'|true|' + payload, b'replacement|true|' + prior)
    for mode in range(8):
        result = run(launcher, 'run', nullable, *flags, '--', *(['mode'] * mode))
        prefix = b'SFRC' if mode >= 4 else b'SFR'
        assert (result.stdout, result.stderr) == (prefix + outcomes[mode % 4], b''), (profile, mode, result)
    check_manifest(nullable, profile, archive, pin, sdk=launcher.parent)

    ordinary = work / 'text-finally'
    if not ordinary.exists():
        ordinary.mkdir()
        (ordinary / 'module.json').write_text('{"name":"finally-text","entry":"main.phs","sources":["main.phs"]}\n')
        fixture = REPO / 'compiler/tests/fixtures/lowered_ir/suspension/finally.phs'
        shutil.copyfile(fixture, ordinary / 'main.phs')
    for mode, output in enumerate((b'DIRO' + payload, b'DIRO' + payload, b'DIROinstead')):
        result = run(launcher, 'run', ordinary, *flags, '--', *(['mode'] * mode))
        assert (result.stdout, result.stderr) == (output, b''), (profile, mode, result)


def check_host_fault(launcher, work, *, caller_finally=False):
    project = work / 'retirement'
    shutil.copytree(ROOT / 'retirement', project)
    source = work / 'host-fault.c'
    source.write_text(r"""#include <errno.h>
#include <stdlib.h>
#include <time.h>
int clock_nanosleep(clockid_t clock, int flags, const struct timespec *request, struct timespec *left)
{
    (void)clock;
    (void)flags;
    (void)request;
    errno = EACCES; // A direct host result must survive unrelated ambient errno.
    if (getenv("SCPP_INVALID_REMAINDER")) {
        *left = (struct timespec){0, 1000000000};
        return EINTR;
    }
    return EINVAL;
}
""")
    fault = work / 'host-fault.so'
    run('clang', '-shared', '-fPIC', source, '-o', fault)
    # The loader splits absolute paths containing spaces or colons.
    def injected(program, *args, expected=0, **settings):
        return run(program, *args, expected=expected, cwd=work, env={'LD_PRELOAD': './' + fault.name, **settings})

    native = installed_build(launcher, project)
    for args, output in [((), b'N2FD2'), (('parent',), b'N1N2FD2D1')]:
        result = injected(native, *args, expected=1)
        assert result.stdout == output and result.stderr == b'runtime_2 cooperative wait failed\n', result
    if caller_finally:
        (project / 'main.phs').write_text('''try {
    try {echo async_wait(parent());}
    catch (Exception $error) {echo "C[",$error->get_message(),"]";}
} finally {echo "caller-finally";}
''')
        native = installed_build(launcher, project)
        ordinary = run(native)
        assert ordinary.stdout == b'N1N2FR2D2D1C[old]caller-finally' and not ordinary.stderr, ordinary
        faulted = injected(native)
        assert (faulted.stdout, faulted.stderr) == (b'N1N2FD2D1C[runtime_2 cooperative wait failed]caller-finally', b''), faulted

    (project / 'main.phs').write_text(r"""
$prior = 37;
try {
    try { $prior = async_wait(parent()); }
    catch (SystemException $failure) {
        if ($failure->domain !== SystemErrorDomain::Posix || $failure->status !== SystemStatus::InvalidArgument) { return 1; }
        if ($failure->get_file() !== "" || $failure->get_line() !== 0) { return 2; }
        echo $failure->get_message(), "|", $failure->native_code;
    }
    catch (Exception $failure) {
        if ($failure->get_file() !== "" || $failure->get_line() !== 0) { return 3; }
        echo $failure->get_message(), "|ordinary";
    }
} finally { echo "|prior:", $prior; }
""")
    for flags in ((), ('--release',)):
        native = installed_build(launcher, project, *flags)
        for settings, detail in (({}, b'22'), ({'SCPP_INVALID_REMAINDER': '1'}, b'ordinary')):
            observed = injected(native, **settings)
            expected = b'N1N2FD2D1runtime_2 cooperative wait failed|' + detail + b'|prior:37'
            assert (observed.stdout, observed.stderr) == (expected, b''), observed


def stage_delivery_fixture(work):
    full = work / 'full'
    shutil.copytree(FIXTURE, full)
    for name, digest in SOURCE_DIGESTS.items():
        assert hashlib.sha256((full / name).read_bytes()).hexdigest() == digest, name
    return full


def check_nullable_integer_delivery(launcher, project, wait_probe, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    outcomes = (b'|absent|12', b'|present|0', b'|present|-7', b'replacement|present|91')
    delay = b'clock_nanosleep:0.001000000\n'
    for mode in range(8):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': 'real',
        })
        prefix = b'FRCD' if mode >= 4 else b'FR'
        waits = delay * 2 + (b'clock_nanosleep:0.002000000\n' if mode >= 4 else b'')
        assert (result.stdout, result.stderr) == (prefix + outcomes[mode % 4], waits), (profile, mode, result)
    for mode in (0, 4):
        for fault, prefix, waits in (('first', b'', delay), ('late', b'F', delay * 2)):
            result = run(native, *(['mode'] * mode), env={
                'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': fault,
            })
            expected = prefix + b'runtime_2 cooperative wait failed|present|91'
            assert (result.stdout, result.stderr) == (expected, waits), (profile, mode, fault, result)


def check_scalar_delivery(launcher, project, wait_probe, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    outcomes = (
        b'FR|2.5;FRfalse|92;FRfalse|93',
        b'FR|-0;FRvalue|0;FRtrue|93',
        b'FR|2.5;FRvalue|-7;FRvalue|0',
        b'FRreplacement|91.5;FRreplacement|92;FRreplacement|93',
    )
    for mode in range(8):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': 'real',
        })
        waits = b'clock_nanosleep:0.001000000\n' * 6
        assert (result.stdout, result.stderr) == (outcomes[mode % 4], waits), (profile, mode, result)


def check_checked_nullable_delivery(launcher, project, wait_probe, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    delay = b'clock_nanosleep:0.001000000\n'
    relay_delay = b'clock_nanosleep:0.002000000\n'
    outcomes = (
        b'FRvalue|absent|12', b'FRvalue|present|0', b'FRvalue|present|-7',
        b'FRfailedD1|present|91', b'FRD1caughtD2|present|91',
        b'FRCAvalue|absent|12', b'FRCAvalue|present|0', b'FRCAvalue|present|-7',
        b'FRCAfailedD1|present|91', b'FRD1CAcaughtD2|present|91',
    )
    for mode, output in enumerate(outcomes):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': 'real',
        })
        waits = delay * 2 + (relay_delay if mode >= 5 else b'')
        assert (result.stdout, result.stderr) == (output, waits), (profile, mode, result)
    absent = run(native, *(['mode'] * 10))
    assert (absent.stdout, absent.stderr) == (b'true', b''), (profile, absent)
    for mode, fault, prefix, waits in (
        (3, 'first', b'', delay), (8, 'first', b'', delay),
        (3, 'late', b'FD1', delay * 2), (8, 'late', b'FD1', delay * 2),
        (8, 'third', b'FRCD1', delay * 2 + relay_delay),
    ):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': fault,
        })
        expected = prefix + b'runtime_2 cooperative wait failed|present|91'
        assert (result.stdout, result.stderr) == (expected, waits), (profile, mode, fault, result)



def check_owner_delivery(launcher, project, wait_probe, allocations, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    delay = b'clock_nanosleep:0.001000000\n'
    relay_delay = b'clock_nanosleep:0.002000000\n'
    report = struct.Struct('@NNN')

    def observe(mode, stdout, stderr, *, fault='real', deny=None):
        environment = {'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault}
        if deny is not None:
            environment['SCPP_VECTOR_ALLOC_AT'] = str(deny)
        result = run(native, *(['mode'] * mode), expected=int(deny is not None), env=environment)
        calls, denied, live = report.unpack(result.stderr[-report.size:])
        assert calls and not live and bool(denied) == (deny is not None), (profile, mode, result)
        if deny is not None:
            assert calls == deny, (profile, mode, deny, result)
        assert (result.stdout, result.stderr[:-report.size]) == (stdout, stderr), (profile, mode, fault, result)

    prior_shared = b'other:90|D90|D3|'
    prior_weak = b'other:90|D3|other:90|D90|'
    alias = b'same:3|D90|D3|'
    moved = b'other:4|D4|D90|D3|'
    absent = b'absent|D90|D3|'
    observed = b'same:3|D3|expired|D90|'
    expired = b'expired|D3|expired|D90|'
    for modes, after, waits in ((range(8), b'', delay * 2), (range(8, 16), b'C|A|', delay * 2 + relay_delay)):
        returned = b'F|R|' + after
        replaced = b'F|R|D4|' + after + b'replacement|'
        outcomes = (
            returned + alias, returned + moved, replaced + prior_shared, returned + absent,
            returned + observed, returned + observed, b'D4|' + returned + b'replacement|' + prior_weak,
            b'D4|' + returned + expired,
        )
        for mode, stdout in zip(modes, outcomes, strict=True):
            observe(mode, stdout, waits)
    observe(16, b'3', delay * 2)

    wait_error = b'runtime_2 cooperative wait failed|'
    for mode in (1, 5, 9, 13):
        strong = mode % 8 == 1
        tail = prior_shared if strong else prior_weak
        retired = b'D4|' if strong else b''
        observe(mode, wait_error + tail, delay, fault='first')
        observe(mode, b'F|' + retired + wait_error + tail, delay * 2, fault='late')
        if mode >= 8:
            observe(mode, b'F|R|C|' + retired + wait_error + tail, delay * 2 + relay_delay, fault='third')
        observe(mode, b'D90|D3|', b'allocation_failed\n', deny=3)
        if mode >= 8:
            observe(mode, b'C|A|D90|D3|', relay_delay + b'allocation_failed\n', deny=4)



def check_inline_record_delivery(launcher, project, wait_probe, allocations, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    delay = b'clock_nanosleep:0.001000000\n'
    relay_delay = b'clock_nanosleep:0.002000000\n'
    prior = b'90:prior:' + b'y' * 40 + b'|D90|'
    delivered = b'D7|7:returned:' + b'x' * 40 + b'|D7|'
    report = struct.Struct('@NNN')

    def observe(mode, stdout, stderr, fault='real'):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault,
        })
        calls, denied, live = report.unpack(result.stderr[-report.size:])
        assert calls and not denied and not live, (profile, mode, result)
        assert (result.stdout, result.stderr[:-report.size]) == (stdout, stderr), (profile, mode, fault, result)

    outcomes = (
        b'F|R|' + delivered, b'F|R|D7|producer|' + prior, b'F|R|' + delivered,
        b'F|R|C|A|' + delivered, b'F|R|D7|C|A|producer|' + prior, b'F|R|C|A|D7|relay|' + prior,
    )
    for mode, output in enumerate(outcomes):
        observe(mode, output, delay * 2 + (relay_delay if mode >= 3 else b''))
    observe(6, b'R6:7x:9:PR', delay)
    observe(7, b'6|rollback|42|', relay_delay * 2)
    observe(8, b'1:1|empty-finally|E|accepted|E|standalone|E|', delay * 2)
    observe(9, b'1:1|empty-finally|E|E|rollback|standalone|E|', delay * 2)
    empty_wait_failed = b'runtime_2 cooperative wait failed|standalone|E|'
    observe(8, b'1:1|E|' + empty_wait_failed, delay, 'first')
    observe(8, b'1:1|empty-finally|E|E|' + empty_wait_failed, delay * 2, 'late')
    wait_failed = b'runtime_2 cooperative wait failed|' + prior
    for mode in (0, 3):
        observe(mode, wait_failed, delay, 'first')
        observe(mode, b'F|D7|' + wait_failed, delay * 2, 'late')
    observe(3, b'F|R|C|D7|' + wait_failed, delay * 2 + relay_delay, 'third')



def check_nullable_record_delivery(launcher, project, wait_probe, allocations, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    delay = b'clock_nanosleep:0.001000000\n'
    relay_delay = b'clock_nanosleep:0.002000000\n'
    prior = b'90:prior:' + b'y' * 40 + b'|D90|'
    delivered = b'D90|7:returned:' + b'x' * 40 + b'|D7|'
    absent = b'D90|absent|'
    report = struct.Struct('@NNN')

    def observe(mode, stdout, stderr, fault='real'):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault,
        })
        calls, denied, live = report.unpack(result.stderr[-report.size:])
        assert calls and not denied and not live, (profile, mode, result)
        assert (result.stdout, result.stderr[:-report.size]) == (stdout, stderr), (profile, mode, fault, result)

    direct = b'F|R|'
    relay = b'F|R|C|A|'
    outcomes = (
        direct + delivered, direct + absent, direct + b'D7|producer|' + prior,
        direct + b'producer|' + prior, direct + delivered,
        relay + delivered, relay + absent, direct + b'D7|C|A|producer|' + prior,
        relay + b'producer|' + prior, relay + b'D7|relay|' + prior,
    )
    for mode, output in enumerate(outcomes):
        observe(mode, output, delay * 2 + (relay_delay if mode >= 5 else b''))
    observe(10, b'7:x', b'')
    wait_failed = b'runtime_2 cooperative wait failed|' + prior
    for mode in (0, 1, 5, 6):
        retired = b'D7|' if mode % 5 == 0 else b''
        observe(mode, wait_failed, delay, 'first')
        observe(mode, b'F|' + retired + wait_failed, delay * 2, 'late')
        if mode >= 5:
            observe(mode, b'F|R|C|' + retired + wait_failed, delay * 2 + relay_delay, 'third')



def check_checked_unique_delivery(launcher, project, wait_probe, allocations, profile, flags, archive, pin):
    native = installed_build(launcher, project, *flags)
    check_manifest(project, profile, archive, pin, sdk=launcher.parent)
    generated = project / f'.scpp/{profile}/compiler/generated'
    sources = json.loads((generated / 'llvm-manifest.json').read_text())['sources']
    carrier = 'result<unique<Ticket>>'.encode().hex()
    layout = f'%ir_result_record_Q_unique_{carrier} = type {{ i64, ptr, ptr }}'
    for name in ('main.phs', 'producer.phs'):
        unit = sources.get(name) or sources[f'async-checked-unique/{name}']
        assert layout in (generated / unit).read_text(), (profile, unit)

    delay = b'clock_nanosleep:0.001000000\n'
    relay_delay = b'clock_nanosleep:0.002000000\n'
    prior = b'90|D90'
    moved = b'D90success|7|D7'
    empty = b'D90success|empty|'
    returned = b'returned|Exception|error:1|E1|' + prior
    caught = b'caught:2|E2|' + prior
    escaped = b'caught:3|E3|' + prior
    replaced = b'caught:4|E4|' + prior
    report = struct.Struct('@NNN')

    def observe(mode, stdout, stderr, fault='real'):
        result = run(native, *(['mode'] * mode), env={
            'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault,
        })
        calls, denied, live = report.unpack(result.stderr[-report.size:])
        assert calls and not denied and not live, (profile, mode, result)
        assert (result.stdout, result.stderr[:-report.size]) == (stdout, stderr), (profile, mode, fault, result)

    direct = b'F|R|'
    relay = b'F|R|C|A|'
    outcomes = (
        direct + moved, direct + returned, direct + empty, direct + b'D7' + caught,
        direct + b'E1|' + caught, direct + escaped, direct + moved, direct + returned,
        relay + moved, relay + returned, relay + empty, direct + b'D7C|A|' + caught,
        direct + b'E1|C|A|' + caught, relay + escaped, relay + b'D7' + replaced, relay + b'E1|' + replaced,
    )
    for mode, output in enumerate(outcomes):
        observe(mode, output, delay * 2 + (relay_delay if mode >= 8 else b''))
    observe(16, b'4noD4', delay)

    wait_failed = b'runtime_2 cooperative wait failed|' + prior
    for mode in (0, 1, 8, 9):
        retired = b'D7' if mode % 8 == 0 else b'E1|'
        observe(mode, wait_failed, delay, 'first')
        observe(mode, b'F|' + retired + wait_failed, delay * 2, 'late')
        if mode >= 8:
            observe(mode, b'F|R|C|' + retired + wait_failed, delay * 2 + relay_delay, 'third')


def check_checked_unique_admission(launcher, work):
    project = work / 'checked-unique-admission'
    project.mkdir()
    module = {'name': 'checked-unique-admission', 'entry': 'main.phs',
              'sources': ['main.phs', 'producer.phs'], 'general_api': True}
    (project / 'module.json').write_text(json.dumps(module))
    shutil.copyfile(ROOT / 'checked_unique_result' / 'producer.phs', project / 'producer.phs')
    for source, diagnostic in (
        ('$r = async_wait(attempt(false)); take($first) = $r; take($second) = $r;',
         b'Move-only result may already be consumed: r'),
        ('async function forbidden():result<unique<Ticket>> { $r = await attempt(false); return $r; }',
         b'Forward a named move-only result with return move($r)'),
        ('async function forbidden():result_or_bool<unique<Ticket>> { return new Ticket(); }',
         b'Unique results require a synchronous source-defined free function'),
        ('async function forbidden<T>(T $value):result<unique<Ticket>> { return new Ticket(); }',
         b'Generic free functions are synchronous and cannot return by reference'),
    ):
        (project / 'main.phs').write_text(source + '\n')
        rejected(launcher, project, diagnostic)


def check_delivery(launcher, work, full, archive, pin):
    nullable_integer = work / 'nullable-int-result'
    shutil.copytree(ROOT / 'nullable_int_result', nullable_integer)
    scalars = work / 'scalar-results'
    shutil.copytree(ROOT / 'scalar_results', scalars)
    checked_nullable = work / 'checked-nullable-result'
    shutil.copytree(ROOT / 'checked_nullable_int_result', checked_nullable)
    owners = work / 'owner-results'
    shutil.copytree(ROOT / 'owner_results', owners)
    records = work / 'inline-record-results'
    shutil.copytree(ROOT / 'inline_record_results', records)
    optional_records = work / 'nullable-record-results'
    shutil.copytree(ROOT / 'nullable_record_results', optional_records)
    checked_unique = work / 'checked-unique-results'
    shutil.copytree(ROOT / 'checked_unique_result', checked_unique)
    check_checked_unique_admission(launcher, work)
    wait_probe = work / 'scalar-result-waits.so'
    allocations = work / 'owner-result-allocations.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait_probe)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocations)
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        for mode, output in enumerate(OUTPUTS):
            result = run(launcher, 'run', full, *flags, '--', *(['mode'] * mode))
            assert (result.stdout, result.stderr) == (output, b''), (profile, mode, result)
        check_manifest(full, profile, archive, pin, sdk=launcher.parent)
        native = installed_build(launcher, full, *flags)
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', run('readelf', '-d', native).stdout) == [b'libc.so.6']
        dynamic = run('readelf', '--dyn-syms', '--wide', native).stdout
        assert b'scpp_r2_word_' not in dynamic and b'fn_Q_export' not in dynamic, dynamic
        check_text_delivery(launcher, work, profile, flags, archive, pin)
        check_nullable_integer_delivery(launcher, nullable_integer, wait_probe, profile, flags, archive, pin)
        check_scalar_delivery(launcher, scalars, wait_probe, profile, flags, archive, pin)
        check_checked_nullable_delivery(launcher, checked_nullable, wait_probe, profile, flags, archive, pin)
        check_owner_delivery(launcher, owners, wait_probe, allocations, profile, flags, archive, pin)
        check_inline_record_delivery(launcher, records, wait_probe, allocations, profile, flags, archive, pin)
        check_nullable_record_delivery(launcher, optional_records, wait_probe, allocations, profile, flags, archive, pin)
        check_checked_unique_delivery(launcher, checked_unique, wait_probe, allocations, profile, flags, archive, pin)
        print(f'{profile}: installed scalar and managed delivery and suspending finally passed at {pin.strip()}.')


def qualify(work):
    full = stage_delivery_fixture(work)
    plain = stage(work / 'default')
    rejected(plain, full, b'Unpublished async result')
    run('php8.5', plain.parent / 'publish_cooperative.php', '--activate', expected=1)
    launcher = stage(work / 'installed', '--profile=cooperative-word-v1')
    run('php8.5', launcher.parent / 'publish_text.php')
    rejected(launcher, full, b'Unavailable in runtime_2: cooperative-word-frames')
    refused = run('php8.5', launcher.parent / 'publish_cooperative.php', expected=1)
    assert b'Expected an explicit Runtime 2 cooperative installation' in refused.stderr
    pin, archive_name = run('php8.5', launcher.parent / 'publish_cooperative.php', '--activate').stdout.decode().splitlines()
    archive = Path(archive_name)
    selection = archive.parent.parent / 'active'
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    assert hashlib.sha256((archive.parent / 'interface.json').read_bytes()).hexdigest() == pin
    assert not (archive.parent / 'module.json').exists()
    default_archive = plain.parent / 'compiler/generated/private-cooperative'
    shutil.copytree(selection.parent, default_archive)
    rejected(plain, full, b'Unpublished async result')

    check_delivery(launcher, work, full, archive, pin + '\n')

    ordinary = work / 'ordinary'
    ordinary.mkdir()
    (ordinary / 'module.json').write_text('{"name":"ordinary","entry":"main.phs","sources":["main.phs"]}\n')
    (ordinary / 'main.phs').write_text('echo 84;\n')
    assert run(launcher, 'run', ordinary).stdout == b'84'
    check_manifest(ordinary, 'debug', None, None)

    private = work / 'private'
    shutil.copytree(ordinary, private, ignore=shutil.ignore_patterns('.scpp', 'build', 'module.sources.json'))
    (private / 'main.phs').write_text('\\scheduler_resume_frame(41);\n')
    rejected(launcher, private, b'Unknown function')
    (private / 'main.phs').write_text('\\cooperative_scheduler\\timer_ready(41);\n')
    rejected(launcher, private, b'Unknown function')
    rejected(launcher, launcher.parent / 'cooperative', b'Unknown function')
    check_host_fault(launcher, work)

    original = archive.read_bytes()
    try:
        archive.write_bytes(original + b'corrupt')
        rejected(launcher, full, b'Missing or stale private Runtime 2 cooperative archive')
        cold = work / 'cold'
        shutil.copytree(FIXTURE, cold)
        rejected(launcher, cold, b'Missing or stale private Runtime 2 cooperative archive')
        assert run(launcher, 'run', ordinary).stdout == b'84'
        archive.unlink()
        rejected(launcher, full, b'Missing or stale private Runtime 2 cooperative archive')
    finally:
        archive.write_bytes(original)
    assert run(launcher, 'run', full).stdout == SUCCESS

    try:
        selection.write_text('broken\n')
        rejected(launcher, full, b'Missing or damaged private Runtime 2 cooperative selection')
        incompatible = json.loads((archive.parent / 'interface.json').read_text())
        incompatible['target'] = 'another-target'
        receipt = json.dumps(incompatible).encode()
        mismatched_pin = hashlib.sha256(receipt).hexdigest()
        mismatch = selection.parent / mismatched_pin
        mismatch.mkdir()
        (mismatch / 'interface.json').write_bytes(receipt)
        selection.write_text(mismatched_pin + '\n')
        rejected(launcher, full, b'Incompatible private Runtime 2 cooperative interface')
    finally:
        selection.write_text(pin + '\n')

    completed = run('php8.5', launcher.parent / 'publish_cooperative.php', '--activate')
    assert completed.stdout.decode().splitlines() == [pin, str(archive)], completed
    assert run(launcher, 'run', full, '--', *(['mode'] * 7)).stdout == ESCAPED
    assert run(launcher, 'run', ordinary).stdout == b'84'
    print(f'All eight installed debug/release modes passed. Exact archive {archive.stem}.')


def qualify_delivery(sdk, work):
    launcher = sdk / 'scpp'
    active = sdk / 'compiler/generated/private-cooperative/active'
    pin = active.read_text()
    generation = active.parent / pin.strip()
    receipt = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(receipt).hexdigest() == pin.strip()
    archive = generation / (json.loads(receipt)['archive'] + '.a')
    check_delivery(launcher, work, stage_delivery_fixture(work), archive, pin)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--work', type=Path)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument('--installed-sdk', type=Path, help='Replay the delivery witnesses on an existing cooperative SDK')
    modes.add_argument('--host-fault-sdk', type=Path, help='Check Linux timer errors on an existing cooperative SDK')
    args = parser.parse_args()
    qualify_build = qualify
    if args.installed_sdk:
        qualify_build = lambda work: qualify_delivery(args.installed_sdk.resolve(), work)
    elif args.host_fault_sdk:
        qualify_build = lambda work: check_host_fault(args.host_fault_sdk.resolve() / 'scpp', work, caller_finally=True)
    if args.work:
        args.work.mkdir()
        qualify_build(args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-installed-cooperative-') as temp:
            qualify_build(Path(temp))
