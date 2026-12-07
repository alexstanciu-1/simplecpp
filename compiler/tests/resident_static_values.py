"""Warm task and ownership-header caches must reproduce cold emission across edits."""
import os
from pathlib import Path
import subprocess
import tempfile

from app_namespace_native import ROOT, artifacts, invoke


def compiler(app, output, errors):
    return subprocess.Popen(['php', ROOT / 'compiler/tests/incremental_executable.php', app, output],
                           stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=errors,
                           text=True, env={**os.environ, 'XDEBUG_MODE': 'off'})


def compile_once(process):
    report = invoke(process)
    assert 'error' not in report, report


def verify(work):
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    main = app / 'main.phs'
    template = (ROOT / 'tools/api_generator/templates/ownership/application_handles.cpp.tpl').read_bytes()
    header = Path('units/support/application_handles.hpp')
    model = app / 'model.phs'
    original = '<?php\nasync function readValue():int {return 1;} $m=model(); return 8;'
    string_task = '<?php\nasync function readValue():string {return "ok";} return 8;'
    revisions = ['return 8;', original, string_task, original]
    warning = f'{main}:1:1: warning: the <?php opening tag is deprecated; remove it\n'
    output = work / 'resident'
    with tempfile.TemporaryFile(mode='w+') as errors, compiler(app, output, errors) as resident:
        try:
            for i, revision in enumerate(revisions):
                if revision == original:
                    model.write_text('class Model {} function model():Model {return new Model();}')
                else:
                    model.unlink(missing_ok=True)
                main.write_text(revision)
                compile_once(resident)
                cold_output = work / f'cold-{i}'
                with tempfile.TemporaryFile(mode='w+') as cold_errors, compiler(app, cold_output, cold_errors) as cold:
                    compile_once(cold)
                    cold.stdin.close()
                    assert cold.wait() == 0
                    cold_errors.seek(0)
                    assert cold_errors.read() == (warning if i else '')
                files = artifacts(output)
                assert files == artifacts(cold_output), i
                tasks = {p for p in files if p.name.startswith('scpp_async_task_') and p.suffix == '.hpp'}
                if i == 0:
                    assert not tasks and header not in files
                elif i == 2:
                    assert len(tasks) == 1 and tasks.isdisjoint(int_tasks) and header not in files, tasks
                else:
                    assert header in files, list(files)
                    assert len(tasks) == 1 and files[header] == template
                    if i == 1:
                        int_tasks = tasks
                        initial_output = files
                    else:
                        assert files == initial_output
        finally:
            resident.stdin.close()
        assert resident.wait() == 0
        errors.seek(0)
        assert errors.read() == warning


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-static-values-') as tmp:
        verify(Path(tmp))
