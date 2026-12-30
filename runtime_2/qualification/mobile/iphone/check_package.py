"""Check repeatability, relocation and target rejection using the actual embedded artifacts."""
import json
from pathlib import Path
import shutil
import sys

from package import ARCHIVE, INPUTS, TARGETS, encode, produce, receipt, require, restore, sha


def reject(action):
    try:
        action()
    except SystemExit as error:
        print('Rejected:', error)
        return
    raise SystemExit('Incompatible package accepted')


def check(source, host, bundles, work):
    work.mkdir()
    packages = work / 'packages'
    replay = work / 'repeat'
    produce(host, source, bundles, packages)
    produce(host, source, bundles, replay)
    moved = work / 'moved pair'
    packages.rename(moved)
    for target in TARGETS:
        package = moved / (target + '.tar.gz')
        payload = package.read_bytes()
        require(payload == (replay / package.name).read_bytes(), 'Package is not repeatable')
        pin = sha(payload)
        destination = work / target
        other = next(key for key in TARGETS if key != target)
        reject(lambda: restore(host, other, package, pin, destination))
        reject(lambda: restore(host, target, package, '0' * 64, destination))
        restore(host, target, package, pin, destination)
        record = json.loads((destination / 'target.json').read_bytes())
        require((moved / (target + '.json')).read_bytes() == encode(record), 'Detached receipt differs')
        files = {name: (destination / name).read_bytes() for name in INPUTS}
        for name in INPUTS:
            require(files[name] == (bundles / target / name).read_bytes(), 'Payload changed')
        # Preserve the selected manifest's triple and update the content digest. Object
        # inspection must still reject the opposite platform despite its matching CPU.
        files[ARCHIVE] = (bundles / other / ARCHIVE).read_bytes()
        manifest = json.loads(files['manifest.json'])
        manifest['sha256'] = sha(files[ARCHIVE])
        files['manifest.json'] = encode(manifest)
        reject(lambda: receipt(record['host_sdk_sha256'], record['source_revision'], target, files))
    unpaired = work / 'other host'
    (unpaired / 'host-tools').mkdir(parents=True)
    metadata = json.loads((host / 'host-tools/manifest.json').read_bytes())
    for name in metadata['identity']:
        if not name.startswith('compiler/'):
            continue
        (unpaired / name).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(host / name, unpaired / name)
    metadata['other_host'] = True
    (unpaired / 'host-tools/manifest.json').write_bytes(encode(metadata))
    reject(lambda: restore(unpaired, target, package, pin, work / 'unpaired'))


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
