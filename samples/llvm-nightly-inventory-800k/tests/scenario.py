"""Build the nightly inventory CLI with both backends and verify its observable state."""
from concurrent.futures import ThreadPoolExecutor
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

sample = Path(__file__).resolve().parents[1]
repo = sample.parents[1]
facts = repo / 'build/clang/native-layout/facts.json'
archive = repo / 'build/clang/libscpp_runtime.a'
expected = (
    b"confirmed\n0=0/1 1=0/1 2=1/0 3=0/0 \n"
    b"sold out\nSunday 1\n0=0/1 1=0/1 2=1/0 3=0/0 \n"
    b"confirmed\n0=1/0 1=0/1 2=0/1 3=0/0 \n"
    b"sold out\nbooked 1 3 19000\nlate retained 1500 refunded 17500\nabsent retained 0 refunded 0\n1\n1\n1\n0\nnot offered\nrates 66500 57000 68300\n"
)


def build(app, folder, backend, php, clang):
    gen = folder / 'generated'
    cli = [php, repo/'compiler/main.php']
    if backend == 'llvm':
        cli.append('llvm')
    subprocess.run([*cli, 'project', app, facts, gen], check=True, stdout=subprocess.DEVNULL)
    if backend == 'llvm':
        driver = repo/'compiler/tools/llvm/native_build.py'
        output = subprocess.check_output(['python3', driver, gen, folder/'native', archive, '--clang', clang])
        return Path(json.loads(output)['executable'])
    manifest = json.loads((gen/'manifest.json').read_bytes())

    def compile_source(unit):
        obj = (gen/unit).with_suffix('.o')
        subprocess.run([clang, '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                        '-c', gen/unit, '-o', obj], check=True)
        return obj

    with ThreadPoolExecutor(max_workers=4) as pool:
        objects = list(pool.map(compile_source, manifest['translation_units']))
    exe = folder/'program'
    subprocess.run([clang, '-stdlib=libc++', *objects, *manifest['link_inputs'], '-o', exe], check=True)
    return exe


def check(exe):
    result = subprocess.run([exe], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
    # Seven nights at each property's published rate, with the arrival rate waived.
    prices = {
        'airport_business': 6*8500 - 250 + 7*100,
        'airport_retreat': 6*8795 + 310 + 7*110,
        'airport_apartment': 6*(9090-370) + 7*120 + 950,
        'airport_marina': 6*9385 + 2*430 + 7*130,
        'airport_heritage': 6*9680 - 2*490,
        'airport_conference': 6*9975 + 3*550 + 7*450,
        'airport_station': 6*10270 + 7*160,
        'airport_villas': 6*10565 + 7*170 + 1100,
    }
    for property_name, cents in prices.items():
        result = subprocess.run([exe, 'quote', property_name], capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, f'confirmed {cents}\n'.encode(), b''), result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as work:
        app = Path(work)/'app'
        shutil.copytree(sample, app, ignore=shutil.ignore_patterns('tests', 'module.sources.json'))
        for backend in ('cpp', 'llvm'):
            check(build(app, Path(work)/backend, backend, args.php, args.clang))
            print(backend, 'nightly inventory scenario passed')
