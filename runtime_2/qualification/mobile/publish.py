"""Stage the same embedded Runtime 2 compiler and sources on each desktop host."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]


def tool(setting, *names):
    candidates = [os.environ[setting]] if os.environ.get(setting) else names
    for name in candidates:
        path = shutil.which(name)
        if path:
            return str(Path(path).absolute())
    raise SystemExit(f'Set {setting} to an installed executable')


def stage_catalog(catalog, target, clang, work):
    """Select a qualified layout before generating any target-dependent inputs."""
    destination = work / 'runtime_2/platform/embedded.json'
    facts = json.loads(catalog.read_bytes())
    alternatives = facts.get('alternate_layouts', {}).get(target, [])
    if not alternatives:
        shutil.copyfile(catalog, destination)
        return
    row = facts['targets'][target]
    probe = subprocess.run([clang, '--target=' + row['triple'], '-x', 'c', '-S', '-emit-llvm', '-o', '-', '-'],
                           cwd=work, input=b'', stdout=subprocess.PIPE, check=True).stdout.decode().splitlines()
    if f'target triple = "{row["triple"]}"' not in probe:
        raise SystemExit('Incompatible embedded target triple')
    for layout in [row['layout'], *alternatives]:
        if f'target datalayout = "{layout}"' in probe:
            row['layout'] = layout
            destination.write_text(json.dumps(facts, indent=2), encoding='utf-8')
            return
    raise SystemExit('Unqualified embedded data layout for ' + target)


def publish(target, output):
    output = output.absolute()
    if output.exists() or output.is_symlink() or not output.parent.is_dir():
        raise SystemExit('Expected a fresh output directory under an existing parent')
    catalog = ROOT / 'runtime_2/platform/embedded.json'
    if target != 'linux-x86_64' and target not in json.loads(catalog.read_bytes())['targets']:
        raise SystemExit('Unknown embedded target')
    php = tool('SCPP_PHP_EXECUTABLE', 'php8.5', 'php')
    clang = tool('SCPP_MOBILE_CLANG', 'clang')
    ar = tool('SCPP_MOBILE_AR', 'llvm-ar', 'llvm-ar-18', 'ar')
    with tempfile.TemporaryDirectory(dir=output.parent, prefix='.scpp-mobile.') as stage:
        work = Path(stage)
        for directory in ['runtime_2/platform', 'source', 'bundle']:
            (work / directory).mkdir(parents=True)
        compiler = ROOT / 'compiler'
        shutil.copytree(compiler, work / 'compiler', ignore=lambda path, names:
                        {'generated', 'tests', 'docs'} if Path(path) == compiler else set())
        for source, dest in [('tools/api_generator', 'tools/api_generator'),
                             ('runtime_2/collections', 'runtime_2/collections'), ('runtime_2/string', 'string')]:
            shutil.copytree(ROOT / source, work / dest)
        stage_catalog(catalog, target, clang, work)
        for name in ['module.json', 'numeric.module.json']:
            shutil.copyfile(ROOT / 'runtime_2' / name, work / 'runtime_2' / name)
        shutil.copyfile(ROOT / 'runtime_2/publish_text.php', work / 'publish_text.php')
        for name in ['publish.php', 'embedded_smoke.c', 'embedded_smoke.h', 'smoke.phs']:
            shutil.copyfile(HERE / name, work / 'source' / name)
        for name in ['observation.phs', 'observation.h', 'observation.json']:
            shutil.copyfile(ROOT / 'runtime_2/platform' / name, work / 'source' / name)
        with (work / "source/observation.phs").open("a") as source:
            source.write("\n" + (ROOT / "runtime_2/platform/embedded.phs").read_text())
        selection = '--embedded-target=' + target
        for args in [['compiler/metadata/publish.php', (work / 'compiler/generated').as_posix(), selection],
                     ['publish_text.php', selection],
                     ['source/publish.php', target, work.as_posix(), clang, ar]]:
            subprocess.run([php, *args], cwd=work, check=True, env=dict(os.environ, ZERO_AR_DATE='1'))
        (work / 'bundle').rename(output)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('target')
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    publish(args.target, args.output)
