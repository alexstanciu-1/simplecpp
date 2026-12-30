"""Link an unsigned iPhone app and check device/Simulator slice separation."""
import json
from pathlib import Path
import plistlib
import subprocess
import sys

from macho import verify_archive, verify_macho
from verify import ARCHIVE, require, verify_bundle


def run(*command):
    return subprocess.check_output(command, text=True).strip()


def check_slice(bundle, device):
    manifest = json.loads((bundle / 'manifest.json').read_text())
    verify_bundle(bundle, manifest['sha256'], device)
    data = (bundle / ARCHIVE).read_bytes()
    try:
        verify_archive(data, simulator=device)
    except SystemExit as error:
        require(str(error) == 'Wrong Apple platform or deployment floor', str(error))
    else:
        raise SystemExit('Accepted opposite Apple slice')
    return manifest


def build(device, simulator, output):
    receipt = check_slice(device, True)
    other = check_slice(simulator, False)
    require(receipt['abi'] != other['abi'], 'Embedded ABI collision')
    root = Path(__file__).resolve().parent
    app = output / 'SimpleCppRuntime2IPhoneSmoke.app'
    app.mkdir(parents=True)
    plist = plistlib.loads((root / 'Info.plist').read_bytes())
    plist.update(CFBundleSupportedPlatforms=['iPhoneOS'], MinimumOSVersion='18.0')
    (app / 'Info.plist').write_bytes(plistlib.dumps(plist))
    binary = app / plist['CFBundleExecutable']
    sdk = run('xcrun', '--sdk', 'iphoneos', '--show-sdk-path')
    run('xcrun', '--sdk', 'iphoneos', 'clang', '-target', receipt['triple'], '-isysroot', sdk,
        '-fobjc-arc', '-Wall', '-Wextra', '-Werror', '-I', device, root / 'main.m', device / ARCHIVE,
        '-framework', 'Foundation', '-framework', 'UIKit', '-framework', 'WebKit',
        '-Wl,-no_adhoc_codesign', '-o', binary)
    verify_macho(binary.read_bytes(), simulator=False, executable=True)
    libraries = run('xcrun', 'otool', '-L', binary)
    require('libc++' not in libraries and 'libstdc++' not in libraries, 'Unexpected C++ dependency')
    receipt.update(sdk=sdk, libraries=libraries, build=run('xcrun', 'vtool', '-show-build', binary),
                   opposite_slices_rejected=True, executed=False)
    print(json.dumps(receipt, indent=2))
    (output / 'device.json').write_text(json.dumps(receipt, indent=2) + '\n')


if __name__ == '__main__':
    build(*map(Path, sys.argv[1:]))
