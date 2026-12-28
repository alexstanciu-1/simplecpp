"""Frozen Linux preview outcomes for general removal and PHP unlink."""

import json
import os
import subprocess

from path_mutation import seed, snapshot


CASES = [
    ('file', {'file': b'ab\0c'}, ['file','file'], [True,False], [True,False]),
    ('empty-dir', {'dir': None}, ['dir'], [True], [False]),
    ('empty-dir-slash', {'dir': None}, ['dir/'], [True], [False]),
    ('nonempty-dir', {'dir': None, 'dir/file': b'f'}, ['dir','dir/'], [False,False], [False,False]),
    ('dangling', {'link': 'missing'}, ['link'], [True], [True]),
    ('final-dir-link', {'dir': None, 'dir/file': b'peer', 'link': 'dir'}, ['link'], [True], [True]),
    ('final-file-link', {'file': b'peer', 'link': 'file'}, ['link'], [True], [True]),
    ('directory-link-slash', {'dir': None, 'link': 'dir'}, ['link/'], [False], [False]),
    ('file-and-file-link-slash', {'file': b'f', 'link': 'file'}, ['file/','link/'], [False,False], [False,False]),
    ('dangling-slash', {'link': 'missing'}, ['link/'], [False], [False]),
    ('intermediate-link', {'dir': None, 'dir/file': b'f', 'dir/empty': None, 'link': 'dir'},
     ['link/file','link/empty'], [True,True], [True,False]),
    ('absent-invalid', {'file': b'unchanged', 'dir': None},
     ['missing','missing/child','file/child','','NUL:file','NUL:dir'], [False]*6, [False]*6),
    ('hardlink', {'file': b'f','peer': ('hardlink','file')}, ['file'], [True], [True]),
    ('denied-parent', {'locked': None, 'locked/file': b'f', 'locked/dir': None},
     ['locked/file','locked/dir'], [False,False], [False,False]),
]


# Final entry kinds, link targets, contents, modes and link counts from preview.
FINAL = {'remove': {'file': {},
            'empty-dir': {},
            'empty-dir-slash': {},
            'nonempty-dir': {'dir': ('dir', 493), 'dir/file': ('file', b'f', 1)},
            'dangling': {},
            'final-dir-link': {'dir': ('dir', 493), 'dir/file': ('file', b'peer', 1)},
            'final-file-link': {'file': ('file', b'peer', 1)},
            'directory-link-slash': {'link': ('link', 'dir'), 'dir': ('dir', 493)},
            'file-and-file-link-slash': {'file': ('file', b'f', 1), 'link': ('link', 'file')},
            'dangling-slash': {'link': ('link', 'missing')},
            'intermediate-link': {'link': ('link', 'dir'), 'dir': ('dir', 493)},
            'absent-invalid': {'file': ('file', b'unchanged', 1), 'dir': ('dir', 493)},
            'hardlink': {'peer': ('file', b'f', 1)},
            'denied-parent': {'locked': ('dir', 365),
                              'locked/file': ('file', b'f', 1),
                              'locked/dir': ('dir', 493)}},
 'unlink': {'file': {},
            'empty-dir': {'dir': ('dir', 493)},
            'empty-dir-slash': {'dir': ('dir', 493)},
            'nonempty-dir': {'dir': ('dir', 493), 'dir/file': ('file', b'f', 1)},
            'dangling': {},
            'final-dir-link': {'dir': ('dir', 493), 'dir/file': ('file', b'peer', 1)},
            'final-file-link': {'file': ('file', b'peer', 1)},
            'directory-link-slash': {'link': ('link', 'dir'), 'dir': ('dir', 493)},
            'file-and-file-link-slash': {'file': ('file', b'f', 1), 'link': ('link', 'file')},
            'dangling-slash': {'link': ('link', 'missing')},
            'intermediate-link': {'link': ('link', 'dir'),
                                  'dir': ('dir', 493),
                                  'dir/empty': ('dir', 493)},
            'absent-invalid': {'file': ('file', b'unchanged', 1), 'dir': ('dir', 493)},
            'hardlink': {'peer': ('file', b'f', 1)},
            'denied-parent': {'locked': ('dir', 365),
                              'locked/file': ('file', b'f', 1),
                              'locked/dir': ('dir', 493)}}}


def verify(work, module, archive, launch, check_source):
    count = 0
    for use_general, operation, column in ((True, 'remove', 3), (False, 'unlink', 4)):
        name = 'fs_remove' if use_general else 'unlink'
        mkdir = 'fs_mkdir' if use_general else 'mkdir'
        empty_removed = 'true' if use_general else 'false'
        app = work/('deletion-'+operation)
        fixtures = work/('deletion-paths-'+operation)
        app.mkdir()
        fixtures.mkdir()
        serial = fixtures/'serial'
        seed(serial, {'file': b'removed', 'keep': b'preserved'})
        prefix = json.dumps(str(serial) + '/')
        source = [f'''
function mark(int &$calls, int $step, string $value): string {{
    $calls = $calls * 10 + $step;
    return $value;
}}
$prefix = {prefix};
$calls = 0;
if (!{mkdir}(mark($calls, 1, $prefix . "child")) || $calls !== 1) {{return 1;}}
if ({name}(mark($calls, 2, $prefix . "child")) !== {empty_removed} || $calls !== 12) {{return 2;}}
if (!{name}(mark($calls, 3, $prefix . "file")) || $calls !== 123) {{return 3;}}
if ({name}(mark($calls, 4, $prefix . "keep\\0ignored")) || $calls !== 1234) {{return 4;}}
if ({name}(mark($calls, 5, $prefix . "file")) || $calls !== 12345) {{return 5;}}
echo "serial-ok";
''']
        expected = ['serial-ok']
        included = []
        locked = fixtures/'denied-parent/locked'
        try:
            for case in CASES:
                label, initial, paths = case[:3]
                directory = fixtures/label
                seed(directory, initial)
                if label == 'denied-parent':
                    locked.chmod(0o555)
                    if os.access(locked, os.W_OK):
                        continue
                included.append(label)
                count += len(paths)
                prefix = str(directory) + '/'
                for path in paths:
                    if path.startswith('NUL:'):
                        arg = json.dumps(prefix + path[4:]) + r' . "\0ignored"'
                    else:
                        arg = json.dumps(prefix + path if path else '')
                    source.append(f'echo {name}({arg}) ? "1" : "0";')
                expected.extend('1' if outcome else '0' for outcome in case[column])

            (app/'main.phs').write_text('\n'.join(source))
            (app/'module.json').write_text(json.dumps(dict(module, general_api=use_general)))
            launch(app, stdout=''.join(expected).encode(), umask=0o027)
            serial_expected = {'keep': ('file', b'preserved', 1)}
            if not use_general:
                serial_expected['child'] = ('dir', 0o750)
            assert snapshot(serial) == serial_expected, snapshot(serial)
            for label in included:
                assert snapshot(fixtures/label) == FINAL[operation][label], (label, snapshot(fixtures/label))
            generated = app/'.scpp/debug/compiler/generated'
            manifest = json.loads((generated/'llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(archive)] and not any(
                manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            native = app/'.scpp/debug/compiler/native/program'
            symbols = subprocess.check_output(['readelf', '--dyn-syms', '-W', native], text=True)
            assert f' {operation}@GLIBC_2.2.5 ' in symbols
        finally:
            if locked.exists():
                locked.chmod(0o755)

    check_source('delete-no-grant', 'unlink("missing");', 'Unknown function: unlink', dependencies={})
    check_source('delete-no-general', 'fs_remove("missing");', 'Unknown function: fs_remove', general_api=False)
    check_source('delete-ordinary', 'unlink("missing");', 'Unknown function: unlink',
                 dependencies={'runtime-filesystem': {'path': str(archive.parent.parent)}})
    check_source('delete-private-intrinsic', 'filesystem_path_remove("missing");', 'Unknown function: filesystem_path_remove')
    check_source('delete-private-export', r'filesystem\unlink("missing");', r'Unknown function: filesystem\unlink')
    check_source('delete-arity', 'unlink("missing", true);', 'Argument count mismatch')
    for flavor in ('cpp', 'js', 'py'):
        check_source('delete-php-denied-'+flavor, 'unlink("missing")' if flavor == 'py' else 'unlink("missing");',
                     'Unknown function: unlink', suffix=flavor)
    print(f'{count} preview deletions matched for general removal and PHP unlink, including tree state and source order',
          flush=True)
