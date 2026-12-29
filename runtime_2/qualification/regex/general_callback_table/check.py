"""Compare the General callback table with the native preview and existing archive pins."""

import importlib.util
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_boxed_match_check', HERE.parent / 'boxed_match/check.py')
boxed_match = importlib.util.module_from_spec(spec)
spec.loader.exec_module(boxed_match)
check = boxed_match.check


def app(work, name, source, general=True, extra=()):
    directory = work / name
    directory.mkdir()
    manifest = json.loads((HERE / 'module.json').read_bytes())
    manifest.update(name=name, entry='main' + source.suffix, sources=['main' + source.suffix, *extra], general_api=general)
    (directory / 'module.json').write_text(json.dumps(manifest))
    (directory / manifest['entry']).write_bytes(source.read_bytes())
    for item in extra:
        (directory / item).write_bytes((HERE / item).read_bytes())
    return directory


def preview_regex(preview, work):
    artifact = work / 'preview_regex.o'
    # Compile against the current generated capture-row headers instead of a cached regex archive.
    built = subprocess.run(['clang++-18', '-O1', '-std=c++23', '-stdlib=libc++',
                            '-I', preview / 'runtime/generated/public', '-I', preview / 'runtime/generated/private',
                            '-I', preview / 'runtime/include', '-c', preview / 'runtime/src/regex/regex.cpp', '-o', artifact],
                           capture_output=True, timeout=30)
    assert built.returncode == 0, built.stderr
    return artifact


def native_program(preview, project, work, regex):
    bundle = work / (project.name + '-preview')
    prepared = subprocess.run(['php8.5', preview / 'compiler/main.php', 'project', project,
                               preview / 'build/clang/native-layout/facts.json', bundle, '--native-reference', '--ir-cpp'],
                              capture_output=True, timeout=15)
    assert prepared.returncode == 0, prepared.stderr
    manifest = json.loads((bundle / 'manifest.json').read_bytes())
    program = work / (project.name + '-native')
    archives = [path for path in manifest['link_inputs'] if Path(path).name != 'libscpp_regex.a']
    built = subprocess.run(['clang++-18', '-O1', '-std=c++23', '-stdlib=libc++', '-I', preview / 'runtime/generated/public',
                            *[bundle / unit for unit in manifest['translation_units']], regex, *archives, '-o', program],
                           capture_output=True, timeout=30)
    assert built.returncode == 0, built.stderr
    return check.invoke(program)


def installed(stage, project, profile, behavior):
    _, pin, metadata = boxed_match.package(stage)
    roles = metadata['functions']
    assert 'regex\\regex_replace_callback_array' not in roles
    export = roles['regex\\callback_table_scalar']['symbol']
    flags = ['--release'] if profile == 'release' else []
    result = check.invoke(stage / 'scpp', 'build', project, *flags)
    assert result.returncode == 0 and not result.stderr, result
    generated = project / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    check.check_archives(stage, pin, manifest['link_inputs'])
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    assert '@' + export + '(' in ir and 'pcre2_compile_8' not in ir
    executable = check.invoke(Path(result.stdout.decode().strip()))
    assert (executable.returncode, executable.stdout, executable.stderr) == behavior, executable


def verify(preview, stock, boxed, work):
    work.mkdir(parents=True)
    phs = app(work, 'general_phs', HERE / 'main.phs')
    cpp = app(work, 'general_cpp', HERE / 'caller.cpp', general=False, extra=('rules.phs',))
    js = app(work, 'general_js', HERE / 'caller.js', extra=('rules.phs',))
    invalid_limit = app(work, 'limit_failure', HERE / 'limit_failure.phs')
    regex = preview_regex(preview, work)
    for project in (phs, cpp, js, invalid_limit):
        native = native_program(preview, project, work, regex)
        behavior = native.returncode, native.stdout, native.stderr
        if project is invalid_limit:
            assert behavior == (1, b'prior' * 20, b'regex limit must be -1 or nonnegative\n'), native
        else:
            assert native.returncode == 0 and not native.stderr and native.stdout, native
        for stage in (stock, boxed):
            for profile in ('debug', 'release'):
                installed(stage, project, profile, behavior)

    for name in ('phs', 'js'):
        source = HERE / ('main.phs' if name == 'phs' else 'caller.js')
        hidden = app(work, 'missing_opt_in_' + name, source, general=False,
                     extra=('rules.phs',) if name == 'js' else ())
        denied = check.invoke(stock / 'scpp', 'build', hidden)
        assert denied.returncode == 1 and b'Unknown function: regex_replace_callback_array' in denied.stderr, denied

    extra_count = app(work, 'extra_php_count', HERE / 'main.phs')
    (extra_count / 'main.phs').write_text(
        '$count = 77; regex_replace_callback_array(["/a/" => fn($row) => "x"], "a", -1, $count);')
    denied = check.invoke(stock / 'scpp', 'build', extra_count)
    assert denied.returncode == 1 and b'Argument count mismatch' in denied.stderr, denied

    named = app(work, 'named_arguments', HERE / 'main.phs')
    (named / 'main.phs').write_text(
        'regex_replace_callback_array(table: ["/a/" => fn($row) => "x"], subject: "a", limit: 1);')
    denied = check.invoke(stock / 'scpp', 'build', named)
    assert denied.returncode == 1 and b'with published parameter names' in denied.stderr, denied

    wrong_row = app(work, 'wrong_php_row', HERE / 'main.phs')
    (wrong_row / 'main.phs').write_text(
        '$table hash<function<string(mixed)>,string> = ["/a/" => fn($row) => "x"];'
        'regex_replace_callback_array($table, "a");')
    denied = check.invoke(boxed / 'scpp', 'build', wrong_row)
    assert denied.returncode == 1 and b'regex_replace_callback_array requires hash<function<string(' in denied.stderr
    assert b'received hash<function<string(mixed)>, string>' in denied.stderr, denied


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('General callback tables match native and use the exact installed PHP table archive in Debug and Release')
