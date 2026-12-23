"""On-demand structural codec gate with JSON enabled, using fields.py's SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/json_records.py WORK --sanitize

On dev002 use --libcxxabi-workaround for the malformed input process only.
"""
import json
from pathlib import Path
import sys
import tempfile

import json_indexed
import structural_writer
from fields import clients, observe
from run import FLAGS, ROOT, TARGETS, TESTS, execute, run

BODY = (TESTS/'json_records.phs').read_text() + (TESTS/'json_record_lists.phs').read_text()
OWNERS = (TESTS/'json_record_owners.phs').read_text()
BOXES = r'''
data struct Group { public vector<string> $labels; public vector<int> $values; }
data struct Boxed { public mixed $data; }
$batch Group = json_decode_as<Group>('{"labels":["a","b"],"values":[1,2]}');
$batchText string = json_encode($batch);
$leaf Boxed = {data:42};
$leafText string = json_encode($leaf);
if ($batchText !== '{"labels":["a","b"],"values":[1,2]}' || $leafText !== '{"data":42}') { return 11; }
$boxed mixed = (mixed)$batch;
$packed string = json_encode($boxed);
if ($packed !== $batchText) { return 12; }
'''


def program(revision):
    return BODY.replace('revision = 7', f'revision = {revision}').replace('"revision":7', f'"revision":{revision}')


def production(trial, target):
    base = trial / ('production-' + target)
    app = base / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'],
                                                    dependencies=dict(runtime=dict(modules=['json'])))))
    config = base / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')],
                                      cache=str(base / 'cache'))))
    for revision in (7, 8):
        (app / 'main.phs').write_text(program(revision) + BOXES)
        run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
            base/'gen', base/'bin', config, '--ir-' + target)
        execute(base/'bin/program', f'2|42|{revision}')
    (app / 'main.phs').write_text(structural_writer.SOURCE)
    run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
        base/'gen', base/'bin', config, '--ir-' + target)
    execute(base/'bin/program', structural_writer.EXPECTED)
    print(target, 'production structural codecs passed', flush=True)


def installed(client, sanitized):
    json_indexed.check(client)
    modules = ('json',)
    client.build('disabled', BODY, error='runtime-json')
    out, _, paths = client.build('codecs', BODY + OWNERS + BOXES, modules=modules)
    assert client.pkg / 'modules/json/provider.a' in paths
    execute(out/'bin/program', '2|42|7')
    if sanitized:
        probe = client.instrument(out, paths, sanitized)
        assert observe(probe, 'valid') == (0, b'2|42|7', b'')
        # dev002's libc++abi frees the malformed input's std::range_error through free.
        assert observe(probe, host_exception=True) == (0, b'2|42|7', b'')
    _, report, _ = client.build('codecs', BODY + OWNERS + BOXES, modules=modules)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    for label in ('codecs', 'fresh'):
        out, _, _ = client.build(label, program(8) + OWNERS + BOXES, modules=modules)
        execute(out/'bin/program', '2|42|8')
    for field in ('mixed', 'dynamic', 'hash<int,int>', 'vector<vector<int>>'):
        row = 'data struct Row { public ' + field + ' $data; } '
        row += 'data struct Envelope { public Row $row; } '
        if field not in ('mixed', 'dynamic'):
            client.build('reject', row + 'function pack(Envelope $r):string { $s string=json_encode($r); return $s; }', modules=modules,
                         error='No (installed )?JSON .*encoder')
        client.build('reject', row + "$r Envelope=json_decode_as<Envelope>('{}');", modules=modules,
                     error='No (installed )?JSON .*decoder')
    print(client.name, 'structural codecs, incremental default edit and schema boundaries passed', flush=True)


if __name__ == '__main__':
    trial = Path(tempfile.mkdtemp(prefix='json-records-', dir=sys.argv[1])).resolve()
    print(trial, flush=True)
    for target in TARGETS:
        production(trial, target)

    if '--reference-only' not in sys.argv:
        for client, sanitized in clients(trial.parent, trial):
            installed(client, sanitized)
