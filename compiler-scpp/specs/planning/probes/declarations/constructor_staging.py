"""Check constructor completion through the declaration probe and real preparation."""
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

probe = Path(__file__).with_name('whole.php').resolve()
repo = probe.parents[5]
with TemporaryDirectory() as directory:
    work = Path(directory)
    (work / 'compiler').symlink_to(repo / 'compiler', target_is_directory=True)
    (work / 'build').symlink_to(repo / 'build', target_is_directory=True)
    mirror = work / 'compiler-scpp'
    mirror.mkdir()
    for name, body, missing in [
        ('throws', 'throw new \\Exception("Declaration stub");', False),
        ('initialized', '$this->value = 7;', False),
        ('partial', 'if ($fail) { $this->value = 7; }', True),
        ('returns', 'return;', True),
        ('conditional', 'if ($fail) { throw new \\Exception("Declaration stub"); }', True),
    ]:
        source = f'''class Example {{
    public readonly int $value;
    public function __construct(bool $fail) {{ {body} }}
}}
return 8;'''
        (mirror / 'main.phs').write_text(source)
        run = subprocess.run(['php', probe, name], cwd=work, capture_output=True, text=True)
        result = json.loads((work / name / 'preparation.json').read_text())
        assert (run.returncode != 0) == missing, (name, result, run.stderr)
        assert list(result) == (['Readonly property is not initialized: value'] if missing else []), (name, result)
        staged = (work / name / 'module/main.phs').read_text()
        assert body in staged, name
print('Constructor initialization, throw and fallthrough controls passed')
