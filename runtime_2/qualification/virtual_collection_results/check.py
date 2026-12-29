"""Check staged shared-element collection returns over installed LLVM 2 dispatch."""

import argparse
from pathlib import Path
import re
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from owned_text_startup.check import built, observe, process

TRACE = (b'vector finally\nvector retained\nvector finally\n'
         b'hash finally\nhash retained\nhash finally\nowner results\ndrop 2\ndrop 1\n')

DENIED_INPUT = """
class Unsupported {
    public virtual function consume(vector<Tracked> $incoming): void {}
}
"""


def verify(sdk, work):
    app = work / 'virtual_collection_results'
    shutil.copytree(HERE, app, ignore=shutil.ignore_patterns('check.py', '__pycache__'))
    provider = app / 'provider.phs'
    original = provider.read_text()
    for mode in ('debug', 'release'):
        executable, generated, receipt = built(sdk, app, mode)
        outcome = (0, TRACE, b'')
        assert process([executable]) == outcome

        sources = '\n'.join((generated / source).read_text() for source in receipt['sources'].values())
        assert re.search(r'call ptr @owner\.lookup\([^\n]*ptr @owner\.slot\.[^\n]*VectorSource[^\n]*snapshot', sources)
        assert len(re.findall(r'call i64 %\S+\.target\(ptr %result,', sources)) >= 2
        observed, env = observe(generated, receipt, work / (mode + '_allocator'))
        status, stdout, stderr = process([observed], env=env)
        assert (status, stdout) == outcome[:2]
        allocated = re.findall(rb'\+(\d\d)\|', stderr)
        retired = re.findall(rb'-(\d\d)\|', stderr)
        assert allocated and sorted(allocated) == sorted(retired), stderr

        manifest = generated / 'llvm-manifest.json'
        retained = (executable.read_bytes(), manifest.read_bytes())
        provider.write_text(original + DENIED_INPUT)
        status, _, stderr = process([sdk / 'scpp', 'build', app, *(['--release'] if mode == 'release' else [])])
        assert status == 1 and b'virtual and interface collection parameters require a published transport' in stderr, (status, stderr)
        assert (executable.read_bytes(), manifest.read_bytes()) == retained
        assert process([executable]) == outcome

        provider.write_text(original)
        executable, _, _ = built(sdk, app, mode)
        assert process([executable]) == outcome
        print(f'{mode}: dispatched results, finally rollback, owner retirement, and warm recovery passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
