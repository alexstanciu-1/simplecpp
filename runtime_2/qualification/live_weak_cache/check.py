"""Check authored live-cache policy and the stored-observer control through LLVM 2."""

import argparse
from pathlib import Path
import re
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from owned_text_startup.check import built, process

TRACE = b'first,later,last,|\nfirst:1\nlast:1\nfirst,last,|\nlive cache\n'
DENIALS = {
    '$not_allowed = $cache["first"];': b'Use lock(key) to read a weak_hash',
    '$cache->remove_position(0);': b'Unknown method',
    'function bad_lock(const weak_hash<Subject,string> &$cache):void { $cache->lock("first"); }':
        b'Cannot write through read-only reference',
    'function bad_prune(const weak_hash<Subject,string> &$cache):void { $cache->prune_expired(); }':
        b'Cannot write through read-only reference',
}


def verify(sdk, work):
    app = work / 'live_weak_cache'
    shutil.copytree(HERE, app, ignore=shutil.ignore_patterns('check.py', '__pycache__'))
    source = app / 'main.phs'
    original = source.read_text()
    for mode in ('debug', 'release'):
        executable, generated, receipt = built(sdk, app, mode)
        outcome = (0, TRACE, b'')
        assert process([executable]) == outcome

        units = '\n'.join((generated / unit).read_text() for unit in receipt['sources'].values())
        key_body = re.search(r'^define [^\n]*@fn_show_keys\([^\n]*\n(.*?)^}', units, flags=re.M | re.S)
        assert key_body and '@observe.weak(' in key_body[1] and '@lock.weak(' not in key_body[1]

        manifest = generated / 'llvm-manifest.json'
        retained = (executable.read_bytes(), manifest.read_bytes())
        for statement, diagnostic in DENIALS.items():
            source.write_text(original + statement + '\n')
            status, _, stderr = process([sdk / 'scpp', 'build', app, *(['--release'] if mode == 'release' else [])])
            assert status == 1 and diagnostic in stderr, (status, stderr)
            assert (executable.read_bytes(), manifest.read_bytes()) == retained
            assert process([executable]) == outcome
        source.write_text(original)
        executable, _, _ = built(sdk, app, mode)
        assert process([executable]) == outcome
        print(f'{mode}: live presence, ordered traversal, lock, prune, stored observers, and warm recovery passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
