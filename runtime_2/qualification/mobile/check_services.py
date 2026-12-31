"""Exercise the installed native observation boundary in an isolated publisher copy."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]


def check(work):
    staged = work / 'runtime_2/qualification/mobile'
    shutil.copytree(HERE, staged)
    for folder in ['compiler', 'tools/api_generator', 'runtime_2/collections', 'runtime_2/string', 'runtime_2/platform']:
        shutil.copytree(ROOT / folder, work / folder, ignore=shutil.ignore_patterns('tests', 'docs', 'generated'))
    for name in ['module.json', 'numeric.module.json', 'publish_text.php']:
        shutil.copyfile(ROOT / 'runtime_2' / name, work / 'runtime_2' / name)

    def publish(name, message=None):
        output = work / name
        proc = subprocess.run([sys.executable, '-B', staged / 'publish.py', 'linux-x86_64', output],
                              text=True, capture_output=True, timeout=60)
        if message is None:
            if proc.returncode:
                raise RuntimeError(proc.stderr)
        elif proc.returncode == 0 or message not in proc.stderr or output.exists():
            raise RuntimeError(f'{name} failed to reject cleanly: {proc.stderr}')
        return output

    sdk = publish('consumer')
    subprocess.run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-I', sdk, staged / 'check_host.c',
                    sdk / 'libscpp_embedded_smoke_v1.a', '-o', work / 'host'], check=True)
    subprocess.run([work / 'host'], check=True)
    source = staged / 'smoke.phs'
    original = source.read_text()
    source.write_text('use function scpp\\native\\platform\\observed_os as from_app;\n' +
                      original.replace('$info = platform_info();', '$info = platform_info(); echo from_app();'))
    publish('unauthorized', 'Unknown function import: scpp\\native\\platform\\observed_os')
    source.write_text(original)
    metadata = work / 'runtime_2/platform/observation.json'
    row = json.loads(metadata.read_bytes())
    row['calls']['observed_os'][1] = 'i32'
    metadata.write_text(json.dumps(row))
    publish('incompatible', 'Invalid native observation binding')
    print('Private unit and signature checks passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(work))
