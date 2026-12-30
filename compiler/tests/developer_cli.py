"""Fast public command and output ownership checks without a configured SDK."""
import json
from pathlib import Path
import subprocess
import tempfile

LAUNCHER = Path(__file__).resolve().parents[2] / 'scpp'


def test(root):
    def cli(*args, status=0):
        result = subprocess.run([LAUNCHER, *args], cwd=root, text=True, capture_output=True)
        assert result.returncode == status, result
        return result

    assert 'LLVM' in cli('--version').stdout
    assert 'scpp test' in cli('--help').stdout
    usage = cli('run', '--bad', '--diagnostics=json', status=2)
    assert json.loads(usage.stderr)['diagnostics'][0]['severity'] == 'error'
    cli('new', 'hello')
    project = root / 'hello'
    initial = (project / 'main.phs').read_bytes()
    cli('new', 'hello', status=1)
    assert initial == (project / 'main.phs').read_bytes()
    assert (project / 'tests/module.json').is_file()
    foreign = project / '.scpp/debug/compiler'
    foreign.mkdir(parents=True)
    (foreign / 'keep').touch()
    target = root / 'owned-elsewhere'
    target.mkdir()
    (target / '.scpp-owned').touch()
    (project / '.scpp/release').symlink_to(root, target_is_directory=True)
    (root / 'compiler').symlink_to(target, target_is_directory=True)
    cli('clean', project)
    assert (target / '.scpp-owned').is_file() and (foreign / 'keep').is_file()


if __name__ == '__main__':
    if not __debug__:
        raise SystemExit('Run with assertions enabled')
    with tempfile.TemporaryDirectory() as work:
        test(Path(work))
