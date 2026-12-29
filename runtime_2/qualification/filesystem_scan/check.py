"""Qualify the two installed filesystem scan roles in a disposable Runtime 2 stage."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess

from ownership import verify as verify_ownership


HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
GRANT = {'runtime': {'modules': ['filesystem']}}
ROLES = ('fs_scan', 'scandir')


def run(command, *, cwd=None, env=None, expected=None):
    child = subprocess.run(command, cwd=cwd, env=env, capture_output=True, timeout=20)
    if expected is not None:
        assert (child.returncode, child.stdout, child.stderr) == expected, (command, child)
    return child


def project(work, name, source, *, dependencies=GRANT, general_api=True, suffix='phs'):
    directory = work/name
    directory.mkdir()
    filename = 'main.' + suffix
    (directory/filename).write_text(source)
    (directory/'module.json').write_text(json.dumps(dict(
        name='observe', sources=[filename], general_api=general_api, dependencies=dependencies)))
    return directory


def launcher(stage, app, *args):
    return [os.getenv('PHP', 'php8.5'), stage/'scpp', 'run', app, '--', *args]


def deny(stage, app, diagnostic, *args):
    child = run(launcher(stage, app, *args), cwd=stage)
    assert child.returncode == 1 and not child.stdout and diagnostic.encode() in child.stderr, child
    assert b'Fatal error' not in child.stderr, child


def executable(app):
    return app/'.scpp/debug/compiler/native/program'


def success(names):
    result = f'ok|{len(names)}|'.encode() + b''.join(name + b'\0' for name in sorted(names))
    result += f'|finally:{len(names)}|1'.encode()
    return result + (b':' + names[0] if len(names) == 1 else b'')


def failure(role, invalid=False):
    if role == 'scandir':
        return b'false|finally:1|1'
    error = b'invalid path' if invalid else b'cannot enumerate directory'
    return b'fs_scan: ' + error + b'[]:0|finally:1|1'


def verify_package(stage, work, package, archive, reference):
    app_by_role = {}
    listing = work/'listing-cases'
    listing.mkdir()
    names = [b'.a', b'..real', b'.hidden', b'A', b'a', b'dir-link', b'file-link', b'dangling',
             b'a\x80', b'a\xff', b'name\nline', b'nested', b'x'*255, b'z', b'\x80', b'\xff']
    for path in ('listing', 'empty', 'one', 'sealed', 'listing/nested'):
        (listing/path).mkdir()
    for raw in names:
        if raw not in (b'dir-link', b'file-link', b'dangling', b'nested'):
            with open(os.fsencode(listing/'listing') + b'/' + raw, 'wb'):
                pass
    (listing/'one/only').touch()
    (listing/'sealed/hidden').touch()
    (listing/'listing/nested/child').touch()
    for path, target in [('listing-link', 'listing'), ('listing/dir-link', 'nested'),
                         ('listing/file-link', 'z'), ('listing/dangling', 'missing')]:
        (listing/path).symlink_to(target)

    cases = [
        (['listing'], success(names), ['opened', 'closed'], {}),
        ([listing/'listing'], success(names), ['opened', 'closed'], {}),
        (['listing-link'], success(names), ['opened', 'closed'], {}),
        (['listing/'], success(names), ['opened', 'closed'], {}),
        (['empty'], success([]), ['opened', 'closed'], {}),
        (['one'], success([b'only']), ['opened', 'closed'], {}),
        (['listing/z'], None, ['open failed'], {}),
        (['listing/file-link'], None, ['open failed'], {}),
        (['listing/dangling'], None, ['open failed'], {}),
        (['missing'], None, ['open failed'], {}),
        ([''], None, ['open failed'], {}),
        (['listing', 'nul'], None, [], {}),
        (['sealed'], None, ['open failed'], {'SCAN_OPEN_ERRNO':'13'}),
        (['listing'], None, ['open failed'], {'SCAN_OPEN_ERRNO':'12'}),
        (['listing'], None, ['opened', 'read fault', 'closed'], {'SCAN_READ_AFTER':'0'}),
        (['listing'], None, ['opened', 'read fault', 'closed'], {'SCAN_READ_AFTER':'3'}),
        (['listing'], success(names), ['opened', 'closed', 'close fault'], {'SCAN_CLOSE_FAIL':'1'}),
    ]
    for probe in ('trace', 'records'):
        run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
             HERE/(probe+'.c'), '-o', work/(probe+'.so')], expected=(0, b'', b''))
    for role in ROLES:
        source = (HERE/(role+'.phs')).read_text()
        if reference:
            assert source == (reference/'preview'/role/'main.phs').read_text()
        app = project(work, role, source)
        app_by_role[role] = app
        run(launcher(stage, app, listing/'listing'), cwd=stage, expected=(0, success(names), b''))
        manifest = json.loads((app/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        for command, expected in [(['-d'], [b'libc.so.6']),
                                   (['--dyn-syms', '-W'], [b'opendir@GLIBC_2.2.5', b'readdir@GLIBC_2.2.5',
                                                          b'closedir@GLIBC_2.2.5', b'__errno_location@GLIBC_2.2.5'])]:
            output = subprocess.check_output(['readelf', *command, executable(app)])
            actual = re.findall(rb'Shared library: \[([^\]]+)\]', output) if command == ['-d'] else output
            assert all(value in actual for value in expected), actual
            if command == ['-d']:
                assert actual == expected, actual
        for args, result, trace, injection in cases:
            expected = (0, result if result is not None else failure(role, len(args) == 2),
                        b''.join(marker.encode()+b'\n' for marker in trace))
            env = dict(os.environ, LD_PRELOAD=str(work/'trace.so'), **injection)
            run([executable(app), *args], cwd=listing, env=env, expected=expected)
            if reference:
                run([reference/'preview'/role/'run', *args], cwd=listing, env=env, expected=expected)
        env = dict(os.environ, LD_PRELOAD=str(work/'trace.so'), SCAN_ALLOC_AT='1')
        allocation_trace = b'opened\nmalloc fault\nclosed\n'
        run([executable(app), 'listing'], cwd=listing, env=env,
            expected=(1, b'|finally:1|1', allocation_trace+b'allocation_failed\n'))
        if reference:
            run([reference/'preview'/role/'run', 'listing'], cwd=listing, env=env,
                expected=(1, b'|finally:1|1', allocation_trace+b'std::bad_alloc\n'))
        synthetic = [b'long captured name that must own bytes', b'\xff', b'..real', b'\x80']
        for control in ('reused', 'short', 'outside-nul', 'empty-name'):
            env = dict(os.environ, LD_PRELOAD=str(work/'records.so'), SCAN_RECORD=control)
            answer = success(synthetic) if control == 'reused' else failure(role)
            run([executable(app), 'listing'], cwd=listing, env=env, expected=(0, answer, b'closed\n'))
        for label, dependencies in [('ambient', {}), ('ordinary', {'runtime-filesystem': {'path': str(package)}})]:
            probe = project(work, role+'-'+label, role+'(".");', dependencies=dependencies)
            deny(stage, probe, 'Unknown function: '+role)
        for args in ('', '".", "."'):
            probe = project(work, f'{role}-arity-{len(args)}', f'{role}({args});')
            deny(stage, probe, 'Argument count mismatch')
    php = project(work, 'php-no-general',
                  'take($row, $ok) = scandir("."); if (!$ok) { return 1; } echo count($row);', general_api=False)
    run(launcher(stage, php), cwd=listing/'empty', expected=(0, b'0', b''))
    probe = project(work, 'general-denied', 'fs_scan(".");', general_api=False)
    deny(stage, probe, 'Unknown function: fs_scan')
    for private in ('filesystem_scan_framed', 'filesystem_scan_into', 'filesystem_scan_compare',
                    'filesystem_scan_swap', r'filesystem\scan_names', r'filesystem\scan_names_or_false'):
        probe = project(work, private.split('\\')[-1], private+'(".");')
        deny(stage, probe, 'Unknown function: '+private)
    for flavor in ('cpp', 'js', 'py'):
        call = 'is_success(fs_scan("."))'
        code = f'if {call}:\n    return 0\nreturn 1\n' if flavor == 'py' else f'if ({call}) {{return 0;}} return 1;'
        probe = project(work, 'general-'+flavor, code, general_api=flavor != 'cpp', suffix=flavor)
        run(launcher(stage, probe), cwd=stage, expected=(0, b'', b''))
        probe = project(work, 'alias-denied-'+flavor, 'scandir(".")' + ('' if flavor == 'py' else ';'), suffix=flavor)
        deny(stage, probe, 'Unknown function: scandir')

    archive_bytes = archive.read_bytes()
    try:
        archive.unlink()
        for app in app_by_role.values():
            deny(stage, app, 'Missing or stale archive for runtime-filesystem', listing/'listing')
        archive.write_bytes(archive_bytes[:-1]+bytes([archive_bytes[-1]^1]))
        for app in app_by_role.values():
            deny(stage, app, 'Missing or stale archive for runtime-filesystem', listing/'listing')
    finally:
        archive.write_bytes(archive_bytes)
    for app in app_by_role.values():
        run(launcher(stage, app, listing/'listing'), cwd=stage, expected=(0, success(names), b''))
    print('17 filesystem cases and 4 bounded record controls per role. Public gates and warm archive recovery passed.')


def frozen(stage, work):
    fixture = REPO/'compiler/tests/fixtures/lowered_ir/runtime_module/main.phs'
    source = fixture.read_text()
    start = source.index('take($entries, $error, $ok) = fs_scan("listing");')
    end = source.index('$fields = explode', start)
    app = project(work, 'frozen-scan', source[start:end])
    listing = app/'listing'
    listing.mkdir()
    for name in ('z.txt', 'A.txt'):
        (listing/name).touch()
    (app/'empty-listing').mkdir()
    run(launcher(stage, app), cwd=app, expected=(0, b'|A.txt:z.txt|z.txt', b''))
    print('The original frozen scan block matched its exact expected output.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-reference', type=Path)
    parser.add_argument('--allocation-baseline', type=Path, help='Previously published staged SDK for phase and peak comparison')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    stage, work = args.stage.resolve(), args.work.resolve()
    work.mkdir()
    catalog = stage/'runtime_2/module.json'
    original = catalog.read_bytes()
    before = json.loads(original)
    assert 'filesystem' not in before['modules'], 'Expected a stage without a filesystem publisher'
    probe = project(work, 'absent', 'fs_scan(".");')
    deny(stage, probe, 'Unknown submodule: runtime::filesystem')
    try:
        child = run([os.getenv('PHP', 'php8.5'), stage/'publish_filesystem.php'], cwd=stage)
        assert not child.returncode and not child.stderr, child
        generation = child.stdout.decode().strip()
        assert re.fullmatch('[a-f0-9]{64}', generation), generation
        expected = json.loads(original)
        expected['modules']['filesystem'] = 'filesystem'
        assert json.loads(catalog.read_bytes()) == expected
        package = stage/'runtime_2/filesystem'
        interface = json.loads((package/generation/'interface.json').read_text())
        assert len(interface['functions']) == 39
        for name, result in [('scan_names', 'result<vector<string>>'), ('scan_names_or_false', 'result_or_false<vector<string>>')]:
            row = interface['functions']['filesystem\\'+name]
            assert row['result'] == result and row['abi'] == 'ordinary-v2', row
            assert row['parameters'] == [dict(name='path', mode='readonly_reference', type='string')], row
        archive, = [package/generation/(digest+'.a') for digest in interface['archives']]
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
        print(archive, flush=True)
        sources = stage/'filesystem'
        detached = work/'detached-filesystem'
        sources.rename(detached)
        try:
            verify_package(stage, work, package, archive, args.native_reference)
            frozen(stage, work)
            if args.sanitize:
                verify_ownership(stage, work, project, launcher, args.allocation_baseline.resolve() if args.allocation_baseline else None)
        finally:
            detached.rename(sources)
    finally:
        catalog.write_bytes(original)


if __name__ == '__main__':
    main()
