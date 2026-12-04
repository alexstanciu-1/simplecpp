"""Materialize a stage 3 source checkpoint with a complete catalog of reachable contracts."""
import json
from pathlib import Path
import shutil

sample = Path(__file__).resolve().parents[1]


def dispatch(names):
    body = ['function contract_stock(SalesRequest $request, int $night): NightlyStock {']
    for name in names:
        body.append(f'    if ($request->property === "{name}") {{ return {name}_offer($request, $night); }}')
    body.extend(['    $missing NightlyStock;', '    $missing->night = -1;', '    return $missing;', '}'])
    return '\n'.join(body) + '\n'


def materialize(app, target):
    manifest = json.loads((sample/'module.json').read_bytes())
    common = [f for f in manifest['sources'] if not f.startswith('contracts/') and f != 'catalog.phs']
    count = sum((sample/f).stat().st_size for f in common)
    chosen = []
    for f in manifest['sources']:
        if not f.startswith('contracts/'):
            continue
        chosen.append(f)
        count += (sample/f).stat().st_size
        catalog = dispatch([Path(path).stem for path in chosen])
        if count + len(catalog.encode()) >= target:
            break
    assert count + len(catalog.encode()) >= target
    for f in common + chosen:
        (app/f).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(sample/f, app/f)
    (app/'catalog.phs').write_text(catalog)
    manifest['sources'] = dict.fromkeys([*common, 'catalog.phs', *chosen], 'php')
    (app/'module.json').write_text(json.dumps(manifest, indent=2)+'\n')
    return count + len(catalog.encode())
