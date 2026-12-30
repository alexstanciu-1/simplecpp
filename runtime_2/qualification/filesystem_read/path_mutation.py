from pathlib import Path
import os
import stat

import json
import subprocess
# The program order is part of each frozen preview case.
CASES = [
    ('rename-replace', {'a': b'a', 'b': b'b'}, [('rename', 'a', 'b')], [True]),
    ('rename-directory', {'a': None, 'a/k': b'child', 'b': None}, [('rename', 'a', 'b')], [True]),
    ('rename-incompatible', {'a': None, 'a/k': b'a', 'b': None, 'b/k': b'b', 'c': b'c'},
     [('rename', 'a', 'b'), ('rename', 'c', 'b'), ('rename', 'a', 'c')], [False, False, False]),
    ('rename-dangling', {'a': 'missing'}, [('rename', 'a', 'b')], [True]),
    ('rename-over-link', {'a': b'a', 'b': 'peer', 'peer': b'p'}, [('rename', 'a', 'b')], [True]),
    ('rename-trailing-slash', {'a': None, 'link': 'a', 'file': b'f'},
     [('rename', 'link/', 'renamed'), ('rename', 'file/', 'renamed')], [False, False]),
    ('rename-nul-and-absent', {'a': b'a', 'b': b'b'},
     [('rename', 'NUL:a', 'b'), ('rename', 'a', 'NUL:b'), ('rename', 'absent', 'b'),
      ('rename', 'a', 'absent/x'), ('rename', '', 'b'), ('rename', 'a', '')], [False]*6),
    ('rename-same', {'a': b'a', 'b': ('hardlink', 'a')}, [('rename', 'a', 'a'), ('rename', 'a', 'b')], [True, True]),
    ('mkdir-repeat', {}, [('mkdir', 'a'), ('mkdir', 'a'), ('mkdir', 'b/'), ('mkdir', 'missing/child'),
                        ('mkdir', ''), ('mkdir', 'NUL:bad')], [True, False, True, False, False, False]),
    ('mkdir-entry-kinds', {'dir': None, 'file': b'f', 'dir-link': 'dir', 'file-link': 'file', 'dangling': 'missing'},
     [('mkdir', 'dir-link'), ('mkdir', 'file-link'), ('mkdir', 'dangling'), ('mkdir', 'file'),
      ('mkdir', 'dir-link/child')], [False, False, False, False, True]),
    ('rmdir-entry-kinds', {'empty': None, 'full': None, 'full/k': b'f', 'file': b'f', 'link': 'empty',
                           'file-link': 'file', 'dangling': 'missing'},
     [('rmdir', 'link'), ('rmdir', 'link/'), ('rmdir', 'file-link'), ('rmdir', 'dangling'),
      ('rmdir', 'file'), ('rmdir', 'full'), ('rmdir', 'NUL:empty'), ('rmdir', ''), ('rmdir', 'empty/'),
      ('rmdir', 'empty')], [False]*8+[True, False]),
    ('rmdir-intermediate-link', {'dir': None, 'dir/child': None, 'link': 'dir'},
     [('rmdir', 'link/child')], [True]),
    ('mixed-serial', {'file': b'binary\0data'},
     [('mkdir','first'), ('rename','file','first/out'), ('rmdir','first'), ('mkdir','second'),
      ('rename','first/out','second/out'), ('rmdir','first')], [True,True,False,True,True,True]),
]

def seed(path, entries):
    path.mkdir()
    for name, value in entries.items():
        name = path/name
        if value is None:
            name.mkdir()
            name.chmod(0o755)
        elif isinstance(value, bytes):
            name.write_bytes(value)
        elif isinstance(value, str):
            name.symlink_to(value)
        else:
            assert value[0] == 'hardlink'
            os.link(path/value[1], name)

def snapshot(root):
    objects = {}
    def inspect(directory):
        for path in directory.iterdir():
            mode = path.lstat().st_mode
            name = path.relative_to(root).as_posix()
            if stat.S_ISLNK(mode):
                objects[name] = ('link', os.readlink(path))
            elif stat.S_ISDIR(mode):
                objects[name] = ('dir', stat.S_IMODE(mode))
                inspect(path)
            else:
                objects[name] = ('file', path.read_bytes(), path.stat().st_nlink)
    inspect(root)
    return objects


# Final entry names, kinds, link targets, contents, modes and link counts from preview.
FINAL = {'rename-replace': {'b': ('file', b'a', 1)},
 'rename-directory': {'b': ('dir', 493), 'b/k': ('file', b'child', 1)},
 'rename-incompatible': {'b': ('dir', 493),
                         'b/k': ('file', b'b', 1),
                         'c': ('file', b'c', 1),
                         'a': ('dir', 493),
                         'a/k': ('file', b'a', 1)},
 'rename-dangling': {'b': ('link', 'missing')},
 'rename-over-link': {'b': ('file', b'a', 1), 'peer': ('file', b'p', 1)},
 'rename-trailing-slash': {'file': ('file', b'f', 1), 'link': ('link', 'a'), 'a': ('dir', 493)},
 'rename-nul-and-absent': {'b': ('file', b'b', 1), 'a': ('file', b'a', 1)},
 'rename-same': {'b': ('file', b'a', 2), 'a': ('file', b'a', 2)},
 'mkdir-repeat': {'b': ('dir', 488), 'a': ('dir', 488)},
 'mkdir-entry-kinds': {'dir-link': ('link', 'dir'),
                       'file-link': ('link', 'file'),
                       'dangling': ('link', 'missing'),
                       'file': ('file', b'f', 1),
                       'dir': ('dir', 493),
                       'dir/child': ('dir', 488)},
 'rmdir-entry-kinds': {'file-link': ('link', 'file'),
                       'dangling': ('link', 'missing'),
                       'full': ('dir', 493),
                       'full/k': ('file', b'f', 1),
                       'file': ('file', b'f', 1),
                       'link': ('link', 'empty')},
 'rmdir-intermediate-link': {'link': ('link', 'dir'), 'dir': ('dir', 493)},
 'mixed-serial': {'second': ('dir', 488), 'second/out': ('file', b'binary\x00data', 1)}}



def verify_touch(work, module, archive, launch):
    for flavor in ('general', 'php'):
        app = work / ('touch-' + flavor)
        app.mkdir()
        (app / 'module.json').write_text(json.dumps(dict(module, general_api=flavor == 'general')))
        fixtures = work / ('touch-paths-' + flavor)
        fixtures.mkdir()
        original = fixtures / 'original'
        original.write_bytes(b'old\0contents')
        directory = fixtures / 'directory'
        directory.mkdir()
        link_target = fixtures / 'link-target'
        link_target.write_bytes(b'linked')
        link = fixtures / 'link'
        link.symlink_to(link_target.name)
        dangling = fixtures / 'dangling'
        dangling.symlink_to('new-target')
        atime = 1_604_000_000_123_456_789
        mtime = 1_605_000_000_987_654_321
        for path in (original, directory, link_target):
            os.utime(path, ns=(atime, mtime))
        touch = 'fs_touch' if flavor == 'general' else 'touch'
        paths = [original, directory, link, dangling, fixtures / 'created', fixtures / 'missing/entry']
        args = [json.dumps(str(path)) for path in paths]
        args.extend([json.dumps(str(original)) + r' . "\0ignored"', '""'])
        (app / 'main.phs').write_text('\n'.join(f'echo {touch}({arg}) ? "1" : "0";' for arg in args))
        launch(app, stdout=b'11111000', umask=0o027)
        for path in (original, directory, link_target):
            observed = path.stat()
            assert observed.st_mtime_ns > mtime and observed.st_atime_ns == atime, (path, observed)
        assert original.read_bytes() == b'old\0contents' and link_target.read_bytes() == b'linked'
        for path in (fixtures / 'created', fixtures / 'new-target'):
            assert path.read_bytes() == b'' and stat.S_IMODE(path.stat().st_mode) == 0o640, path
        assert dangling.is_symlink() and link.is_symlink()
        assert not (fixtures / 'missing').exists()
        manifest = json.loads((app / '.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    print('Filesystem touch preserves bytes and atime, follows links and respects umask')


def verify_copy(work, module, archive, launch):
    payload = bytes(range(256)) * 199 + b'\x00last'
    for flavor in ('general', 'php'):
        app = work / ('copy-' + flavor)
        app.mkdir()
        (app / 'module.json').write_text(json.dumps(dict(module, general_api=flavor == 'general')))
        fixtures = work / ('copy-paths-' + flavor)
        seed(fixtures, {
            'source': payload, 'prior': b'x' * (len(payload) + 1), 'empty': b'',
            'source-link': 'source', 'prior-link': 'prior', 'dangling': 'new-target',
            'same': ('hardlink', 'source'), 'directory': None,
        })
        (fixtures / 'source').chmod(0o1754)
        (fixtures / 'prior').chmod(0o600)
        os.mkfifo(fixtures / 'fifo')
        copy = 'fs_copy' if flavor == 'general' else 'copy'
        pairs = [
            ('source', 'new'), ('source-link', 'prior-link'), ('source', 'dangling'),
            ('empty', 'emptied'), ('source', 'source'), ('source', 'same'),
            ('missing', 'prior'), ('source', 'missing/entry'), ('directory', 'unused'),
            ('source', 'directory'), ('source', 'fifo'), ('fifo', 'unused'),
            ('NUL:source', 'prior'), ('source', 'NUL:prior'), ('', 'prior'),
        ]

        def operand(name):
            if name.startswith('NUL:'):
                return json.dumps(str(fixtures / name[4:])) + r' . "\0ignored"'
            return json.dumps(str(fixtures / name) if name else '')

        (app / 'main.phs').write_text('\n'.join(
            f'echo {copy}({operand(src)}, {operand(dst)}) ? "1" : "0";' for src, dst in pairs))
        launch(app, stdout=b'1111' + b'0' * (len(pairs) - 4), umask=0o077)
        for name in ('source', 'same', 'new', 'prior', 'new-target'):
            path = fixtures / name
            expected_mode = 0o1700 if name in ('new', 'new-target') else 0o1754
            assert path.read_bytes() == payload and stat.S_IMODE(path.stat().st_mode) == expected_mode, path
        assert (fixtures / 'emptied').read_bytes() == b''
        assert (fixtures / 'source').samefile(fixtures / 'same')
        assert (fixtures / 'prior-link').is_symlink() and (fixtures / 'dangling').is_symlink()
        assert not (fixtures / 'unused').exists() and not (fixtures / 'missing').exists()
        manifest = json.loads((app / '.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    print('Filesystem copy preserves binary bytes and permissions, rejects identical and special files')


def verify(work, module, archive, launch, check_source):
    for flavor in ('general', 'php'):
        app = work/('mutation-'+flavor)
        app.mkdir()
        fixtures = work/('mutation-paths-'+flavor)
        fixtures.mkdir()
        (app/'module.json').write_text(json.dumps(dict(module, general_api=flavor == 'general')))
        source = []
        expected = []
        prefix = 'fs_' if flavor == 'general' else ''
        for name, initial, calls, outcomes in CASES:
            fixture = fixtures/name
            seed(fixture, initial)
            for operation, *paths in calls:
                operands = []
                home = str(fixture) + '/'
                for path in paths:
                    if path.startswith('NUL:'):
                        operands.append(json.dumps(home + path[4:]) + r' . "\0ignored"')
                    else:
                        # Keep trailing slashes because the host validates them during the mutation.
                        operands.append(json.dumps(home + path if path else ''))
                source.append(f'echo {prefix}{operation}({", ".join(operands)}) ? "1" : "0";')
            expected.extend('1' if outcome else '0' for outcome in outcomes)
        (app/'main.phs').write_text('\n'.join(source))
        launch(app, stdout=''.join(expected).encode(), umask=0o027)
        for name, *_ in CASES:
            assert snapshot(fixtures/name) == FINAL[name], (flavor, name, snapshot(fixtures/name), FINAL[name])
        generated = app/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert manifest['link_inputs'] == [str(archive)] and not any(
            manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        native = app/'.scpp/debug/compiler/native/program'
        symbols = subprocess.check_output(['readelf', '--dyn-syms', '-W', native], text=True)
        for name in ('rename', 'mkdir', 'rmdir'):
            assert f' {name}@GLIBC_2.2.5 ' in symbols
        assert ' umask@' not in symbols

    masks = work/'mkdir-modes'
    masks.mkdir()
    (masks/'module.json').write_text(json.dumps(dict(module, general_api=False)))
    (masks/'main.phs').write_text(f'echo mkdir({json.dumps(str(masks/"child"))});')
    for mask, mode in ((0o000, 0o777), (0o027, 0o750), (0o077, 0o700)):
        launch(masks, stdout=b'true', umask=mask)
        assert stat.S_IMODE((masks/'child').stat().st_mode) == mode
        (masks/'child').rmdir()

    serial = work/'mutation-serial'
    serial.mkdir()
    (serial/'module.json').write_text(json.dumps(dict(module, general_api=False)))
    (serial/'original').write_bytes(b'expected')
    (serial/'other').write_bytes(b'preserved')
    root = json.dumps(str(serial) + '/')
    (serial/'main.phs').write_text(f'''function destination(string &$source, const string &$prefix, int &$calls): string {{
    $source = $prefix . "other";
    ++$calls;
    return $prefix . "target";
}}
function mark(int &$calls, int $step, string $value): string {{
    $calls = $calls * 10 + $step;
    return $value;
}}
$prefix = {root};
$source = $prefix . "original";
$calls = 0;
if (!rename($source, destination($source, $prefix, $calls)) || $source !== $prefix . "other" || $calls !== 1) {{return 1;}}
$calls = 0;
if (!rename(mark($calls, 1, $prefix . "target"), mark($calls, 2, $prefix . "done")) || $calls !== 12) {{return 2;}}
$calls = 0;
if (rename(mark($calls, 1, $prefix . "done"), mark($calls, 2, $prefix . "invalid\\0suffix")) || $calls !== 12) {{return 3;}}
if (!mkdir(mark($calls, 3, $prefix . "created")) || $calls !== 123) {{return 4;}}
if (!rmdir(mark($calls, 4, $prefix . "created")) || $calls !== 1234) {{return 5;}}
echo "serial-ok";
''')
    launch(serial, stdout=b'serial-ok')
    assert (serial/'done').read_bytes() == b'expected' and (serial/'other').read_bytes() == b'preserved'
    assert not any((serial/name).exists() for name in ('created', 'invalid', 'target', 'original'))

    check_source('mutation-no-grant', 'mkdir("missing");', 'Unknown function: mkdir', dependencies={})
    check_source('mutation-no-general', 'fs_rename("a", "b");', 'Unknown function: fs_rename', general_api=False)
    check_source('mutation-ordinary', 'rmdir("missing");', 'Unknown function: rmdir',
                 dependencies={'runtime-filesystem': {'path': str(archive.parent.parent)}})
    check_source('mutation-private-intrinsic', 'filesystem_path_mkdir("missing");', 'Unknown function: filesystem_path_mkdir')
    check_source('mutation-private-export', r'filesystem\rmdir("missing");', r'Unknown function: filesystem\rmdir')
    check_source('mutation-mkdir-arity', 'mkdir("missing", 511);', 'Argument count mismatch')
    for flavor in ('cpp', 'js', 'py'):
        check_source('mutation-php-denied-'+flavor, 'mkdir("missing")' if flavor == 'py' else 'mkdir("missing");',
                     'Unknown function: mkdir', suffix=flavor)
    print('45 preview pathname mutations matched for general and PHP names, including tree state, modes and serial effects',
          flush=True)
