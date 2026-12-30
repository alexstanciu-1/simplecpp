"""Collect one installed Homebrew keg's PCRE2-8 archive, public header and license."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def capture(keg, work):
    work.mkdir()
    notice = next((p for p in (keg / 'LICENCE', keg / 'LICENSE', keg / 'COPYING',
                               keg / 'share/doc/pcre2/LICENCE', keg / 'share/doc/pcre2/LICENSE')
                   if p.is_file()), None)
    if notice is None:
        raise SystemExit(f'No PCRE2 license in {keg}: {sorted(keg.iterdir())}')
    receipt = {'origin': f'Homebrew pcre2 {keg.name}'}
    for role, source in [('archive', keg / 'lib/libpcre2-8.a'), ('header', keg / 'include/pcre2.h'),
                         ('notice', notice)]:
        if not source.resolve(strict=True).is_relative_to(keg) or not source.stat().st_size:
            raise SystemExit(f'Invalid PCRE2 {role} in {keg}')
        target = work / source.name
        shutil.copyfile(source, target)
        receipt[role] = dict(path=source.name, sha256=digest(target))
    (work / 'input.json').write_text(json.dumps(receipt, indent=2) + '\n')
    print(json.dumps(receipt), flush=True)


def verify(sdk, work):
    receipt = json.loads((work / 'input.json').read_text())
    root = sdk / 'runtime_2/regex'
    generation = root / json.loads((root / 'module.json').read_text())['publication']
    expected = dict(format='runtime-2-pcre2-notice-v1', origin=receipt['origin'],
                    archive_sha256=receipt['archive']['sha256'], notice_sha256=receipt['notice']['sha256'])
    for file, pin in [('LICENSE.pcre2.txt', expected['notice_sha256']),
                      (expected['archive_sha256'] + '.a', expected['archive_sha256'])]:
        if digest(generation / file) != pin:
            raise SystemExit(f'Installed PCRE2 bytes differ for {file}')
    if json.loads((generation / 'pcre2-notice.json').read_text()) != expected:
        raise SystemExit('Installed PCRE2 origin or notice differs from the selected input')
    print('PCRE2 installed archive and license verified')


if __name__ == '__main__':
    if len(sys.argv) == 2:
        prefix = subprocess.check_output(['brew', '--prefix', 'pcre2'], text=True).strip()
        capture(Path(prefix).resolve(strict=True), Path(sys.argv[1]))
    else:
        verify(Path(sys.argv[1]), Path(sys.argv[2]))
