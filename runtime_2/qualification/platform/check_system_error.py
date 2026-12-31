"""A failed installed lock open preserves the native code, message and prior output."""
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


def locked_pin(launch, work):
    import msvcrt

    client = work/'locked pin'
    client.mkdir()
    (client/'module.json').write_text('{"name":"locked_pin","general_api":true,"dependencies":{"runtime":{"modules":["filesystem"]}}}')
    (client/'main.phs').write_text("""
$args = cli_arguments();
$pin file_pin_handle = fs_pin_open($args[1]);
$alias = $pin;
$out = "prior";
take($out, $error, $ok) = fs_pin_read($alias);
if ($args[2] === "retry") {
    if (!$ok || $out !== "contents") { return 1; }
    return 0;
}
if ($ok || $out !== "prior" || !fs_pin_present($pin)) { return 2; }
take($out, $read_error, $read_ok) = fs_get($args[1]);
if ($read_ok || $out !== "prior") { return 4; }
try { throw $read_error; }
catch (SystemException $failure) {
    if ($failure->domain !== SystemErrorDomain::Win32 || $failure->native_code !== 33
        || $failure->get_message() !== "fs_get: cannot read file") { return 5; }
}
$stamp file_stamp = fs_file_stamp($args[1]);
take($out, $snapshot_error, $snapshot_ok) = fs_read_snapshot($args[1], $stamp->mtime, $stamp->size);
if ($snapshot_ok || $out !== "prior") { return 6; }
try { throw $snapshot_error; }
catch (SystemException $failure) {
    if ($failure->domain !== SystemErrorDomain::Win32 || $failure->native_code !== 33
        || $failure->get_message() !== "fs_read_snapshot: read failed") { return 7; }
}
take($out, $stale, $matched) = fs_read_snapshot($args[1], $stamp->mtime, $stamp->size + 1);
if ($matched || $out !== "prior") { return 8; }
try { throw $stale; }
catch (SystemException $unexpected) { return 9; }
catch (Exception $expected) {
    if ($expected->get_message() !== "fs_read_snapshot: initial metadata mismatch") { return 10; }
}
try { throw $error; }
catch (SystemException $failure) {
    if ($failure->domain !== SystemErrorDomain::Win32 || $failure->native_code !== 33
        || $failure->status !== SystemStatus::IoError || !str_contains($failure->get_message(), "pin read: ")) { return 3; }
}
""")
    path = work/'locked.bin'
    path.write_bytes(b'contents')
    for flags in [[], ['--release']]:
        exe = os.fsdecode(subprocess.check_output([*launch, 'build', client, *flags], timeout=60).strip())
        with path.open('r+b') as held:
            msvcrt.locking(held.fileno(), msvcrt.LK_NBLCK, 1)
            try:
                subprocess.run([exe, path, 'busy'], check=True, timeout=15)
            finally:
                msvcrt.locking(held.fileno(), msvcrt.LK_UNLCK, 1)
        subprocess.run([exe, path, 'retry'], check=True, timeout=15)
    print('Win32 locked pin, byte and snapshot reads retained code 33 and prior output, stale metadata stayed ordinary')


def check(sdk, work):
    app = work / 'client'
    shutil.copytree(Path(__file__).with_name('system_error'), app)
    launch = ['php', '-n', sdk / 'scpp'] if sys.platform == 'win32' else [sdk / 'scpp']
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        path = work / mode
        command = [*launch, 'run', app, *flags, '--', path]
        expected = b'finally|lock open: ' + os.strerror(2).encode() + b'|Exception'
        def verify():
            result = subprocess.run(command, capture_output=True, timeout=60)
            if (result.returncode, result.stdout, result.stderr) != (0, expected, b''):
                raise RuntimeError(result)
            path.unlink()

        verify()
        if mode == 'debug':
            declaration = sdk / 'runtime_2/platform/system_error.phs'
            original = declaration.read_bytes()
            try:
                declaration.write_bytes(original + b' ')
                result = subprocess.run(command, capture_output=True, timeout=60)
                if not result.returncode or b'Incompatible SDK system error declaration' not in result.stderr or path.exists():
                    raise RuntimeError(result)
            finally:
                declaration.write_bytes(original)
            verify()
        print(mode, 'typed filesystem metadata, read, write, stage and lock errors, message, prior output, missing pin and contention passed', flush=True)

    if sys.platform == 'win32':
        locked_pin(launch, work)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(sys.argv[1]).resolve(), Path(work))
