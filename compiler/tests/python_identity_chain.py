"""Check Python identity chains on reference C++ and a published Runtime 2 stage."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import artifacts, invoke, service
from exceptions_native import fresh_build
from extends_native import source_edit

ROOT = Path(__file__).resolve().parents[2]

SOURCE = """class Node:
    count: int = 0

class Holder:
    item: Node

    def __init__(self, value: Node):
        self.item = value

def replace(holder: Holder) -> Node:
    holder.item = Node()
    return holder.item

def pick(node: Node) -> Node:
    node.count = node.count + 1
    return node

def other(node: Node) -> Node:
    node.count = node.count + 10
    return Node()

node: Node = Node()
alias: Node = node
if not None is None is None:
    return 1
if None is not None is None:
    return 2
if not node is node is node:
    return 3
if not node is node is not None:
    return 4
if not node is pick(node) is pick(node) is not None:
    return 5
if node.count != 2:
    return 6
if node is other(node) is pick(node):
    return 7
if node.count != 12:
    return 8
if not node is not other(node) is not None:
    return 9
if node.count != 22:
    return 10
holder: Holder = Holder(node)
if node is holder.item is replace(holder):
    return 11
if holder.item is node or not None != holder.item is not replace(holder):
    return 12
return 0 if node is pick(node) is not None else 13
"""


def revisions(work):
    app, output = work / 'edits', work / 'resident'
    app.mkdir()
    (app / 'module.json').write_text('{"entry":"main.py"}')
    process = service(app, output)
    try:
        for index, middle in enumerate(['node', 'alias', '42', 'node']):
            source_edit(app / 'main.py', SOURCE.replace('node is node is node', f'node is {middle} is node'))
            result = invoke(process)
            fresh_dir = work / f'fresh-{index}'
            fresh = fresh_build(app, fresh_dir)
            if middle == '42':
                assert 'two shared handles' in result.get('error', ''), result
                assert result['error'] == fresh.get('error') and artifacts(output) == previous
                continue
            assert 'error' not in result and 'error' not in fresh, (result, fresh)
            previous = artifacts(output)
            assert previous and previous == artifacts(fresh_dir)
            assert invoke(process)['preparation']['prepared'] == 0
    finally:
        process.stdin.close()
        assert process.wait() == 0


def verify(work, stage, archive):
    revisions(work)
    app = work / 'app'
    app.mkdir()
    (app / 'main.py').write_text(SOURCE)
    manifest = app / 'module.json'
    manifest.write_text(json.dumps(dict(name='app', entry='main.py', general_api=True, sources=['main.py'])))
    cpp = work / 'cpp'
    subprocess.run(['php', ROOT / 'compiler/tools/lowered_ir.php', 'cpp', manifest, cpp],
                   check=True, stdout=subprocess.DEVNULL)
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O0', '-I', ROOT / 'runtime/generated/public',
                    '-I', ROOT / 'runtime/include', *cpp.rglob('*.cpp'), archive, '-o', work / 'reference'], check=True)
    subprocess.run([work / 'reference'], check=True, timeout=5)
    config = work / 'config.json'
    config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
    report = json.loads(subprocess.check_output([
        'php', stage / 'compiler/main.php', 'build', app, stage / 'compiler/metadata/linux-x86_64.json',
        work / 'gen', work / 'bin', config, '--ir-llvm'], cwd=work))
    assert not report['native']['cpp_objects']
    subprocess.run([report['native']['executable']], check=True, timeout=5)
    print('Python identity chains passed on C++ and LLVM2')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='python-identity-chain-') as directory:
        verify(Path(directory), Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
