"""Compare the published computed static dynamic fixture in native and installed builds."""
import argparse
from pathlib import Path

from static_check import PACKED, PROFILES, ROOT, app, build, native_build, rejects, stage, transcript, verify_storage

FIXTURE = ROOT/'compiler/tests/fixtures/computed_static'
EXPECTED = (8, b'trueKR74K8K7K8K7KR37KR133K22K11', b'')
MISSING = '''$old dynamic={"n":4};
$next dynamic={"other":90};
Registry::$data=$old;
try {
    Registry::$data->{key("n")}+=install($next);
} finally {
    echo valueAt("other"),":",(int)$old["n"];
}
return 0;
'''


def verify_failure(sdk, checkout, archive, work, sources, body, expected):
    work.mkdir()
    project = work/'app'
    app(project, sources | {'main.phs': body})
    original = native_build(checkout, archive, project, work)
    assert transcript(original) == expected
    for _, flags in PROFILES:
        assert transcript(build(sdk, project, flags)) == expected


def qualify(checkout, archive, work):
    work.mkdir(parents=True)
    publishing = work/'publishing-sdk'
    stage(publishing, PACKED)
    sdk = work/'relocated SDK'
    publishing.rename(sdk)
    sources = {path.name: path.read_text() for path in sorted(FIXTURE.glob('*.phs'))}
    project = work/'app'
    app(project, sources)
    original = native_build(checkout, archive, project, work)
    assert transcript(original) == EXPECTED

    model = project/'model.phs'
    declaration = sources['model.phs']
    for mode, flags in PROFILES:
        model.write_text(declaration)
        program = build(sdk, project, flags)
        assert transcript(program) == EXPECTED, mode
        generated = project/'.scpp'/mode/'compiler/generated'
        artifacts = verify_storage(generated, peer='reader')
        manifest = generated/'llvm-manifest.json'
        previous = manifest.read_bytes()
        model.write_text(declaration.replace('$data;', '$other;'))
        rejects(sdk, project, b'Unknown static property: Registry::data', flags)
        assert manifest.read_bytes() == previous
        assert transcript(program) == EXPECTED
        model.write_text(declaration.replace('$data;', '$data=null;'))
        assert transcript(build(sdk, project, flags)) == EXPECTED
        assert verify_storage(generated, peer='reader') == artifacts

    verify_failure(sdk, checkout, archive, work/'null', sources,
                   'Registry::$data->{"x"}=7;return 0;', (1, b'', b'dynamic_requires_container\n'))
    verify_failure(sdk, checkout, archive, work/'missing-after-rebind', sources,
                   MISSING, (1, b'KR90:4', b'boxed_missing_key\n'))
    for name, body, diagnostic in (
        ('conditional', 'Registry::$data->{"x"} ??= 7;',
         b'Indexed coalescing assignment requires a local or writable instance field'),
        ('qualified', '$r=new Registry();$r::$data->{"x"}=7;', b'Indexed expression-qualified static property writes are deferred'),
        ('bracket-only', 'Registry::$data["x"]=7;', b'Private boxed table writes require'),
        ('namespace-global', 'global $table dynamic=null;$table->{"x"}=7;', b'Unsupported namespace-global storage type'),
    ):
        control = work/name
        app(control, sources | {'main.phs': body+'return 0;'})
        rejects(sdk, control, diagnostic)
    print('Computed static fixture, recovery and checked rebind failures match native in both profiles.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('native_checkout', type=Path)
    parser.add_argument('native_archive', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.native_checkout.resolve(), args.native_archive.resolve(), args.work.resolve())
