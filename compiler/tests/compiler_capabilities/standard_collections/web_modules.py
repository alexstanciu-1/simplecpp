"""On-demand offline FastCGI and Webview gate. Use the same pins as fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/web_modules.py WORK [--production] [--sanitize]

Modules are independent. Configured SDKs exercise inert handles and private copied
header rows. No FastCGI listener, window, display, or network service is started.
"""
from contextlib import contextmanager
from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import sys
import tempfile

from census import compile_one
from fields import clients
from module_preflight import PROBE
from modules import generated
from run import CHECK, FLAGS, ROOT, TARGETS, Client, execute, run

WEBVIEW = r'''
struct State { public ui_window $window; public webview $view; public ui_event $event; }
$state State;
$view = $state->view;
$event = $state->event;
if (is_success(webview_create($state->window))) { return 1; }
if (isset(ui_event_webview($event))) { return 2; }
if (webview_message_id($event) !== 0 || webview_message_command($event) !== "") { return 3; }
if (webview_message_payload_json($event) !== "null") { return 4; }
if (is_success(webview_load_html($view,"<p/>")) || is_success(webview_load_app($view,"missing"))) { return 5; }
if (is_success(webview_load_url($view,"")) || is_success(webview_eval($view,""))) { return 6; }
if (is_success(webview_reply_ok($view,1,"null")) || is_success(webview_reply_error($view,1,"err","x"))) { return 7; }
webview_close($view);
webview_close($state->view);
echo "ok";
'''
FCGI = r'''
// Compile all operations without starting a listener or sending a request.
function never_called(fcgi_exchange $exchange): void {
    $listener = fcgi_listen("", 0);
    $pending = fcgi_accept($listener, 0);
    $copy = fcgi_request_read($exchange);
    fcgi_response_header($exchange, "X-ID", $copy->body);
    fcgi_reply($exchange, 200, "");
    if (isset($pending)) { fcgi_abandon($pending); }
    fcgi_close($listener);
}
struct State { public fcgi_exchange $exchange; public fcgi_listener $listener; public fcgi_request $request; }
$state State;
$alias = $state->listener;
fcgi_close($alias);
fcgi_close($state->listener);
$snapshot = $state->request;
$names = $snapshot->header_names;
$values = $snapshot->header_values;
$names[] = "X-ID";
$values[] = "N\0L";
if (count($snapshot->header_names) !== 0 || count($snapshot->header_values) !== 0) { return 1; }
if ($snapshot->method !== "" || $snapshot->path !== "" || $snapshot->query_string !== "" || $snapshot->body !== "") { return 2; }
echo "ok";
'''


def provider_inputs(pkg, alias):
    artifacts = json.loads((ROOT / f'runtime/{alias}.module.json').read_text())['artifacts']
    deps = [pkg / path.removeprefix('../build/clang/') for path in artifacts[1:]]
    return [pkg / f'modules/{alias}/provider.a', *deps]


def projections(base, sdk):
    """Call the installed field wrappers on nonempty rows without opening a socket."""
    profile = json.loads((sdk / 'interface.json').read_text())['modules']['fcgi']
    declarations = '#include <scpp/fcgi/fcgi_request.hpp>\n#include "string_list.hpp"\n'
    for field in ('header_names', 'header_values'):
        symbol = profile['field:fcgi_request:' + field]['symbol']
        declarations += f'extern "C" void {symbol}(void*, const void*);\nconstexpr auto read_{field} = &{symbol};\n'
    source = base / 'request.cpp'
    source.write_text(declarations + PROBE)
    run('clang++', *FLAGS, *CHECK, '-I', sdk, '-I', ROOT / 'runtime_next/string',
        '-I', ROOT / 'compiler/05_backend/native', source, *provider_inputs(sdk, 'fcgi'),
        sdk / 'provider.a', sdk / 'libscpp_llvm_support.a', '-o', base / 'request')
    execute(base / 'request', '')


@contextmanager
def repinned(client, api, overrides, omitted=()):
    """Re-pin without mutating the source SDK or copying every shared library."""
    data = json.dumps(api, separators=(',', ':')).encode()
    package = client.base / sha256(data).hexdigest()
    overrides['interface.json'] = data
    if not package.exists():
        def unchanged(folder, entries):
            parent = Path(folder).relative_to(client.pkg)
            return {name for name in entries if (parent/name).as_posix() in overrides
                    or (parent/name).as_posix() in omitted}
        shutil.copytree(client.pkg, package, copy_function=os.link, ignore=unchanged)
        for name, value in overrides.items():
            (package / name).write_bytes(value)
    config = client.config.read_bytes()
    try:
        yield Client(client.base, client.consumer, package, client.target)
    finally:
        client.config.write_bytes(config)


def missing_types(client):
    # Removing a type must also remove every native call that consumes or
    # returns it, including inferred carrier results and cross-module inputs.
    for alias, name in [('webview', 'webview'), ('ui', 'ui_event'), ('ui', 'ui_window'),
                        ('fcgi', 'fcgi_request'), ('process', 'process_output'),
                        ('curl', 'curl_response'), ('io', 'file_stream')]:
        api = json.loads((client.pkg / 'interface.json').read_text())
        profile = api['modules'].get(alias, {})
        if 'type:' + name not in profile:
            continue
        omitted = profile.pop('type:' + name)['headers']
        for field in [key for key in profile if key.startswith('field:' + name + ':')]:
            del profile[field]
        for header in omitted:
            del api['files'][header]
        with repinned(client, api, {}, omitted) as reduced:
            reduced.build('bad-type', 'return 0;', modules=(alias,), error='Missing SDK type ' + name + ' for ')


def partial(client, alias, api):
    overrides = {}
    if alias == 'webview':
        # The provider directly consumes UI state even if the application only names Webview.
        name = 'webview.module.json'
        old = (client.pkg / name).read_bytes()
        new = old.replace(b'{"modules":["ui"]}', b'{}')
        assert new != old
        api['files'][name] = sha256(new).hexdigest()
        overrides[name] = new
    else:
        del api['modules'][alias]['field:fcgi_request:header_values']
    with repinned(client, api, overrides) as reduced:
        if alias == 'webview':
            reduced.build(alias, WEBVIEW, modules=(alias,), error='Missing SDK requirement for webview')
        else:
            reduced.build(alias, FCGI, modules=(alias,), error='Unknown field fcgi_request.header_values')
            single = 'struct R { public fcgi_request $r; } $r R; echo count($r->r->header_names);'
            out, _, _ = reduced.build(alias, single, modules=(alias,))
            execute(out / 'bin/program', '0')


def check(client, sanitized, alias, source):
    sdk = client.pkg
    api = json.loads((sdk / 'interface.json').read_text())
    inputs = provider_inputs(sdk, alias)
    manifest = sdk / f'{alias}.module.json'
    if alias not in api['modules']:
        assert not manifest.exists() and not any(p.exists() for p in inputs)
        client.build(alias, source, modules=(alias,), error='Unknown submodule: runtime::' + alias)
        print(client.name, alias, 'absent')
        return
    assert len(api['modules'][alias]) == (12 if alias == 'fcgi' else 13)
    assert json.loads(manifest.read_text())['artifacts'] == [p.relative_to(sdk).as_posix() for p in inputs]
    for path in inputs:
        assert not path.is_symlink() and sha256(path.read_bytes()).hexdigest() == api['files'][path.relative_to(sdk).as_posix()]
    if alias == 'webview':
        inputs.extend(provider_inputs(sdk, 'ui'))
        client.build(alias, 'function denied(webview $view):void {}', modules=('ui',), error='requires module runtime-webview')
    else:
        for field in ('header_values', 'header_names'):
            write = f'function denied(fcgi_request $r):void {{ $r->{field}[] = "x"; }}'
            client.build(alias, write, modules=(alias,), error='Runtime properties are read-only')
        if client.target == 'cpp':
            projections(client.base, sanitized or sdk)
    out, _, paths = client.build(alias, source, modules=(alias,))
    assert all(paths.count(path) == 1 for path in inputs)
    execute(out / 'bin/program', 'ok')
    if sanitized:
        client.sanitize(out, paths, sanitized, 'ok')
    _, report, _ = client.build(alias, source, modules=(alias,))
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    changed = source.replace('echo "ok";', 'echo "edited";')
    out, _, _ = client.build(alias, changed, modules=(alias,))
    execute(out / 'bin/program', 'edited')
    client.build(alias, changed, error='requires module runtime-')
    partial(client, alias, api)
    dependency = inputs[1]
    original = dependency.read_bytes()
    try:
        dependency.unlink()
        client.build(alias, changed, modules=(alias,), error='Incompatible string SDK artifact')
        dependency.write_bytes(original + b' ')
        client.build(alias, changed, modules=(alias,), error='Incompatible string SDK artifact')
    finally:
        dependency.write_bytes(original)
    out, _, _ = client.build(alias, changed, modules=(alias,))
    fresh, _, _ = client.build(alias + '-fresh', changed, modules=(alias,))
    assert generated(fresh) and generated(fresh) == generated(out)
    execute(out / 'bin/program', 'edited')
    _, _, links = client.build(alias, 'return 0;')
    assert all(p not in links for p in inputs)
    print(client.name, alias, 'offline link, execution, partial pin and incremental checks passed', flush=True)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='web-modules-', dir=work))
    print('Trial', trial, flush=True)
    if '--production' in sys.argv:
        pin = work / 'sdk-cpp'
        profile = json.loads((pin / (pin/'current').read_text().strip() / 'interface.json').read_text())
        config = trial / 'production.json'
        flags = [*FLAGS, '-I', str(ROOT/'runtime/generated/public')]
        config.write_text(json.dumps(dict(cxx='clang++', cache=str(trial/'cache'), flags=flags)))
        for alias, body in [('fcgi', FCGI), ('webview', WEBVIEW)]:
            if alias not in profile['modules']:
                continue
            for target in TARGETS:
                row = compile_one(ROOT, ROOT/'build/clang', config, trial/alias/target, body, target, modules=[alias])
                assert row == ['run', 0, 'ok'.encode().hex(), ''], row
            print('production', alias, 'C++ and LLVM offline checks passed', flush=True)
    for client, sanitized in clients(work, trial):
        missing_types(client)
        check(client, sanitized, 'fcgi', FCGI)
        check(client, sanitized, 'webview', WEBVIEW)


if __name__ == '__main__':
    main()
