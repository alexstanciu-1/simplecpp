"""Verify libphp recipe bytes. Supply a PHP 8.5 embed library and its matching include directory."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('library', type=Path)
parser.add_argument('include', type=Path)
args = parser.parse_args()
library = args.library.resolve(strict=True)
include = args.include.resolve(strict=True)
probe = Path(__file__).resolve().parent
repo = probe.parents[4]
bridge = repo / 'compiler-scpp/bridge/api_generator'
with TemporaryDirectory() as work:
    binary = Path(work) / 'argument'
    subprocess.run([
        'cc', '-D_GNU_SOURCE', '-std=c17', '-Wall', '-Wextra', '-Werror',
        *[f'-I{path}' for path in [bridge, include, include / 'main', include / 'Zend', include / 'TSRM']],
        probe / 'argument.c', bridge / 'concrete_type.c', library,
        f'-Wl,-rpath,{library.parent}', '-o', binary,
    ], check=True)
    env = dict(os.environ, PHP_INI_SCAN_DIR='')
    actual = subprocess.check_output([
        binary, repo / 'tools/api_generator/php/input.php', repo / 'tools/api_generator/php/render.php',
        bridge / 'concrete_type.php', probe / 'recipes.php',
    ], env=env)
    expected = subprocess.check_output(['php', '-n', probe / 'expected.php'], cwd=repo)
    if actual != expected:
        raise SystemExit('Embedded and CLI recipe outputs differ')
    task, keyed = json.loads(actual)
    print(f'Byte-identical async header ({len(task)} bytes) and keyed hash ({len(keyed)} bytes)')
