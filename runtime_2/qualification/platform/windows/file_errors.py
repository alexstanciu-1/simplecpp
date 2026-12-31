"""Check installed Windows file operations against native sharing and byte-range locks."""

import argparse
import ctypes
from ctypes import wintypes
import json
import msvcrt
from pathlib import Path
import subprocess
import tempfile


def verify(sdk, work, flags):
    app = work/'app'
    app.mkdir()
    (app/'main.phs').write_bytes(Path(__file__).with_suffix('.phs').read_bytes())
    (app/'module.json').write_text(json.dumps(dict(name='file_errors', general_api=True, sources=['main.phs'],
                                                 dependencies={'runtime': {'modules': ['filesystem']}})))
    command = ['php.exe', '-n', sdk/'scpp', 'build', app, *flags]
    program = Path(subprocess.check_output(command, cwd=sdk, timeout=30).decode().strip())
    assert program.is_absolute() and program.is_file(), program
    files = work/'files'
    files.mkdir()
    path = files/'target'
    original = b'original' * 4096
    path.write_bytes(original)

    payload = b'A\0B\n' * 5000

    def test(lock):
        expected = b'fs_stage: cannot reserve file|3|missing\n'
        if lock == 'exclusive':
            expected += b'fs_get: cannot open file|32|denied\nfs_put: cannot open file|32|denied\n'
        elif lock in ('first', 'later'):
            expected += b'fs_get: cannot read file|33|denied\n'
            expected += b'fs_put: cannot write complete file|33|denied\n' * (2 if lock == 'first' else 1)
        expected += (b'fs_get: path contains a NUL byte|ordinary\nfs_put: path contains a NUL byte|ordinary\n'
                     b'fs_stage: invalid directory|ordinary\nfs_get: cannot open file|2|missing\nretry ok\n')
        child = subprocess.run([program, path, files, lock], cwd=work, capture_output=True, timeout=10)
        assert (child.returncode, child.stdout, child.stderr) == (0, expected, b""), child
        staged, = files.glob('.scpp-stage-*')
        assert staged.read_bytes() == (payload if lock != 'none' else b'')
        staged.unlink()

    kernel = ctypes.WinDLL('kernel32', use_last_error=True)
    create = kernel.CreateFileW
    create.argtypes = [wintypes.LPCWSTR, wintypes.DWORD, wintypes.DWORD, wintypes.LPVOID,
                       wintypes.DWORD, wintypes.DWORD, wintypes.HANDLE]
    create.restype = wintypes.HANDLE
    kernel.CloseHandle.argtypes = [wintypes.HANDLE]
    handle = create(str(path), 0x80000000, 0, None, 3, 0, None)
    if handle == wintypes.HANDLE(-1).value:
        raise ctypes.WinError(ctypes.get_last_error())
    try:
        test('exclusive')
    finally:
        if not kernel.CloseHandle(handle):
            raise ctypes.WinError(ctypes.get_last_error())
    assert path.read_bytes() == original
    for offset, label in [(0, 'first'), (8192, 'later')]:
        path.write_bytes(original)
        with path.open('r+b', buffering=0) as owner:
            owner.seek(offset)
            msvcrt.locking(owner.fileno(), msvcrt.LK_NBLCK, 1)
            try:
                test(label)
            finally:
                owner.seek(offset)
                msvcrt.locking(owner.fileno(), msvcrt.LK_UNLCK, 1)
        test('none')
        assert path.read_bytes() == payload
    assert list(files.iterdir()) == [path]


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    sdk = parser.parse_args().sdk.resolve()
    for flags in ([], ['--release']):
        with tempfile.TemporaryDirectory() as scratch:
            verify(sdk, Path(scratch), flags)
    print('Windows file errors, sentinels, reservations and retries passed in Debug and Release')
