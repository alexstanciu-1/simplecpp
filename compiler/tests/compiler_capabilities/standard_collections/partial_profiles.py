"""On-demand collection SDK partial-profile and incremental checks.

Use the same WORK/sdk-{cpp,llvm} publications as fields.py.
    python3 -B compiler/tests/compiler_capabilities/standard_collections/partial_profiles.py WORK
"""
from hashlib import sha256
import json
from pathlib import Path
import shutil
import sys
import tempfile

from fields import clients
from modules import generated
from run import Client, execute

BOXES = ('scpp/boxed.hpp', 'scpp/boxed_key.hpp', 'scpp/boxed_kind.hpp', 'scpp/mixed.hpp', 'scpp/dynamic.hpp',
         'scpp/php/number_format_dynamic.hpp', 'scpp/php/number_format_mixed.hpp', 'scpp/decoder.hpp',
         'scpp/cli/mixed_arguments.hpp', 'scpp/php/http_build_query.hpp', 'scpp/php/parse_str.hpp')
CLI = ('scpp/cli/argument_count.hpp', 'scpp/cli/environment.hpp')
SPLIT = ('php:func:explode', 'cpp:string:split', 'js:string:split', 'php:func:str_getcsv')
ORDINARY = '$h hash<vector<int>,string> = ["k"=>[4]]; echo $h["k"][0], count(cli_arguments());'
CALL = 'echo cli_argument_count(), implode("-",explode(",", "a,b"));'


def reduced(client, folder, *, omit=(), operations=(), carriers=None):
    """Remove actual artifacts too. No application include can succeed via an unpinned file."""
    api = json.loads((client.pkg / 'interface.json').read_text())
    for name in omit:
        del api['files'][name]
    for key in operations:
        del api['collections']['aliases' if 'fields' in api['collections'] else 'native'][key]
    if carriers is not None:
        api['files']['scpp/carriers.hpp'] = sha256(carriers).hexdigest()
    data = json.dumps(api, separators=(',', ':')).encode()
    package = folder / sha256(data).hexdigest()
    shutil.copytree(client.pkg, package)
    for name in omit:
        (package / name).unlink()
    if carriers is not None:
        (package / 'scpp/carriers.hpp').write_bytes(carriers)
    (package / 'interface.json').write_bytes(data)
    return Client(client.base, client.consumer, package, client.target)


def check(client, folder):
    count = {'cpp': 'if (cli_argument_count() != 1) { return 1; } return 0;',
             'js': 'if (cli_argument_count() != 1) { return 1; } return 0;',
             'py': 'if cli_argument_count() != 1:\n    return 1\nreturn 0\n'}
    client.check('pinned', CALL, '1a-b')
    for suffix, source in count.items():
        out, _, _ = client.build(suffix, source, suffix=suffix)
        execute(out / 'bin/program', '')
    if 'php:func:strrev' in json.loads((client.pkg / 'interface.json').read_text())['collections'].get('aliases', {}):
        original = 'echo strrev("abc");'
        initial = generated(client.check('reverse', original, 'cba')[0])
        assert not client.check('reverse', original, 'cba')[1]['rebuilt']
        edited = 'echo urlencode(string: "a b");'
        warm = generated(client.check('reverse', edited, 'a+b')[0])
        assert warm != initial and warm == generated(client.check('clean-role', edited, 'a+b')[0])
        missing = reduced(client, folder, operations=('php:func:strrev',))
        missing.build('reverse', original, error='Function strrev is not published by installed SDK')
        restored = Client(client.base, client.consumer, client.pkg, client.target)
        assert generated(restored.check('reverse', original, 'cba')[0]) == initial
        restored.check('direct-export', r'$value = "a b"; echo fields\encode_form(input: $value);', 'a+b')
    aliases = json.loads((client.pkg / 'interface.json').read_text())['collections'].get('aliases', {})
    selector = 'overload:2:vector<int64>:php:func:http_build_query'
    sibling = 'overload:2:hash<string,int64>:php:func:implode'
    if selector in aliases:
        subset = reduced(client, folder, operations=(selector, sibling))
        prefix = '$v vector<int>=[3]; $s vector<string>=["a"]; $f vector<float>=[1.25]; '
        maps = '$a hash<string,int>=[1=>"A"]; $b hash<string,string>=["b"=>"B"]; '
        subset.check('typed', prefix + maps + 'echo http_build_query($v),http_build_query($s,"x"),'
                     'http_build_query($f,"p"),implode(",",$b);', '0=3x0=ap0=1.25B')
        for src in (prefix + 'echo http_build_query($v,"x");', maps + 'echo implode(",",$a);'):
            subset.build('typed', src, error='Unsupported')
        restored = Client(client.base, client.consumer, client.pkg, client.target)
        code = prefix + maps + 'echo http_build_query($v,"x"),implode(",",$a);'
        warm = generated(restored.check('typed', code, 'x0=3A')[0])
        assert warm == generated(restored.check('typed-clean', code, 'x0=3A')[0])
    numeric = 'overload:2:float64:php:func:number_format'
    if numeric in aliases:
        subset = reduced(client, folder, operations=(numeric,))
        subset.check('decimal', 'echo number_format(1234,2),"|",number_format(1.5);', '1,234.00|2')
        code = 'echo number_format(1.005,2);'
        subset.build('decimal', code, error='Function number_format is not published by installed SDK')
        restored = Client(client.base, client.consumer, client.pkg, client.target)
        warm = generated(restored.check('decimal', code, '1.01')[0])
        assert warm == generated(restored.check('decimal-clean', code, '1.01')[0])
    if 'cpp:string:find' in aliases and 'js:string:indexOf' in aliases:
        # The same native symbol has two different full-arity offset policies.
        only_js = reduced(client, folder, operations=('cpp:string:find',))
        out, _, _ = only_js.build('policies', 'echo "abc".indexOf("a",-1); return 0;', suffix='js')
        execute(out/'bin/program', '0')
        only_js.build('policies', 'echo "abc".find("a",0); return 0;', suffix='cpp', error='not published')
        full = Client(client.base, client.consumer, client.pkg, client.target)
        out, _, _ = full.build('policies', 'echo "abc".find("a",0); return 0;', suffix='cpp')
        execute(out/'bin/program', '0')
    partial = reduced(client, folder, omit=CLI, operations=SPLIT)
    partial.build('pinned', CALL, error='Function cli_argument_count is not published by installed SDK')
    partial.check('ordinary', ORDINARY, '41')
    for suffix, source in count.items():
        partial.build(suffix, source, suffix=suffix, error='Function cli_argument_count is not published by installed SDK')
    for suffix, name, source in (
            ('phs', 'explode', 'echo implode("-",explode(",", "a,b"));'),
            ('phs', 'str_getcsv', 'echo count(str_getcsv("a,b"));'),
            ('cpp', 'split', 'echo join("a,b".split(","), "-");'),
            ('js', 'split', 'echo "a,b".split(",").join("-");')):
        partial.build(name, source, suffix=suffix, error=f'Function {name} is not published by installed SDK')
    # A cached success cannot satisfy an altered artifact at the original pin.
    header = partial.pkg / 'scpp/carriers.hpp'
    original = header.read_bytes()
    header.write_bytes(original + b'\n')
    partial.build('ordinary', ORDINARY, error='Incompatible string SDK artifact scpp/carriers.hpp')
    header.write_bytes(original)
    partial.check('ordinary', ORDINARY, '41')

    # Only the minimal profile can omit all boxes independently. Other modules
    # can require the same headers, notably the JSON structural decoder.
    api = json.loads((client.pkg / 'interface.json').read_text())
    if not set(api['modules']) - {'numeric'}:
        damaged = reduced(client, folder, omit=BOXES)
        damaged.build('ordinary', ORDINARY, error='Missing SDK carrier dependency scpp/boxed.hpp')
        # A synthetic older profile with no active boxed carrier declarations.
        preamble = b'#pragma once\n#if 0\n#include <scpp/boxed.hpp>\n#endif\n'
        older = reduced(client, folder, omit=BOXES, carriers=preamble)
        older.check('ordinary', ORDINARY, '41')
        for name in ('mixed', 'dynamic'):
            older.build('boxed', f'$x {name} = 11; echo (int)$x;', error=f'Type {name} is not published by installed SDK')
    restored = Client(client.base, client.consumer, client.pkg, client.target)
    recovered, _, _ = restored.check('pinned', CALL, '1a-b')
    clean, _, _ = restored.check('clean', CALL, '1a-b')
    assert generated(recovered) == generated(clean)
    for suffix, source in count.items():
        recovered, _, _ = restored.build(suffix, source, suffix=suffix)
        clean, _, _ = restored.build('clean-' + suffix, source, suffix=suffix)
        execute(recovered / 'bin/program', '')
        assert generated(recovered) == generated(clean)
    print(client.name, 'partial profile admission, pin checks and recovery passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    with tempfile.TemporaryDirectory(prefix='profiles-', dir=work) as trial:
        for runner, _ in clients(work, Path(trial)):
            with tempfile.TemporaryDirectory(dir=runner.base) as root:
                check(runner, Path(root))
