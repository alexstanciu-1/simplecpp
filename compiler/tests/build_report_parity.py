"""Compare complete build-report bytes with a separate compiler on identical input and output paths."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
FACTS = ROOT / 'build/clang/native-layout/facts.json'


def exercise(root, stage):
    stage.mkdir()
    app = stage/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    main = app/'main.phs'
    main.write_text('return helper();')
    (app/'helper.phs').write_text('function helper():int { return 7; }')
    bundle = stage/'bundle'
    # Both real CLI paths take the same deterministic duration for the two timed operations.
    clock = stage/'clock.php'
    clock.write_text('<?php namespace scpp\\compiler; function hrtime(bool $number): int '
                     '{ static $ns = 0; return $ns += 1250000; }')
    cli = ['php', '-d', f'auto_prepend_file={clock}', root/'compiler/main.php']
    observations = {}

    def check(label, command, status=0, **env):
        p = subprocess.run(command, env={**os.environ, **env}, capture_output=True, timeout=30)
        assert p.returncode == status, (label, p.stdout, p.stderr)
        observations[label] = (p.stdout, p.stderr, p.returncode)
        return p.stdout

    project = [*cli, 'project', app, FACTS, bundle]
    check('cold', project)
    assert 'changes' not in json.loads(check('warm', project))
    assert json.loads(check('force', [*project, '--force']))['changes'] == {}
    check('program', [*cli, 'program', app, 'main.phs', FACTS, bundle,
                      'php', 'main.phs', 'php', 'helper.phs'])
    driver = stage/'driver'
    driver.write_text('#!/bin/sh\necho stdout-proof\necho stderr-proof >&2\nexit "$TEST_EXIT"\n')
    driver.chmod(0o755)
    config = stage/'config.json'
    config.write_text(json.dumps(dict(cxx='clang++', ninja=str(driver), flags=['-std=c++23'])))
    for code in (0, 7):
        row = json.loads(check(f'native-{code}', [*cli, 'build', app, FACTS, bundle, stage/'native', config],
                               int(code != 0), TEST_EXIT=str(code)))['native']
        assert row['exit_code'] == code and ('executable' in row) == (code == 0)
        assert row['native_ms'] == row['qualification_ms'] == 1.25
    main.write_text('return missing();')
    check('diagnostic', [*project, '--diagnostics=json'], 1)
    main.write_text('return helper();')
    check('php-views', ['php', ROOT/'compiler/tests/build_report_views.php', root/'compiler',
                        app, stage/'views', FACTS])
    return observations


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        stage = Path(tmp)/'same'
        baseline = exercise(Path(sys.argv[1]).resolve(), stage)
        shutil.rmtree(stage)
        current = exercise(ROOT, stage)
        for label in baseline:
            assert current[label] == baseline[label], (label, current[label], baseline[label])
        print('Matched raw stdout, stderr and status for', ', '.join(current))
