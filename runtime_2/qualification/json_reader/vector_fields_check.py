"""Qualify strict Boolean and declared-default vector fields in installed JSON decoding."""
import argparse
import json
from pathlib import Path
import shutil

from inline_vector_check import build, compile_probe, inject, observe, reader_archive


CASE = {
    'boolean_vector': b'true|false|true|empty|kept|cursor|',
    'vector_defaults': b'defaults|empty|supplied|kept|cursor|number|',
}


def allocation_checks(stage, app, generated, probe, expected):
    providers = sorted((stage / 'json-reader-build/library-llvm').glob('*.ll'))
    assert providers, stage
    probe.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, probe, True, providers)
        count, output = inject(binary, 0)
        assert output == expected and count > 0, (count, output)
        prefixes = {b''} | {expected[:i + 1] for i, byte in enumerate(expected) if byte == ord('|')}
        for nth in range(1, count + 1):
            _, output = inject(binary, nth)
            assert output in prefixes, (nth, output)
    finally:
        link.unlink()
    return count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    stage = args.stage.resolve()
    archive = reader_archive(stage)
    for name, expected in CASE.items():
        app = args.work.resolve() / name
        app.mkdir(parents=True)
        shutil.copyfile(Path(__file__).with_name(name + '.phs'), app / 'main.phs')
        (app / 'module.json').write_text(json.dumps({
            'name': name, 'entry': 'main.phs', 'sources': ['main.phs'],
            'general_api': True, 'dependencies': {'runtime': {'modules': ['json']}},
        }))
        for mode in ('debug', 'release'):
            binary, generated = build(stage, app, mode, archive)
            observe(binary, ((0, expected, b''),))
            message = f'{name} {mode}: checked and cursor decoding'
            if name == 'vector_defaults':
                count = allocation_checks(stage, app, generated, app / ('fault-' + mode), expected)
                message += f', {count} allocation denials'
            print(message)


if __name__ == '__main__':
    main()
