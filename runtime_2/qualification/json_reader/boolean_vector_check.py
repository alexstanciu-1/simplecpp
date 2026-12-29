"""Check strict JSON Boolean vectors through checked and cursor decoding."""
import argparse
import json
from pathlib import Path
import shutil

from inline_vector_check import build, observe, reader_archive


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    stage = args.stage.resolve()
    app = args.work.resolve() / 'app'
    app.mkdir(parents=True)
    shutil.copyfile(Path(__file__).with_name('boolean_vector.phs'), app / 'main.phs')
    (app / 'module.json').write_text(json.dumps({
        'name': 'boolean_vector', 'entry': 'main.phs', 'sources': ['main.phs'],
        'general_api': True, 'dependencies': {'runtime': {'modules': ['json']}},
    }))
    archive = reader_archive(stage)
    expected = ((0, b'true|false|true|empty|kept|cursor|', b''),)
    for mode in ('debug', 'release'):
        binary, _ = build(stage, app, mode, archive)
        observe(binary, expected)
        print(f'{mode}: strict Boolean vectors, failed replacement and cursor decoding')


if __name__ == '__main__':
    main()
