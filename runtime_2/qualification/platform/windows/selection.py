"""Check the per-application Windows package, import service and runtime DLL selection."""

from hashlib import sha256
import json
from pathlib import Path


WIDE_MANIFEST = Path(__file__).resolve().parents[2] / 'wide_selection/module.json'
WIDE = set(json.loads(WIDE_MANIFEST.read_bytes())['dependencies']['runtime']['modules'])
COMPANIONS = {
    'json': {'json-document', 'json-reader', 'json-structural'},
    'datetime': {'datetime-clock', 'datetime-date', 'datetime-strtotime'},
}
IMPORTS = {
    'io': {'io-unix-endpoints-v1'},
    'ui': {'ui-gtk3-v1'},
    'webview': {'ui-gtk3-v1', 'webview-host-v1'},
    'curl': {'curl-lifecycle-companion'},
    'fcgi': {'fcgi-host-v1'},
}


def inspect(sdk, app, mode, product, module):
    catalog = sdk / 'runtime_2'
    manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1'
    assert not any(manifest.get(key) for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
    assert not any(manifest['adapters'].values())
    links = list(map(Path, manifest['link_inputs']))
    selected = {path.relative_to(catalog).parts[0] for path in links}
    defaults = set(json.loads((catalog / 'module.json').read_bytes())['defaults'])
    assert selected & WIDE == {module} - {'numeric'}, (module, selected)
    assert selected <= defaults | {module} | COMPANIONS.get(module, set()), (module, selected)
    assert len(set(links)) == len(links)
    for name in selected:
        package = catalog / name
        generation = package / json.loads((package / 'module.json').read_bytes())['publication']
        receipt = json.loads((generation / 'interface.json').read_bytes())
        expected = [generation / (digest + '.a') for digest in receipt['archives']]
        assert expected and [p for p in links if p.is_relative_to(package)] == expected, (module, links)
        for library in expected:
            assert sha256(library.read_bytes()).hexdigest() == library.stem
    roles = set(manifest.get('runtime_import_services', []))
    assert roles == IMPORTS.get(module, set()), (module, roles)
    assert not any(key.startswith(('runtime_ui_', 'runtime_webview_', 'runtime_curl_', 'runtime_mysqli_', 'runtime_fcgi_'))
                   for key in manifest)
    dlls = manifest.get('runtime_dll_services', [])
    assert dlls == (['mysqli-connector-companion'] if module == 'mysqli' else []), (module, dlls)
    peers = list(product.parent.glob('*.dll'))
    if dlls:
        assert peers == [product.parent / 'libmariadb.dll'], peers
        package = catalog / 'mysqli'
        generation = package / json.loads((package / 'module.json').read_bytes())['publication']
        receipt = json.loads((generation / 'runtime-dlls.json').read_bytes())
        assert sha256(peers[0].read_bytes()).hexdigest() == receipt['files'][0]['sha256']
    else:
        assert not peers, peers
