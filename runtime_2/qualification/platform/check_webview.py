"""Run an installed platform/WebView capability transition in each build mode."""
import json
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile


def check(sdk, work):
    wide = 'webview' in json.loads((sdk / 'runtime_2/module.json').read_bytes())['modules']
    launcher = ['php', '-n', sdk / 'scpp'] if os.name == 'nt' else [sdk / 'scpp']
    app = work / 'view'
    shutil.copytree(Path(__file__).with_name('webview'), app)
    env = os.environ.copy()
    if wide and sys.platform == 'linux':
        for name in ['DISPLAY', 'WAYLAND_DISPLAY']:
            env.pop(name, None)
    if not wide or sys.platform == 'linux':
        probe = work / 'probe'
        probe.mkdir()
        (probe / 'module.json').write_text(json.dumps({'name': 'probe', 'sources': ['main.phs'],
            'dependencies': {'runtime': {'modules': ['platform']}}}))
        state = 'Unavailable' if wide else 'NotInSdk'
        (probe / 'main.phs').write_text(
            f'if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::{state}) return 1; echo "ok";')
        for flags in [[], ['--release']]:
            result = subprocess.check_output([*launcher, 'run', probe, *flags], env=env, timeout=60)
            if result != b'ok':
                raise RuntimeError(result)
        print(state, 'verified in both modes')
    if wide:
        for flags in [[], ['--release']]:
            result = subprocess.check_output([*launcher, 'run', app, *flags], timeout=60)
            if result != b'attached and detached':
                raise RuntimeError(result)
        print('NeedsHost, Available, failed duplicate attach, NeedsHost verified in both modes')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(sys.argv[1]).resolve(), Path(work))
