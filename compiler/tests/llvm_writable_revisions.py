"""Run shared source fixtures through the resident native LLVM build."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys

from extends_native import source_edit
from source_suffix import source_suffix


def memcheck_prefix(work):
    """Optionally execute each published revision under Memcheck, preserving its stdout/stderr oracle."""
    if "--memcheck" not in sys.argv:
        return ()
    sys.argv.remove("--memcheck")
    return ["valgrind", "--quiet", "--leak-check=full", "--errors-for-leak-kinds=definite,indirect,possible",
            "--error-exitcode=97", f"--log-file={work}/memcheck-%p.log"]


def guard(work, flavor, label, source, error, *, expected_stdout=b'', exception_type='std::exception', executable_prefix=()):
    """Check the executable's uncaught error, including effects before the exception."""
    directory = work / label
    directory.mkdir()
    revisions(directory, flavor, {'main': source}, [(None, None, (1, expected_stdout, (error + '\n').encode()))], executable_prefix=executable_prefix)


def revisions(work, flavor, sources, edits, *, rebuilt=None, support_sources=None, restart_before=(), unaffected_source=None, unaffected_revisions=None, runtime_modules=(), executable_prefix=()):
    _, scope, php, clang, facts, archive, worker = sys.argv[1:]
    if scope == 'single-unit' and len(sources) != 1:
        return
    app = work / flavor
    app.mkdir()
    suffix = '.' + source_suffix(flavor)
    manifest = {'entry': 'main' + suffix}
    if runtime_modules:
        manifest['dependencies'] = {'runtime': {'modules': list(runtime_modules)}}
    (app / 'module.json').write_text(json.dumps(manifest))
    for name, text in (support_sources or {}).items():
        source_edit(app / name, text)
    for name, text in sources.items():
        source_edit(app / (name + suffix), text)
    compiler = Path(__file__).resolve().parents[1]
    command = [sys.executable, compiler / 'tools/llvm/native_build.py', work / (flavor + '-ir'), work / (flavor + '-native'), archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']
    last_binary = None
    boundaries = [0, *restart_before, len(edits)]
    for start, end in zip(boundaries, boundaries[1:]):
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                for index, (name, text, expected) in enumerate(edits[start:end], start):
                    if name:
                        path = app / (name + suffix)
                        if text is None:
                            path.unlink()
                        else:
                            source_edit(path, text)
                    process.stdin.write('build\n')
                    process.stdin.flush()
                    report = json.loads(process.stdout.readline())
                    if expected is None or isinstance(expected, str):
                        assert 'error' in report, report
                        if expected is not None:
                            assert expected in report['error'], report
                        if last_binary is not None:
                            exe, digest = last_binary
                            assert hashlib.sha256(exe.read_bytes()).digest() == digest
                        continue
                    assert 'error' not in report, (work, report)
                    if index and unaffected_source is not None and (unaffected_revisions is None or index in unaffected_revisions):
                        assert all(Path(key).name != unaffected_source for key in report['objects']), (index, report['objects'])
                    if rebuilt is not None and index in rebuilt:
                        units = rebuilt[index]
                        assert {Path(key).stem for key in report['objects']} == set(units), (index, units, report['objects'])
                        assert (report['compiled_objects'], report['linked']) == (len(units), bool(units)), report
                    exe = Path(report['executable'])
                    last_binary = exe, hashlib.sha256(exe.read_bytes()).digest()
                    run = subprocess.run([*executable_prefix, report['executable']], capture_output=True, timeout=30 if executable_prefix else 5)
                    outcome = (8, expected, b'') if isinstance(expected, bytes) else expected
                    assert (run.returncode, run.stdout, run.stderr) == outcome, (work, run, outcome)
            finally:
                process.stdin.close()
        assert process.returncode == 0
