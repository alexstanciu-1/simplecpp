"""Run typed operations against the authored native bundle reservation."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time

from app_namespace_native import invoke, service

root = Path(__file__).resolve().parents[2]


def wait_file(path, process):
    deadline = time.monotonic() + 5
    while not path.exists():
        assert process.poll() is None and time.monotonic() < deadline, path
        time.sleep(.005)


with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    app, out, exe = work/'app', work/'out', work/'reserve'
    app.mkdir()
    (app/'module.json').write_text(json.dumps({
        'general_api': True, 'dependencies': {'runtime': {'modules': ['filesystem']}}
    }))
    source = (root/'compiler-scpp/05_backend/cpp_support/reservation.phs').read_text()
    body = source.split('namespace scpp\\compiler;', 1)[1]
    (app/'reservation.phs').write_text('namespace scpp\\compiler {' + body + '}')
    (app/'main.phs').write_bytes((root/'compiler/tests/fixtures/resource_modules/bundle_reservation.phs').read_bytes())
    compiler = service(app, out)
    try:
        response = invoke(compiler)
        assert 'error' not in response, response
    finally:
        compiler.stdin.close()
        compiler.wait()
    manifest = json.loads((out/'manifest.json').read_text())
    subprocess.run([sys.argv[1], '-std=c++23', '-stdlib=libc++', '-I', root/'runtime/generated/public',
                    *(out/u for u in manifest['translation_units']), *manifest['link_inputs'], '-o', exe], check=True)

    bundle = work/'bundle'
    def run(role, status):
        assert subprocess.run([exe, role, bundle], cwd=work, timeout=5).returncode == status
    run('absent', 0)
    assert not bundle.exists()
    bundle.mkdir()
    os.mkfifo(work/'gate')
    for role in ('return', 'throw'):
        reader = subprocess.Popen([exe, role, bundle], cwd=work, stdin=subprocess.PIPE)
        writer = None
        try:
            wait_file(work/'reader', reader)
            assert (bundle/'.scpp-bundle.lock').is_file()
            writer = subprocess.Popen([exe, 'writer', bundle], cwd=work)
            wait_file(work/'writer', writer)
            assert writer.poll() is None
            (work/'gate').write_text('release')
            wait_file(work/'unwound', reader)
            assert writer.wait(timeout=5) == 19 and reader.poll() is None
            reader.communicate(b'done', timeout=5)
            assert reader.returncode == 0
        finally:
            for process in (reader, writer):
                if process is not None and process.poll() is None:
                    process.kill()
                    process.wait()
        for marker in ('reader', 'writer', 'unwound'):
            (work/marker).unlink()
    run('partition', 17)
    # Exercise the compatibility callbacks too, retaining the thrown exception during reacquisition.
    php = r"""
    use scpp\compiler\Cpp_Bundle;
    require $argv[1];
    $dir = $argv[2];
    $failure = new RuntimeException("reader failed");
    $value = Cpp_Bundle::with_reader($dir, static fn(bool $present) => $present ? 17 : 0);
    if ($value !== 17) exit(1);
    try {
        Cpp_Bundle::with_reader($dir, static fn(bool $present) => throw $failure);
        exit(2);
    } catch (Throwable $error) {
        if ($error !== $failure) exit(3);
    }
    $probe = fopen($dir . "/.scpp-bundle.lock", "r+");
    if (!flock($probe, LOCK_EX | LOCK_NB)) exit(4);
    """
    subprocess.run(['php', '-r', php, root/'compiler/05_backend/cpp_support/bundle.php', bundle],
                   check=True, timeout=5)
    lock_path = bundle/'.scpp-bundle.lock'
    lock_path.unlink()
    lock_path.symlink_to(work/'missing-target')
    run('invalid', 0)
    assert not (work/'missing-target').exists()
