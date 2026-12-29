"""Qualify a regex callback retaining an explicitly owned class receiver."""

import importlib.util
import json
from pathlib import Path
import re
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_general_table_check', HERE.parent / 'general_callback_table/check.py')
general = importlib.util.module_from_spec(spec)
spec.loader.exec_module(general)
single = general.boxed_match
check = single.check


def app(work, name, source):
    directory = work / name
    directory.mkdir()
    (directory / 'module.json').write_bytes((HERE / 'module.json').read_bytes())
    (directory / 'main.phs').write_bytes((HERE / source).read_bytes())
    return directory


def check_environment(project, profile):
    generated = project / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    environments = re.findall(r'^%(Q_lambda_\w+_env) = type \{ %Q_callable_[^\n]+, ptr \}$', ir, re.MULTILINE)
    assert len(environments) == 1, environments
    environment = environments[0]
    finish = re.search(r'define internal void @finish\.' + environment + r'\([^\n]+\n(.*?)\n\}', ir, re.DOTALL)
    assert finish and 'call void @release(ptr %child.1)' in finish[1], finish
    allocate = re.search(r'define i64 @fn_Q_\w+_member_8_callback\([^\n]+\n(.*?)\n\}', ir, re.DOTALL)
    assert allocate and f'%{environment} zeroinitializer' in allocate[1] and '@retain(' in allocate[1], allocate


def installed(stage, project, oracle, roles):
    _, pin, metadata = single.package(stage)
    exports = [metadata['functions']['regex\\' + role]['symbol'] for role in roles]
    for profile in ('debug', 'release'):
        single.build_boxed(stage, project, profile, pin, exports, oracle)
        check_environment(project, profile)


def verify(preview, stock, boxed, work):
    work.mkdir(parents=True)
    typed = app(work, 'receiver_typed', 'main.phs')
    boxed_table = app(work, 'receiver_boxed', 'boxed.phs')
    regex = general.preview_regex(preview, work)
    typed_reference = general.native_program(preview, typed, work, regex)
    assert (typed_reference.returncode, typed_reference.stdout, typed_reference.stderr) == (
        0, b'1a2b:2:0\n3c:1\nthrow:2:1\n3c:1:2', b'',
    ), typed_reference
    for stage in (stock, boxed):
        installed(stage, typed, typed_reference.stdout, ('callback_scalar', 'callback_table_scalar'))

    boxed_reference = general.native_program(preview, boxed_table, work, regex)
    assert (boxed_reference.returncode, boxed_reference.stdout, boxed_reference.stderr) == (
        0, 'α1é@2/n2éx@4/v:2:1'.encode(), b'',
    ), boxed_reference
    installed(boxed, boxed_table, boxed_reference.stdout, ('callback_table_boxed_scalar',))

    for name in ('receiver_borrow', 'local_borrow', 'receiver_escape'):
        invalid = app(work, name, name + '.phs')
        reference = check.invoke('php8.5', preview / 'compiler/main.php', 'project', invalid,
                                 preview / 'build/clang/native-layout/facts.json', work / (name + '_preview'),
                                 '--native-reference', '--ir-cpp')
        denied = check.invoke(stock / 'scpp', 'build', invalid)
        diagnostic = (b'Owned callable cannot erase a borrowed environment' if name == 'receiver_escape'
                      else b'preg_replace_callback requires function<string(')
        assert reference.returncode == denied.returncode == 1, (reference, denied)
        assert diagnostic in reference.stderr and diagnostic in denied.stderr, (reference, denied)
        if name != 'receiver_escape':
            assert b'received lambda callback<string,' in reference.stderr and b'received lambda callback<string,' in denied.stderr


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Owned regex receiver and native borrow denials passed with exact archive calls')
