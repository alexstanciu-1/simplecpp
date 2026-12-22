"""Non-PHP collection syntax, delivery and Python membership on ordinary and installed builds.

    python3 compiler/tests/compiler_capabilities/standard_collections/flavors.py OUT [--reuse] [--sanitize]
"""
import argparse
import json
from pathlib import Path
import re
import shutil
import tempfile

from modules import generated
from run import Client, FLAGS, ROOT, TARGETS, execute, package, run


def braces(flavor):
    """The two brace flavors share foreach, while JavaScript adds key-only iteration."""
    def local(name, kind, value):
        prefix = f'{kind} {name}' if flavor == 'cpp' else f'let {name}:{kind}'
        return f'{prefix} = {value};'

    return '\n'.join([
        local('items', 'vector<int>', '[2,5]'),
        local('saved', 'vector<int>', 'items'),
        local('pairs', 'hash<int,string>', '[]'),
        'pairs["a"]=4; pairs["b"]=8; pairs["a"]=7;',
        'items[0]+=2; pairs["b"]++;',
        'foreach (items as i => v) {echo i,v;}',
        'foreach (pairs as k => n) {echo k,n;}',
        'for (key in pairs) {echo key;}' if flavor == 'js' else '',
        local('held', 'int', '99'),
        'foreach (items as held) {echo held;} echo held;',
        'foreach (pairs as held) {echo held;} echo held;',
        local('nested', 'vector<vector<int>>', '[]'),
        'nested[]=items; nested[0][0]=42; echo saved[0],items[0],nested[0][0];',
        'return 0;',
    ]), '0415a7b9' + ('ab' if flavor == 'js' else '') + '4557992442'


PYTHON = """
class Owner:
    pass

def wordsByKey() -> hash<string,string>:
    return {"x":""}

def texts() -> vector<string>:
    return ["long and out of line probe", ""]

xs: vector<int> = [2,5]
h: hash<int,string> = {"a":4,"b":8}
xs[0] = 4
h["b"] = 9
total: int = 0
held: int = 99
for key, held in h.items():
    total += held
for k in h:
    total += h[k]
for v in xs:
    total += v
if total != 35 or held != 9:
    return 1
words: hash<string,string> = {"x":""}
present: bool = "x" in words
if not present or "x" not in wordsByKey() or "absent" in words or not ("a" < "x" in words):
    return 2
if 0 < 5 not in xs or 2 in xs or 4 not in xs:
    return 3
if "long and out of line probe" not in texts() or 1 in texts():
    return 4
floats: vector<float> = [2.5, 3.0, 9007199254740992.0]
ints: vector<int> = [9007199254740993]
if 3 not in floats or 2.5 not in floats or 9007199254740993 in floats or 9007199254740992.0 in ints:
    return 5
flags: vector<bool> = [True]
if 1 not in flags or 2 in flags or True not in flags or False in flags:
    return 6
item: Owner = Owner()
owners: vector<Owner> = [item]
if item not in owners or Owner() in owners or None in owners:
    return 7
key: int = 2
if 0 < key not in replaceKey(key) or key != 7:
    return 8
if 0 < mark(2) not in mapping() or 3 < mark(1) in mapping():
    return 9
grid: vector<vector<int>> = [[1]]
rows: hash<vector<int>,string> = {"x":[1]}
names: hash<vector<string>,string> = {"x":["a"]}
groups: hash<hash<vector<int>,string>,string> = {"x":{"y":[1]}}
codes: hash<hash<int,int>,int> = {1:{2:3}}
if 1 not in grid[0] or "x" not in rows or "x" not in names or "x" not in groups or 1 not in codes:
    return 10
if Owner() in ints or None in ints or "not an owner" in owners or textNeedle() in numberList():
    return 11
return 0
"""
HELPERS = """
function textNeedle():string { echo "N"; return "an allocated incompatible needle"; }
function numberList():vector<int> { echo "L"; return [1,2]; }
function replaceKey(int &$key):hash<int,int> { $key=7; echo "R"; return [2=>0]; }
function mark(int $key):int { echo "K"; return $key; }
function mapping():hash<int,int> { echo "M"; return [2=>0]; }
"""
CASES = {flavor: (*braces(flavor), ()) for flavor in ('cpp', 'js')}
CASES['py'] = (PYTHON, 'RKMKNL', [('provider.phs', HELPERS)])
INVALID = [
    ('py', 'v: vector<int> = [2]\nreturn 0 if v not in v else 1\n', 'Python vector membership requires scalar or shared-handle values'),
    ('cpp', 'hash<int,string> h = []; return h[1];', 'Hash key requires string'),
    ('js', 'let xs:vector<int> = []; for (key in xs) {} return 0;', 'JS for-in requires a typed hash'),
    ('py', 'h: hash<int,string> = {}\nreturn 0 if 2 in h else 1\n', 'Membership requires key type string'),
    ('py', 'xs: vector<int> = []\nfor k,v in xs.items():\n    pass\nreturn 0\n', 'Python items traversal requires a typed hash'),
    ('py', 'h: hash<int,int> = {}\nfor k,v in h.items():\n    pass\nreturn k\n', 'Unknown or not-yet-initialized local/global: k'),
    ('py', 'xs: vector<vector<int>> = [[1]]\nxs[0][0] = 2\nreturn 0\n', 'Nested indexed write requires'),
]


def ordinary(trial, target):
    base = trial / ('ordinary-' + target)
    app = base / 'app'
    app.mkdir(parents=True)
    config = base / 'config.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')],
                                      cache=str(base / 'cache'))))

    def build(flavor, src, helpers=(), error=None):
        entry = 'main.' + flavor
        (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True,
                                                        sources=[entry, *[name for name, _ in helpers]])))
        for name, body in [(entry, src), *helpers]:
            (app / name).write_text(body)
        result = run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
                     base/'gen', base/'bin', config, '--ir-' + target, status=1 if error else 0)
        if error:
            assert re.search(error, result.stderr) and 'Fatal error' not in result.stderr, result.stderr

    for flavor, (src, expected, helpers) in CASES.items():
        build(flavor, src, helpers)
        execute(base/'bin/program', expected)
    for flavor, src, error in INVALID:
        build(flavor, src, error=error)
    print(target, 'ordinary flavor checks passed', flush=True)


def installed(client, sanitized):
    for flavor, (src, expected, helpers) in CASES.items():
        out, _, paths = client.build(flavor, src, suffix=flavor, helpers=helpers)
        execute(out/'bin/program', expected)
        if sanitized:
            client.sanitize(out, paths, sanitized, expected)
        if flavor == 'py':
            original = generated(out)
    for flavor, src, error in INVALID:
        client.build(flavor, src, suffix=flavor, error=error)
    # Reprepare the unchanged Python caller against a different provider result.
    changed = HELPERS.replace('mapping():hash<int,int>', 'mapping():vector<int>').replace('echo "M"; return [2=>0]', 'echo "M"; return [2]')
    for code in (changed, HELPERS):
        out, _, _ = client.build('py', PYTHON, suffix='py', helpers=[('provider.phs', code)])
        execute(out/'bin/program', 'RKMKNL')
    assert original and original == generated(out)
    print(client.name, 'installed flavor checks passed', flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('out', type=Path)
    parser.add_argument('--reuse', action='store_true')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    work = args.out.resolve()
    work.mkdir(parents=True, exist_ok=args.reuse)
    trial = Path(tempfile.mkdtemp(prefix='flavors-', dir=work))
    print(trial, flush=True)
    for target in TARGETS:
        ordinary(trial, target)
    consumer = trial/'isolated'
    for name in ('compiler', 'tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT/name, consumer/name, ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    (consumer/'app').mkdir()
    for mode in TARGETS:
        sdk = package(work, mode, False, args.reuse).resolve()
        sanitized = package(work, mode, True, args.reuse) if args.sanitize else None
        base = trial/mode
        base.mkdir()
        for target in TARGETS:
            installed(Client(base, consumer, sdk, target), sanitized)


if __name__ == '__main__':
    main()
