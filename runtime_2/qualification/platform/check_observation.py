"""Exercise the platform module through the installed launcher on a disposable native SDK."""
import json
from pathlib import Path
import platform
import subprocess
import sys
import tempfile


def check(sdk, app):
    os_name = {'Linux': 'Linux', 'Darwin': 'MacOS', 'Windows': 'Windows'}[platform.system()]
    cpu = {'x86_64': 'X86_64', 'amd64': 'X86_64', 'arm64': 'Arm64', 'aarch64': 'Arm64'}[platform.machine().lower()]
    version = {'Linux': platform.release, 'Darwin': lambda: platform.mac_ver()[0],
               'Windows': lambda: '.'.join(map(str, sys.getwindowsversion()[:3]))}[platform.system()]()
    launch = ['php', '-n', sdk / 'scpp'] if sys.platform == 'win32' else [sdk / 'scpp']
    (app / 'module.json').write_text(json.dumps({
        'name': 'observation', 'sources': ['main.phs', 'consumer.phs'],
        'dependencies': {'runtime': {'modules': ['platform']}},
    }))
    main = app / 'main.phs'
    main.write_text('if (!matches()) return 1; echo "observed";')
    (app / 'consumer.phs').write_text(f'''function matches(): bool {{
        $info = platform_info();
        return $info->os === RuntimePlatformOs::{os_name}
            && ($info->os_version ?? "") === {json.dumps(version)}
            && $info->architecture === RuntimePlatformArchitecture::{cpu};
    }}''')

    def run(*flags, error=None):
        proc = subprocess.run([*launch, 'run', app, *flags], capture_output=True, timeout=60)
        if error is None:
            if (proc.returncode, proc.stdout, proc.stderr) != (0, b'observed', b''):
                raise RuntimeError(proc)
        elif not proc.returncode or error not in proc.stderr or proc.stdout:
            raise RuntimeError(proc)

    run()
    run('--release')
    original = main.read_bytes()
    main.write_text('use function scpp\\native\\platform\\observed_os as direct; echo direct();')
    run(error=b'Unknown function import')
    main.write_bytes(original)
    run()
    for name in ['observation.json', 'observation.phs', 'observation.h', 'observation.a']:
        path = sdk / 'runtime_2/platform' / name
        before = path.read_bytes()
        try:
            path.write_bytes(before + b' ')
            run(error=b'Incompatible SDK source service')
        finally:
            path.write_bytes(before)
        run()
    print(os_name, version, cpu, 'both modes, private access, changed inputs and recovery passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(sys.argv[1]).resolve(), Path(work))
