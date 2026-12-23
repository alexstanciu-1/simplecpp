"""Differential gate for typed and mixed PCRE2 capture families (regex enabled).

Use --matrix-only for the 40 capture cases, boxed output and ordered rules
without also building the large production fixture in three syntax flavors.
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import FLAGS, ROOT, TARGETS, execute, run


def published_fixture(client, sanitized):
    # Reuse the production oracle, including invalid flags and exception paths.
    sys.path.insert(0, str(ROOT / 'compiler/tests'))
    from regex_native import fixture, verify_php_failures
    from source_suffix import source_suffix
    for flavor in ('php', 'cpp', 'js'):
        out, _, paths = client.build('regex-native-' + flavor, fixture(flavor),
                                     suffix=source_suffix(flavor), modules=('regex',))
        execute(out/'bin/program', '')
        if flavor == 'php':
            verify_php_failures(out/'bin/program')
        if sanitized:
            client.sanitize(out, paths, sanitized, '')
        print(client.name, flavor, 'production regex fixture passed', flush=True)


def captures():
    # Keep expectations independent of the runtime mode generator. Match the second
    # occurrence only, including a non-participating group and a heap-backed group.
    statements = ['$piece = str_repeat("a", 39);', '$subject = "x" . $piece . "!" . $piece;',
                  '$pattern = "/(?<absent>b)?(?<word>a+)/";', '$n int = -1;']
    cases = 0
    for cell, modifiers in [('string', '0'), ('?string', 'PREG_UNMATCHED_AS_NULL'),
                            ('regex_offset_capture', 'PREG_OFFSET_CAPTURE'),
                            ('regex_nullable_offset_capture', '(PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)')]:
        offsets = 'offset' in cell
        missing = 'null' if 'NULL' in modifiers else '""'
        text = '->text' if offsets else ''
        for keyed in (False, True):
            row = f'hash<{cell},string>' if keyed else f'vector<{cell}>'
            columns = f'hash<vector<{cell}>,string>' if keyed else f'vector<vector<{cell}>>'
            for order, shape, access in [('single', row, '{}'), ('set', f'vector<{row}>', '[0]{}'),
                                         ('pattern', columns, '{}[0]')]:
                for fixed in ([False] if order == 'single' else [False, True]):
                    cases += 1
                    dest = f'$matches{cases}'
                    name = 'preg_match' if order == 'single' else 'preg_match_all'
                    flags = modifiers
                    if order != 'single':
                        flags += ' | PREG_' + order.upper() + '_ORDER'
                    if fixed:
                        name += '_' + order + '_order'
                    arguments = f'$pattern, $subject, {dest}, ' + ('' if fixed else f'{flags}, ') + '41'
                    absent = dest + access.format('["absent"]' if keyed else '[1]')
                    word = dest + access.format('["word"]' if keyed else '[2]')
                    checks = ['!$ok', '$n !== 1', f'{absent}{text} !== {missing}', f'{word}{text} !== $piece']
                    if offsets:
                        checks += [f'{absent}->byte_offset !== -1', f'{word}->byte_offset !== 41']
                    statements += [f'{dest} {shape} = [];', f'take($n,$ok) = {name}({arguments});',
                                   'if (' + ' || '.join(checks) + f') {{ return {cases}; }}']
    assert cases == 40  # 36 physical operations, numbered matrices support both orders.
    return '\n'.join(statements + ['echo "ok";'])


def production(trial, target, source):
    base = trial / ('production-' + target)
    app = base / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'],
                                                    dependencies=dict(runtime=dict(modules=['regex'])))))
    config = base / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')],
                                      cache=str(base / 'cache'))))
    (app / 'main.phs').write_text(source)
    run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
        base/'gen', base/'bin', config, '--ir-' + target)
    execute(base/'bin/program', 'ok')
    print(target, 'production capture matrix passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='regex-matrix-', dir=work))
    print(trial, flush=True)
    cases = {'regex-matrix': captures(), 'regex-boxed': Path(__file__).with_name('regex_boxed.phs').read_text()}
    rules = (ROOT / 'compiler/tests/fixtures/lowered_ir/regex_module/rewrite_rules.phs').read_text()
    cases['ordered-rules'] = rules + r'''
if (check_rewrite_rules()!==0) {return 1;}
function rewriteKey(string &$name):string { $name.="!";return $name; }
function replaceSource(vector<string> &$p):string { $p[0]="/z/";return "q"; }
$key="a";
$value string = preg_replace([rewriteKey($key)=>"/b/"], "X", "b");
if ($key!=="a!" || $value!=="X") {return 2;}
$p vector<string>=["/x/"];
$text string = preg_replace($p,replaceSource($p),"xx");
if ($text!=="qq" || $p[0]!=="/z/") {return 3;}
$input vector<string>=["a","b"];
take($keep,$ok)=preg_filter([17=>"/b/"],["unused"=>"B"],$input);
if (!$ok) {return 6;}
if (!$keep->has(1) || $keep[1]!=="B" || count($keep)!==1) {return 4;}
take($same,$ok)=preg_replace([],[],["a","b"]);
if (!$ok) {return 7;}
if (count($same)!==2 || $same[1]!=="b") {return 5;}
echo "ok";
'''
    for label, source in cases.items():
        for target in TARGETS:
            production(trial / label, target, source)
    for client, sanitized in clients(work, trial):
        if '--matrix-only' not in sys.argv:
            published_fixture(client, sanitized)
        for label, source in cases.items():
            out, _, paths = client.build(label, source, modules=('regex',))
            execute(out/'bin/program', 'ok')
            if sanitized:
                client.sanitize(out, paths, sanitized, 'ok')
            print(client.name, label, 'passed', flush=True)
