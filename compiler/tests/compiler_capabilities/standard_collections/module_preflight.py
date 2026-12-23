"""Offline generated Webview/FastCGI interface preflight. Run from the checkout root.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/module_preflight.py WORK

Use the ten-module build and WORK/sdk-{cpp,llvm} pins. The test only executes
copies from a local request record. It never loads FastCGI or WebKit.
"""
import json
from pathlib import Path
import shutil
import sys
import tempfile

from module_census import inventory
from run import CHECK, FLAGS, ROOT, TARGETS, Client, execute, run

PROBE = r'''
#include <string_view>

int main() {
    scpp_ir::buffer_owner<scpp::string> names;
    scpp_ir::buffer_owner<scpp::string> values;
    constexpr char payload[] = "long value with an embedded\0zero byte";
    {
        scpp::fcgi_request request;
        names.append(scpp::string{"prior", 5});
        read_header_names(&names, &request);
        if (names.size()) return 1;
        request.header_names.emplace_back("X-ID", 4);
        request.header_names.emplace_back("X-ID", 4);
        request.header_values.emplace_back(payload, sizeof(payload)-1);
        request.header_values.emplace_back("", 0);
        read_header_names(&names, &request);
        read_header_values(&values, &request);
    }
    if (names.size() != 2 || values.size() != 2) return 2;
    auto bytes = [](const scpp::string& cell) {
        return std::string_view(cell.data(), static_cast<std::size_t>(cell.size()));
    };
    if (bytes(names.at(0)) != "X-ID" || bytes(names.at(1)) != "X-ID") return 3;
    if (bytes(values.at(0)) != std::string_view(payload, sizeof(payload)-1) || values.at(1).size()) return 4;
}
'''


def render(trial):
    # Reuse the configured target and extend only this private metadata copy.
    build = ROOT/'build/clang'
    demand = json.loads((build/'runtime-publication.json').read_text())
    assert 'ui' in demand['resource_modules']
    for alias in ('webview', 'fcgi'):
        module = ROOT/'runtime/metadata'/(alias + '_publication.json')
        demand['resource_modules'][alias] = json.loads(module.read_text())
    local = trial/'build/clang'
    local.mkdir(parents=True)
    (local/'native-layout').symlink_to(build/'native-layout', target_is_directory=True)
    for folder in ('runtime', 'tools'):
        (trial/folder).symlink_to(ROOT/folder, target_is_directory=True)
    publication = local/'runtime-publication.json'
    publication.write_text(json.dumps(demand))
    shutil.copytree(ROOT/'compiler', trial/'compiler',
                    ignore=shutil.ignore_patterns('tests', 'examples', 'docs', 'generated'))
    run('php', 'tools/api_generator/generate.php', 'emit-compiler', 'runtime/metadata/runtime.json',
        publication, build/'native-layout/facts.json', build/'native-layout/context.json', trial/'compiler/generated')
    run('php', Path(__file__).with_suffix('.php'), trial)
    (trial/'runtime').unlink()  # The consumer sees no production modules.
    (trial/'app').mkdir()
    (trial/'probe.cpp').write_text('#include "declarations.hpp"\n#include "projections.inc"\n#include "fields.inc"\n' + PROBE)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='module-preflight-', dir=work))
    print('Trial', trial, flush=True)
    render(trial)
    reports = []
    for target in TARGETS:
        pin = work/('sdk-' + target)
        sdk = Path(run('php', 'runtime_next/string/package.php', 'check', pin).stdout.strip())
        modules = json.loads((sdk/'interface.json').read_text())['modules']
        assert 'ui' in modules and 'fcgi' not in modules and 'webview' not in modules
        # A compiler with these declarations must still respect the installed
        # module manifest. Also check the active profile in each real SDK.
        base = trial/target
        base.mkdir()
        inventory(base, sdk)
        reports.append(json.loads((base/'grants.json').read_text()))
        for consumer in TARGETS:
            client = Client(base, trial, sdk, consumer)
            for alias, name in [('webview', 'webview'), ('fcgi', 'fcgi_request')]:
                source = f'function check({name} $unused): void {{}}'
                client.build(alias, source, error='requires module runtime-' + alias)
                client.build(alias, source, modules=(alias,), error='Unknown submodule: runtime::' + alias)
        # Public declarations must compile without any provider-private headers.
        flags = ['clang++', *FLAGS, '-I', trial/'public', '-I', sdk]
        run(*flags, '-x', 'c++', '-fsyntax-only', trial/'declarations.hpp')
        exe = trial/('probe-' + target)
        run(*flags, *CHECK, '-I', ROOT/'runtime_next/string', '-I', ROOT/'compiler/05_backend/native',
            trial/'probe.cpp', sdk/'provider.a', sdk/'libscpp_llvm_support.a', '-o', exe)
        execute(exe, '')
        print(target, 'SDK, Webview and FastCGI declarations, two sanitized field projections passed')
    assert reports[0] == reports[1], 'C++ and LLVM grant profiles differ'


if __name__ == '__main__':
    main()
