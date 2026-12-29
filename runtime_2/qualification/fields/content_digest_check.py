"""Check counted SHA-256 content identity through the installed fields archive."""

import hashlib
import json
from pathlib import Path
import sys

from library import archive_info, run, write_json


LENGTHS = (*range(52, 69), 1, 0, 3, 119, 120, 127, 128, 129, 255, 256, 257, 1024, 4097)
INPUTS = (b'abc', b'A\0B', bytes(range(256)), 'é\0x'.encode(),
          *(bytes((index * 37 + 11) & 255 for index in range(length)) for length in LENGTHS))


def qualify(sdk, work, *preview):
    work.mkdir()
    write_json(work / 'module.json', {'sources': ['main.phs'], 'general_api': True})
    source = ''.join(f'echo content_sha256((string)hex2bin("{data.hex()}")), "\\n";\n' for data in INPUTS)
    (work / 'main.phs').write_text(source)
    expected = b''.join(hashlib.sha256(data).hexdigest().encode() + b'\n' for data in INPUTS)
    pin, package, interface = archive_info(sdk / 'runtime_2/fields')
    role = interface['functions']['fields\\digest_hex']
    assert role['result'] == 'string' and role['abi'] == 'managed-v1', role
    assert role['parameters'] == [{'name': 'input', 'mode': 'readonly_reference', 'type': 'string'}], role
    archives = {str(package / (digest + '.a')) for digest in interface['archives']}

    for mode, flags in (('debug', ()), ('release', ('--release',))):
        compiled = run(sdk / 'scpp', 'build', *flags, work)
        program = Path(compiled.stdout.decode().strip())
        generated = work / '.scpp' / mode / 'compiler/generated'
        report = json.loads((generated / 'llvm-manifest.json').read_text())
        assert archives <= set(report['link_inputs']), report['link_inputs']
        assert not any(report[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), report
        assert not any(report['adapters'].values()), report
        assert any(('call i64 @' + role['symbol'] + '(') in unit.read_text() for unit in generated.glob('llvm-*.ll'))
        result = run(program)
        assert (result.stdout, result.stderr) == (expected, b''), (mode, result)
    for program in preview:
        result = run(program)
        assert (result.stdout, result.stderr) == (expected, b''), result
    print(f'{len(INPUTS)} SHA-256 content cases matched both build modes on {pin}.', flush=True)


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
