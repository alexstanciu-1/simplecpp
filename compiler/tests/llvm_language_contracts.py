"""Run the shared language fixtures against native LLVM in one selected syntax flavor."""
from importlib import import_module
from pathlib import Path
import sys
import tempfile

name, flavor = sys.argv[2].split('-')
fixture_name, _, group = name.partition('__')
fixture = import_module(fixture_name + '_native')
with tempfile.TemporaryDirectory(prefix='scpp-llvm-language-') as tmp:
    root = Path(tmp)
    if group:
        fixture.prove(root, flavor, group=group)
    else:
        fixture.prove(root, flavor)
    if name == 'undefined_key' and flavor == 'php':
        fixture.python_identity(root)
    if name == 'abstract_trait_hooks':
        variant = root / 'signatures'
        variant.mkdir()
        fixture.signatures(variant, flavor)
