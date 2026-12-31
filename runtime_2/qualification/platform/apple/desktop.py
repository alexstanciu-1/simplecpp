"""Link the private authored archive into a macOS app and check its observations."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys

from probe import run


def desktop(bundle, output):
    receipt = json.loads((bundle / 'manifest.json').read_text())
    triple = 'arm64-apple-macosx15.0.0'
    archive = bundle / 'libscpp_embedded_smoke_v1.a'
    if (receipt['target'] != 'macos-arm64' or receipt['triple'] != triple
            or receipt['object_format'] != 'macho' or receipt['archive'] != archive.name
            or receipt['sha256'] != hashlib.sha256(archive.read_bytes()).hexdigest()):
        raise SystemExit('Incompatible macOS fixture archive')
    binary = output / 'desktop'
    run('xcrun', '--sdk', 'macosx', 'clang', '-target', triple, '-Wall', '-Wextra', '-Werror',
        '-fobjc-arc', '-I', bundle, Path(__file__).with_suffix('.m'), archive,
        '-framework', 'AppKit', '-framework', 'WebKit', '-o', binary)
    receipt['libraries'] = run('xcrun', 'otool', '-L', binary)
    receipt['build'] = run('xcrun', 'vtool', '-show-build', binary)
    lines = subprocess.check_output([binary], text=True, timeout=60).splitlines()
    receipt['observations'] = [json.loads(line) for line in lines]
    expected = [dict(platform_info=dict(os='MacOS', architecture='Arm64', os_version=None),
                     webview_status=status, text_ok=True, vector_ok=True,
                     checked_failure_preserved=True, retry_ok=True, cleaned=1)
                for status in ('NeedsHost', 'Available', 'NeedsHost')]
    if receipt['observations'] != expected:
        raise SystemExit(f'Wrong macOS fixture response: {lines}')
    data = json.dumps(receipt, indent=2)
    print(data)
    (output / 'desktop.json').write_text(data + '\n')


if __name__ == '__main__':
    desktop(*map(Path, sys.argv[1:]))
