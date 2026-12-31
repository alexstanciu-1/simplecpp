"""Exercise assignment snapshots, selected destinations and partial commits."""
import argparse
import json
import os
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from app_namespace_native import ROOT
from collection_goal_native import revisions
from writable_inline_paths import llvm


CASES = {
    'provider': b'KFK1:1KTX0D1|KISK1:1:new|KFRD1EXC0|KRD3EXC0|KFRD1ED7W2:2C2D2D8|KRD3ED2',
    'callback': b'RA6:B1|A6',
    'recheck': b'R4:5:5:b:1|aXY:aXY|fallbackA:YB:fallbackA:YB|2:2:2',
    'nested': b'[]bczcz|[rz]bc|919|0243',
    'reentry': b'D2|2:9:1|SD7V6:4:30D4|MD2:2:1:9|CD2:2:1:9:2:2',
    'reselect': b'CKR7:8:5:34:90:1:0|H7:8:8:other:90M2:3:80:third',
    'references': b'P4:8|P8:4:8|4:9|0:5:10P5|5:10',
    'managed': b'Pleft:changed:selected string long enough to require storage|P9:2:9|6:6|XAB:XAB:newC:newC:1',
    'selection': b'CSK3:4:10:11|CK12:4:13|C6:7:13|CT7',
    'presence': b'KK0:9:1:10:1|KRK5:6:7:10:2Cmissing:4:7:10',
    'branches': b'PP0:41|P7:141|7:8|0:1:141|141:142|4:0:5',
    'writes': b'5:7:11:12|17:17:19:19:19|10:12:15:19:19:20:4|20:3:4:6|F22:17',
    'values': b'PPP5:8:10:11|c:cd:cd|x:y|5:7:8|2.5:2.5:3.5|R4:5:6|9:2|5:4|5:4|4:3:abc|foobar:foobar',
}


EDITS = {'edits': 'composed_write_edits.php', 'selection_edits': 'composed_selection_edits.php'}


def provider(work, source, expected):
    # Link the standard library's map provider so both backends use projected storage.
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"app","general_api":true}')
    (app / 'main.phs').write_text(source)
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O0',
                                                             '-I', str(ROOT / 'runtime/generated/public')])))
    report = json.loads(subprocess.check_output([
        os.getenv('PHP_EXECUTABLE', 'php'), ROOT / 'compiler/main.php', 'build', app,
        ROOT / 'build/clang/native-layout/facts.json', work / 'out', work / 'bin', config, '--ir-cpp']))
    result = subprocess.run([report['native']['executable']], capture_output=True, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('case', choices=(*CASES, *EDITS))
    args = parser.parse_args()
    with TemporaryDirectory(prefix='composed-writes-') as tmp:
        if args.case in EDITS:
            command = [os.getenv('PHP_EXECUTABLE', 'php'), Path(__file__).with_name(EDITS[args.case]), tmp]
            subprocess.run(command + ([args.sdk.resolve()] if args.sdk else []), check=True)
        else:
            source = Path(__file__).with_name(f'composed_{args.case}.phs').read_text()
            expected = CASES[args.case]
            if args.case == 'provider':
                result = (1, expected, b'hash_missing_key\n')
                if args.sdk:
                    llvm(Path(tmp), args.sdk.resolve(), source, result)
                else:
                    provider(Path(tmp), source, result)
            elif args.sdk:
                llvm(Path(tmp), args.sdk.resolve(), source, (8, expected, b''))
            else:
                revisions(Path(tmp), 'php', {'main': source}, [(None, None, expected)])
