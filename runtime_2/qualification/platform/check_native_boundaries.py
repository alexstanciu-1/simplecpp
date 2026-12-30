"""Check application and service boundaries on a disposable Linux x64 stage."""
from hashlib import sha256
import json
from pathlib import Path
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]


def run(command, cwd, error=None):
    result = subprocess.run(command, cwd=cwd, capture_output=True, timeout=60, text=True)
    if error is None:
        if result.returncode or result.stderr:
            raise RuntimeError(result)
    elif result.returncode != 1 or result.stdout or result.stderr.rstrip() != error:
        raise RuntimeError(result)
    return result.stdout


def application(sdk, app):
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({
        'name': 'consumer', 'general_api': True,
        'dependencies': {'runtime': {'modules': ['datetime', 'filesystem']}},
    }))
    main = app / 'main.phs'
    public = '$owner = fs_lock_empty(); echo strlen(microtime()) > 0 ? "ready" : "failed";'

    def recover():
        main.write_text(public)
        if run([sdk / 'scpp', 'run', app], sdk) != 'ready':
            raise RuntimeError('Expected public filesystem and clock services')

    recover()
    for name in [r'\datetime\ClockSample', 'FilePinState', 'FileLockState']:
        main.write_text(f'$owner {name};')
        run([sdk / 'scpp', 'check', app], sdk, f'{main}:1:8: Unknown or unsupported type: {name}')
    for name, args in [('filesystem_pin_host_open', '"input"'), ('filesystem_pin_host_close', '1'),
                       ('filesystem_lock_host_apply', '1, 2'), ('filesystem_lock_host_close', '1')]:
        main.write_text(f'{name}({args});')
        run([sdk / 'scpp', 'check', app], sdk, f'{main}:1:1: Unknown function: {name}')
    main.write_text('use function filesystem_lock_host_open as raw; raw("input", 0);')
    run([sdk / 'scpp', 'check', app], sdk, f'{main}:1:1: Unknown function import: filesystem_lock_host_open')
    recover()
    print('Private record, descriptor owners, raw operations and alias denied with both modules granted')


def filesystem(sdk):
    descriptor = sdk / 'compiler/metadata/installed-target.json'
    original = descriptor.read_bytes()
    target = json.loads(original)
    binding = target['services']['filesystem']
    path = sdk / 'runtime_2/platform' / binding['catalog']
    source = path.read_bytes()
    selection = sdk / 'runtime_2/filesystem/module.json'
    archive, = (selection.parent / json.loads(selection.read_bytes())['publication']).glob('*.a')
    products = [selection, archive, sdk / 'runtime_2/module.json']
    previous = [p.read_bytes() for p in products]
    publish = ['php', 'publish_filesystem.php', '--activate']
    for case, message in [
        ('digest', 'Incompatible SDK service catalog for filesystem'),
        ('revision', 'Unsupported SDK service target for filesystem'),
        ('triple', 'Unsupported SDK service target for filesystem'),
        ('mode_bytes', 'Incompatible SDK facts for filesystem_status'),
        ('stat_bytes', 'Incompatible SDK facts for filesystem_status'),
    ]:
        catalog = json.loads(source)
        rows = catalog['targets']
        if case == 'revision':
            catalog['revision'] += 1
        elif case == 'triple':
            del rows[target['triple']]
        elif case != 'digest':
            rows[target['triple']]['filesystem_status'][case] *= 2
        try:
            path.write_text(json.dumps(catalog))
            # Only the first case exercises stale bytes. The rest reach the semantic checks.
            if case != 'digest':
                binding['sha256'] = sha256(path.read_bytes()).hexdigest()
                descriptor.write_text(json.dumps(target))
            run(publish, sdk, message)
            if [p.read_bytes() for p in products] != previous:
                raise RuntimeError(f'{case} changed the selected filesystem publication')
        finally:
            descriptor.write_bytes(original)
            path.write_bytes(source)
    run(publish, sdk)
    if [p.read_bytes() for p in products] != previous:
        raise RuntimeError('Failed to restore the same filesystem publication')
    print('Stale digest, catalog revision, missing triple and wrong filesystem widths rejected, selection preserved')


def streams(work):
    # Validate the actual Windows stream signatures without requiring a Windows linker or runner.
    metadata = work / 'compiler/metadata'
    platform = work / 'runtime_2/platform/windows'
    metadata.mkdir(parents=True)
    platform.mkdir(parents=True)
    windows = ROOT / 'runtime_2/platform/windows'
    shutil.copyfile(ROOT / 'compiler/metadata/sdk_target.php', metadata / 'sdk_target.php')
    descriptor = metadata / 'installed-target.json'
    path = platform / 'io.json'
    original = (windows / 'x86_64.sdk.json').read_bytes()
    source = (windows / 'io.json').read_bytes()
    descriptor.write_bytes(original)
    path.write_bytes(source)
    probe = ['php', '-r', r"""
require 'compiler/metadata/sdk_target.php';
use scpp\compiler\Sdk_Target;
try {
    Sdk_Target::service('io', ['triple' => Sdk_Target::descriptor()['triple']]);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
"""]
    run(probe, work)
    for role in ['io_tell', 'io_seek']:
        target = json.loads(original)
        catalog = json.loads(source)
        signature = catalog['targets'][target['triple']]['external'][role]
        if role == 'io_tell':
            signature[1] = 'i32'
        else:
            signature[2][1] = 'i32'
        path.write_text(json.dumps(catalog))
        target['services']['io']['sha256'] = sha256(path.read_bytes()).hexdigest()
        descriptor.write_text(json.dumps(target))
        run(probe, work, 'Invalid SDK stream binding for ' + role)
    descriptor.write_bytes(original)
    path.write_bytes(source)
    run(probe, work)
    print('Windows stream return and argument width mismatches rejected, original bindings accepted')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        root = Path(directory)
        streams(root / 'stream')
        sdk = root / 'sdk'
        run(['bash', 'runtime_2/stage.sh', sdk], ROOT)
        run(['php', 'compiler/metadata/publish.php', sdk / 'compiler/generated'], sdk)
        run(['php', 'publish_text.php'], sdk)
        for module in ['datetime_utc', 'datetime_clock', 'filesystem']:
            run(['php', f'publish_{module}.php', '--activate'], sdk)
        filesystem(sdk)
        application(sdk, root / 'app')
