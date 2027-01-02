"""Run a retained-versus-fresh shared-body fixture or the pending string heap check."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('fixture', choices=('adapter', 'local', 'member', 'collection', 'contract', 'call', 'projection', 'effect', 'result',
                                        'cast', 'mixed', 'capture', 'owner', 'delivery', 'frame', 'frame-scale', 'frame-width',
                                        'callable', 'input', 'input-delivery',
                                        'input-callable', 'input-carrier', 'input-owner', 'input-fields', 'pending', 'pending-leak'))
parser.add_argument('--sdk', required=True, type=Path)
args = parser.parse_args()
if args.fixture == 'pending-leak':
    from shared_pending import check_cancelled_text
    check_cancelled_text(args.sdk.resolve())
else:
    # The combined input sequence took 3.78–4.09s in isolation. Keep caller histories independently runnable.
    fixture_name, *sequence = args.fixture.split('-', 1)
    fixture = Path(__file__).with_name(f'shared_{fixture_name}_edits.php')
    with TemporaryDirectory(prefix='shared-edit-') as folder:
        subprocess.run(['php', fixture, folder, args.sdk.resolve(), *sequence], check=True,
                       env={**os.environ, 'XDEBUG_MODE': 'off'})
        if args.fixture in ('mixed', 'cast', 'contract', 'adapter'):
            # Successful retained products already matched these fresh modules byte for byte.
            verified = set()
            for manifest in Path(folder).glob('fresh-*/llvm-manifest.json'):
                for path in json.loads(manifest.read_text())['sources'].values():
                    module = manifest.parent / path
                    ir = module.read_bytes()
                    if ir not in verified:
                        subprocess.run(['opt-18', '-passes=verify', '-disable-output', module], check=True)
                        verified.add(ir)
            if len(verified) < 5:
                raise RuntimeError(f'Missing distinct caller or callee modules after {args.fixture} edits')
