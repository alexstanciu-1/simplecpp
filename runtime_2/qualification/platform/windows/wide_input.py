"""Pin the five reviewed Windows companion receipts in a new Wide manifest."""

from hashlib import sha256
import json
from pathlib import Path
import sys


def pin(root):
    roles = ('pcre2', 'curl', 'mariadb', 'webview2', 'fcgi')
    inputs = {role: sha256((root / role / 'input.json').read_bytes()).hexdigest() for role in roles}
    record = {'format': 'runtime-2-windows-wide-v1', 'target': 'windows-x86_64', 'inputs': inputs}
    with (root / 'wide.json').open('x', encoding='utf-8', newline='\n') as output:
        json.dump(record, output, indent=4)
        output.write('\n')


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('Usage: python wide_input.py DIRECTORY_WITH_REVIEWED_COMPANION_SUBDIRECTORIES')
    pin(Path(sys.argv[1]))
