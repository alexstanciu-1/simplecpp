"""Qualify type-owned compact collections through the installed LLVM 2 launcher."""

import argparse
from pathlib import Path
import re
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from owned_text_startup.check import built, observe, process


def verify(sdk, work):
    app = work / 'static_collections'
    shutil.copytree(HERE, app, ignore=shutil.ignore_patterns('check.py', '__pycache__'))
    original = (app / 'tables.phs').read_text()
    startup = work / 'startup_only'
    shutil.copytree(app, startup)
    (startup / 'main.phs').write_text('echo count(StaticTables::$numbers); echo "|entry\\n";\n')
    archive = work / 'archive'
    archive.mkdir()
    (archive / 'module.json').write_text(
        '{"name":"static_archive_denial","kind":"library","sources":["tables.phs"],'
        '"dependencies":{"runtime":{"modules":["numeric"]}}}')
    (archive / 'tables.phs').write_text('class UnpublishedTable { public static hash<string,string> $items = []; }\n')
    for mode in ('debug', 'release'):
        executable, generated, receipt = built(sdk, app, mode)
        outcome = (0, b'entry|tables\n', b'')
        assert process([executable]) == outcome
        manifest = generated / 'llvm-manifest.json'
        retained = (executable.read_bytes(), manifest.read_bytes())
        sources = {key: (generated / source).read_text() for key, source in receipt['sources'].items()}
        assert not any('@llvm.global_ctors' in text or '@llvm.global_dtors' in text for text in sources.values())
        definitions = [name for text in sources.values()
                       for name in re.findall(r'^(@r2\.g_\S+).* = hidden global %r_\S+ zeroinitializer$', text, flags=re.M)]
        assert len(set(definitions)) == len(definitions) == 4, definitions
        entry = sources[receipt['entry']]
        assert re.findall(r'call i64 @fn_Q_initialize_\S+_(numbers|seeded)\(\)', entry) == ['numbers', 'seeded']

        provider = app / 'tables.phs'
        status, _, stderr = process([sdk / 'scpp', 'build', archive, *(['--release'] if mode == 'release' else [])])
        assert status == 1 and b'Unsupported library initialization' in stderr, (status, stderr)
        denies = {
            'struct InlineRecord { public int $value; }\n'
            'class Unsupported { public static InlineRecord $record = []; }\n':
                b'Unsupported static property type',
            'global $table vector<int> = [7];\n': b'Expected scalar literal for global initializer',
            'function startup_seed(): int { return 7; }\n'
            'class CallInitializer { public static vector<int> $table = [startup_seed()]; }\n':
                b'Collection field default requires scalar literals or constants',
        }
        for source, diagnostic in denies.items():
            provider.write_text(original + source)
            status, _, stderr = process([sdk / 'scpp', 'build', app, *(['--release'] if mode == 'release' else [])])
            assert status == 1 and diagnostic in stderr, (source, status, stderr)
            assert (executable.read_bytes(), manifest.read_bytes()) == retained
            assert process([executable]) == outcome
        provider.write_text(original)
        executable, _, _ = built(sdk, app, mode)
        assert process([executable]) == outcome

        executable, generated, receipt = built(sdk, startup, mode)
        control = (0, b'1|entry\n', b'')
        assert process([executable]) == control
        observe_exe, env = observe(generated, receipt, work / (mode + '_allocator'))
        status, stdout, stderr = process([observe_exe], env=env)
        assert (status, stdout) == control[:2]
        allocated = re.findall(rb'\+(\d\d)\|', stderr)
        retired = re.findall(rb'-(\d\d)\|', stderr)
        assert len(allocated) >= 9 and sorted(allocated) == sorted(retired), stderr
        # The first allocation belongs to the vector. Later denials retire that
        # vector and any completed work in the seeded hash before reporting failure.
        for ordinal in (1, 2, 5, 9):
            status, stdout, stderr = process([observe_exe], env=env | {'SCPP_STARTUP_DENY': str(ordinal)})
            assert (status, stdout) == (1, b'') and stderr.endswith(b'allocation_failed\n'), (ordinal, status, stdout, stderr)
            assert f'!{ordinal:02}|'.encode() in stderr, stderr
            allocated = re.findall(rb'\+(\d\d)\|', stderr)
            retired = re.findall(rb'-(\d\d)\|', stderr)
            assert len(allocated) == ordinal - 1 and sorted(allocated) == sorted(retired), stderr
            if ordinal > 1:
                assert retired[-1] == b'01', stderr

        provider = startup / 'tables.phs'
        # Adding or removing an initializer changes the entry's startup inputs
        # even though its source and this property's storage type stay the same.
        provider.write_text(original.replace('[STATIC_SEED];', '[];', 1))
        executable, _, _ = built(sdk, startup, mode)
        assert process([executable]) == (0, b'0|entry\n', b'')
        provider.write_text(original)
        executable, _, _ = built(sdk, startup, mode)
        assert process([executable]) == control
        print(f'{mode}: cross-unit updates, startup retirement, four allocation denials, and warm recovery passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
