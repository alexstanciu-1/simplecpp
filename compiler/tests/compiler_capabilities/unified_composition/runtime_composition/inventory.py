"""Generate isolated publication profiles and check the Goal A inventory. Run from the repository root."""
import csv
import json
from pathlib import Path
import re
import subprocess
import sys

out = Path(sys.argv[1]).resolve()
out.mkdir(parents=True)
facts = Path('build/clang/native-layout')
baseline = Path('specs/planning/unified_generics')
modules = list(json.loads(Path('runtime/module.json').read_text())['modules'])
# Webview implies UI, so attribute shared keys to the prerequisite.
modules.remove('webview')
modules.append('webview')
profile = out / 'profile.cmake'
profile.write_text('cmake_policy(SET CMP0077 NEW)\nset(CMAKE_CURRENT_BINARY_DIR "${OUT}")\ninclude(cmake/RuntimePublication.cmake)\n')


def generate(name, enabled):
    folder = out / name
    folder.mkdir()
    flags = [f'-DSCPP_ENABLE_{module.upper()}=ON' for module in enabled]
    subprocess.run(['cmake', f'-DOUT={folder}', *flags, '-P', profile], check=True)
    for target in (['compiler', 'runtime'] if name in ('base', 'all') else ['compiler']):
        subprocess.run(['php', 'tools/api_generator/generate.php', 'emit-' + target, 'runtime/metadata/runtime.json',
                        folder / 'runtime-publication.json', facts / 'facts.json', facts / 'context.json',
                        folder / target], check=True, stdout=subprocess.DEVNULL)
    directory = folder / 'compiler/types'
    names = {t for f in ('vectors', 'hashes', 'carriers')
             for t in re.findall(r'^final class type_(\w+) ', (directory / (f + '.php')).read_text(), re.M)}
    names -= {'true_sentinel', 'false_sentinel'}
    keys = {}
    for line in (directory / 'registry.php').read_text().splitlines():
        if ':func:' not in line or '=>' not in line:
            continue
        for key in re.findall(r"'(\w+:func:\w+)'", line.split('=>')[0]):
            if key in keys:
                raise ValueError(f'Duplicate {key} in {name}')
            keys[key] = set(re.findall(r'\btype_(\w+)::(?:instance|class)', line)) & names
    return names, keys


def check(suffix, rows):
    path = out / ('goal_a_' + suffix + '.csv')
    with path.open('w') as stream:
        csv.writer(stream, lineterminator='\n').writerows(rows)
    if path.read_bytes() != (baseline / path.name).read_bytes():
        raise ValueError(f'Publication changed. Review {path} against {baseline / path.name}')


core, initial = generate('base', [])
profiles = {module: generate(module, [module]) for module in modules}
types, bindings = generate('all', modules)
origin = dict.fromkeys(initial, 'base')
for name, (_, keys) in profiles.items():
    for key in keys:
        origin.setdefault(key, name)
if set(origin) != set(bindings) or types != core.union(*(t for t, _ in profiles.values())):
    raise ValueError('Combined profile and individual publications disagree')
for key, owner in origin.items():
    if bindings[key] != (initial if owner == 'base' else profiles[owner][1])[key]:
        raise ValueError(f'Different dependencies for {key} in {owner} and combined profile')
rows = [['generated_type', 'publication_request', 'direct_source_function_keys']]
for t in sorted(types):
    owners = sorted(m for m, (names, _) in profiles.items() if t in names)
    rows.append([t, 'core' if t in core else '+'.join(owners), sum(t in names for names in bindings.values())])
check('types', rows)
rows = [['first_profile', 'source_key', 'direct_generated_types']]
for key in sorted(bindings, key=lambda k: (origin[k], k)):
    if bindings[key]:
        rows.append([origin[key], key, ' '.join(sorted(bindings[key]))])
check('bindings', rows)
print(f'{len(modules)+2} profiles, {len(core)} core types, {len(types)} combined, {len(rows)-1}/{len(bindings)} direct keys')
