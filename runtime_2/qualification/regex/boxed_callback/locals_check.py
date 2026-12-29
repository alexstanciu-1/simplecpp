"""Check packed local by-value callback arguments and callback-local mixed storage."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess


def verify(sdk, work):
    work.mkdir()
    source = Path(__file__).with_name('locals.phs')
    shutil.copyfile(source, work/'main.phs')
    manifest = dict(name='regex_box_local', general_api=True, dependencies={'runtime':{'modules':['regex']}})
    (work/'module.json').write_text(json.dumps(manifest))
    for mode in ('debug', 'release'):
        flags = ['--release'] if mode == 'release' else []
        built = subprocess.run([sdk/'scpp', 'build', *flags, work], check=True, capture_output=True, timeout=15)
        result = subprocess.run([Path(built.stdout.decode().strip())], capture_output=True, timeout=5)
        expected = b'2026|7|2026|' + b'c'*70 + b'|caught|prior'
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
        data = json.loads((work/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_text())
        assert not any(data[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), data
        assert not any(data['adapters'].values()), data
        print(f'{mode} boxed callback locals and caller rollback passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
