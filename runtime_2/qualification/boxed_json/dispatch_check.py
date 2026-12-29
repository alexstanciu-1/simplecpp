"""Qualify packed PHP interface dispatch with a by-value mixed snapshot."""
import argparse
import json
from pathlib import Path
import re
import struct

from static_check import EARLIER, PACKED, PROFILES, ROOT, app, build, native_build, rejects, stage, transcript
from check import rollback

PUBLISHED = ROOT/'compiler/tests/fixtures/lowered_ir/boxed_record_casts/main.phs'
BODY = b'73:the original sender owns this heap-backed reply:73'
SUCCESS = b'91|73:' + BODY
FAILURE = b'91|44:' + BODY
MANAGED_MAIN = '''$reply mixed = [];
$reply["id"] = 73;
$reply["body"] = "the original sender owns this heap-backed reply";
$saved = $reply;
$result = 44;
try {
    $result = accept_reply(new OwnReply(), $reply);
} finally {
    echo $result, ":", (int)$reply["id"], ":", (string)$reply["body"], ":", (int)$saved["id"];
}
return 0;
'''
MANAGED_MODEL = '''
class OwnReply implements ReplyConsumer {
    public override function accept(mixed $reply): int {
        $before = (int)$reply["id"];
        $reply["id"] = 91;
        $reply["body"] = "the receiver now owns a different long message";
        echo (int)$reply["id"], "|";
        if (cli_argc() === 2) throw new Exception("reply consumer failed");
        return $before;
    }
}
'''


def published_sources():
    source = PUBLISHED.read_text()
    start = source.index('interface ReplyConsumer')
    model = source.index('class FirstField', start)
    peer = source.index('function accept_reply', model)
    main = source.index('$reply mixed', peer)
    stop = source.index('$p Packet', main)
    return {
        'main.phs': source[main:stop] + 'echo (int)$reply["id"];return 0;\n',
        'contract.phs': source[start:model],
        'model.phs': source[model:peer],
        'peer.phs': source[peer:main],
    }


def verify_dispatch(generated):
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls', 'link_inputs'))
    peer = (generated/manifest['sources']['peer.phs']).read_text()
    main = (generated/manifest['sources']['main.phs']).read_text()
    assert '@owner.methods.FirstField' in main
    function = re.search(r'^define [^\n]* @fn_accept_reply\([^\n]*\n(.*?)^\}', peer, re.M | re.S)
    assert function and '@owner.lookup' in function[1]
    copy = re.search(r'call void @boxed.copy\(ptr (%\w+), ptr %p1\)', function[1])
    assert copy, function[1]
    target = r'call \{ i64, i64 \} %[\w.]+\(ptr ' + re.escape(copy[1]) + r', ptr %'
    assert re.search(target, function[1][copy.end():]), function[1]
    assert f'call void @boxed.reset(ptr {copy[1]})' in function[1]


def verify_lifetime(generated, work, sanitize):
    work.mkdir()
    (work/'gen').symlink_to(generated)
    probe = rollback.compile_probe(work, work, sanitize)
    total, output = rollback.run(probe, 0)
    assert output == SUCCESS and total > 0
    traces = set()
    for ordinal in range(1, total+1):
        _, output = rollback.run(probe, ordinal)
        traces.add(output)
    assert traces == {b'', b'44:' + BODY, b'91|73:73:'}, traces
    failure = work/'failure'
    failure.mkdir()
    throwing = rollback.compile_probe(work, failure, sanitize, subject_argument='fail')
    status, stdout, stderr = transcript(throwing)
    assert (status, stdout, stderr[:-16]) == (1, FAILURE, b'reply consumer failed\n')
    calls, live = struct.unpack('<qq', stderr[-16:])
    assert calls > 0 and live == 0
    print(f'{total} acquisition denials and a throwing dispatch left zero owned blocks.', flush=True)


def verify_rebuild(sdk, project, program, manifest, flags):
    model = project/'model.phs'
    original = model.read_text()
    initial = json.loads(manifest.read_bytes())['artifacts']
    changed = original.replace(MANAGED_MODEL, MANAGED_MODEL.replace('return $before;', 'return $before + 1;'))
    model.write_text(changed)
    edited = (0, b'91|74:' + BODY, b'')
    assert transcript(build(sdk, project, flags)) == edited
    prior_manifest = manifest.read_bytes()
    model.write_text(changed.replace('accept(mixed $reply)', 'accept(dynamic $reply)'))
    rejects(sdk, project, b'Inline boxed scalar parameters require direct synchronous delivery', flags)
    assert manifest.read_bytes() == prior_manifest
    assert transcript(program) == edited
    model.write_text(original)
    assert transcript(build(sdk, project, flags)) == (0, SUCCESS, b'')
    assert json.loads(manifest.read_bytes())['artifacts'] == initial


def qualify(checkout, archive, work, sanitize):
    work.mkdir(parents=True)
    publishing, earlier = work/'publishing-sdk', work/'prior-sdk'
    stage(publishing, PACKED)
    stage(earlier, EARLIER)
    sdk = work/'relocated SDK'
    publishing.rename(sdk)
    sources = published_sources()
    project, managed = work/'published', work/'managed'
    app(project, sources)
    app(managed, sources | {'main.phs': MANAGED_MAIN, 'model.phs': sources['model.phs'] + MANAGED_MODEL})
    rejects(earlier, project, b'Inline boxed scalar parameters require direct synchronous delivery')

    native, native_managed = work/'native-published', work/'native-managed'
    native.mkdir()
    native_managed.mkdir()
    reference = native_build(checkout, archive, project, native)
    managed_reference = native_build(checkout, archive, managed, native_managed)
    for mode, flags in PROFILES:
        program = build(sdk, project, flags)
        assert transcript(program) == transcript(reference) == (0, b'73', b''), mode
        verify_dispatch(project/'.scpp'/mode/'compiler/generated')
        owner = build(sdk, managed, flags)
        assert transcript(owner) == transcript(managed_reference) == (0, SUCCESS, b''), mode
        assert transcript(owner, ['fail']) == transcript(managed_reference, ['fail']) == (
            1, FAILURE, b'reply consumer failed\n'), mode
        generated = managed/'.scpp'/mode/'compiler/generated'
        verify_lifetime(generated, work/('lifetime-'+mode), sanitize)
        verify_rebuild(sdk, managed, owner, generated/'llvm-manifest.json', flags)

    contract = sources['contract.phs']
    for name, declaration in (
        ('reference', contract.replace('mixed $reply', 'mixed &$reply')),
        ('dynamic', contract.replace('mixed $reply', 'dynamic $reply')),
        ('default', contract.replace('mixed $reply', 'mixed $reply=null')),
        ('static', contract.replace('public function', 'public static function')),
        ('class-virtual', 'class Replies { public virtual function accept(mixed $reply):int {return 1;} }'),
    ):
        control = work/name
        app(control, {'main.phs': declaration+'return 0;'})
        rejects(sdk, control, b'Inline boxed scalar parameters require direct synchronous delivery')
    print('Packed PHP interface snapshots match native in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('native_checkout', type=Path)
    parser.add_argument('native_archive', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.native_checkout.resolve(), args.native_archive.resolve(), args.work.resolve(), args.sanitize)
