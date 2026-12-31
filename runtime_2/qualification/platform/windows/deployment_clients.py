"""Produce deployment audit images with the private pack on a Windows builder."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

from installed import core, wide
from process import run


def headers(sdk, work):
    bootstrap = r"""
namespace scpp\compiler;
$root = $argv[1] . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/native_build.php";
require_once "$root/metadata/sdk_target.php";
echo json_encode(Sdk_Target::driver_flags(true), JSON_THROW_ON_ERROR);
"""
    tools = sdk / 'host-tools/bin'
    flags = json.loads(run([tools / 'php.exe', '-n', '-r', bootstrap, sdk], work))
    definitions = [flag for flag in flags if flag.startswith('-D')]
    prompt = subprocess.check_output([tools / 'php.exe', '-n', '-r', bootstrap, sdk],
                                     cwd=work, env={**os.environ, 'INCLUDE': str(work)}, timeout=30)
    assert [flag for flag in json.loads(prompt) if flag.startswith('-D')] == definitions
    source = b'''#include <windows.h>
_Static_assert(WINVER == 0x0A00 && _WIN32_WINNT == _WIN32_WINNT_WIN10, "Windows 10");
_Static_assert(NTDDI_VERSION == NTDDI_WIN10_VB, "19041 declarations");
'''
    subprocess.run([tools / 'clang.exe', *flags, '-x', 'c', '-std=c17', '-Werror', '-fsyntax-only', '-'],
                   cwd=work, input=source, check=True, timeout=30)
    print('Windows 10 VB header declarations verified')


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    sdk, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
    work.mkdir()
    headers(sdk, work)
    os.environ['SCPP_TEST_READOBJ'] = shutil.which('llvm-readobj.exe')
    os.environ['PATH'] = str(Path(os.environ['SystemRoot']) / 'System32')
    if json.loads((sdk / 'host-tools/manifest.json').read_bytes())['profile'] == 'wide':
        wide(sdk, work)
    else:
        core(work, [sdk / 'scpp.cmd'])
