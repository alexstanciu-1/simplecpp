"""Cross-check installed target projection archive indices and reject incorrect members."""

import json
from pathlib import Path
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]
TARGETS = ['compiler/metadata/linux-x86_64.sdk.json', 'runtime_2/platform/windows/x86_64.sdk.json',
           'runtime_2/platform/apple/arm64.sdk.json']
VERIFY = '''require "types/library_projection.php";
scpp\\compiler\\Library_Projection::verify_archive($argv[1], ["test"=>$argv[2]]);'''


def verify(work):
    (work / 'types').mkdir()
    (work / 'metadata').mkdir()
    for name in ['types/library_projection.php', 'metadata/sdk_target.php']:
        shutil.copyfile(ROOT / 'compiler' / name, work / name)
    clang = shutil.which('clang-18') or 'clang'
    ar = shutil.which('llvm-ar-18') or 'llvm-ar'
    for descriptor in TARGETS:
        settings = json.loads((ROOT / descriptor).read_bytes())
        name = settings['id']
        source = work / (name + '.o')
        subprocess.run([clang, '--target=' + settings['triple'], '-x', 'c', '-', '-c', '-o', source],
                       check=True, input=b'int fn_example(void) { return 7; }')
        subprocess.run([ar, 'rcs', work / (name + '.a'), source], check=True)

    def test(path, symbol, success):
        result = subprocess.run(['php', '-r', VERIFY, path, symbol], cwd=work, capture_output=True)
        assert (result.returncode == 0) == success, result
        if not success:
            assert b'Invalid Runtime 2 readonly projection' in result.stderr, result

    for descriptor in TARGETS:
        settings = json.loads((ROOT / descriptor).read_bytes())
        shutil.copyfile(ROOT / descriptor, work / 'metadata/installed-target.json')
        archive = work / (settings['id'] + '.a')
        for path in work.glob('*.a'):
            test(path, 'example', path == archive)
        test(archive, 'missing', False)
        data = bytearray(archive.read_bytes())
        obj = archive.with_suffix('.o').read_bytes()
        offset = data.index(obj)
        machine = {'macho': 4, 'coff': 0, 'elf': 18}[settings['object']['format']]
        data[offset + machine] ^= 1
        (work / 'changed').write_bytes(data)
        test(work / 'changed', 'example', False)
        print(settings['id'], 'matched archive, rejected wrong format, missing binding and wrong machine')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        verify(Path(directory))
