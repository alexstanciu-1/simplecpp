"""Check an installed Windows SDK's UTF-8 CLI, environment and manifest link inputs."""

import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def verify(sdk, work):
    app = work / 'text app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"consumer","general_api":true,"entry":"main.phs","sources":["main.phs"]}')
    (app / 'main.phs').write_text('''$args vector<string> = cli_arguments();
if (cli_argument_count() !== 2 || $args[1] !== "é日😀") return 1;
$value string = "";
take($value, $found) = getenv("SCPP_UTF8");
if (!$found) return 2;
echo $value;
return 0;
''', encoding='utf-8')
    manifest = sdk / 'runtime_2/platform/windows/utf8.manifest'
    digest = hashlib.sha256(manifest.read_bytes()).hexdigest()
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        command = ['php', '-n', sdk / 'scpp', 'build', *flags, app]
        program = Path(os.fsdecode(subprocess.check_output(command, timeout=90).strip()))
        generated = app / '.scpp' / profile
        records = list(generated.rglob('build.json'))
        assert len(records) == 1, records
        plan = json.loads(records[0].read_bytes())['plan']
        assert (manifest, digest) in [(Path(p), h) for p, h in plan['inputs']], plan['inputs']
        value = 'ok:😀日é'
        result = subprocess.run([program, 'é日😀'], env=dict(os.environ, SCPP_UTF8=value),
                                capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, value.encode(), b''), result
        print(f'{profile} passed UTF-8 argv, getenv and manifest link digest')


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Use native Windows Python with assertions enabled')
    with tempfile.TemporaryDirectory() as root:
        verify(Path(sys.argv[1]).resolve(), Path(root))
