"""On-demand structural codec checks. Requires SCPP_ENABLE_JSON and a native runtime build."""
import json
from pathlib import Path
import sys
import tempfile

from run import FLAGS, ROOT, TARGETS, TESTS, execute, run

BODY = (TESTS/'json_records.phs').read_text()
NATIVE = r'''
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
        (app / 'main.phs').write_text(BODY.replace('revision = 7', f'revision = {revision}').replace(
            '"revision":7', f'"revision":{revision}') + NATIVE)
        run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
            base/'gen', base/'bin', config, '--ir-' + target)
        execute(base/'bin/program', f'2|42|{revision}')
    print(target, 'production structural codecs passed', flush=True)


if __name__ == '__main__':
    trial = Path(tempfile.mkdtemp(prefix='json-records-', dir=sys.argv[1])).resolve()
    print(trial, flush=True)
    for target in TARGETS:
        production(trial, target)
