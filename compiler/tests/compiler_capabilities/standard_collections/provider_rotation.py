"""Rotate a single application between native collections and installed SDKs.

Run provider_rotation.py WORK with the two release publications from fields.py.
Keep source names, generation directory and object cache stable through changes.
"""
import json
from pathlib import Path
import sys
import tempfile

from census import configurations, configure
from modules import generated
from run import execute, run, TARGETS

MAIN = """
$values = parts("a,b,c");
$history hash<string,string> = ["first"=>$values[0],"last"=>$values[2]];
$values[1] = "changed";
echo implode("|",$history),":",implode("-",$values);
"""
HELPER = 'function parts(string $s):vector<string> { return explode(",",$s); }'


def rotate(root, modes, target):
    base = root/target
    app = base/'app'
    app.mkdir(parents=True)
    (app/'module.json').write_text(json.dumps(dict(name='app', general_api=True,
        entry='main.phs', sources=['main.phs','parts.phs'])))
    (app/'main.phs').write_text(MAIN)
    (app/'parts.phs').write_text(HELPER)
    settings = {name: configure(root, name, target, sdk) for name, sdk in modes.items()}
    active = base/'toolchain.json'

    def build(out, expected):
        report = json.loads(run('php', 'compiler/main.php', 'build', app,
            layout/'native-layout/facts.json', out/'gen', out/'bin', active, '--ir-' + target,
            cwd=cwd).stdout)
        execute(out/'bin/program', expected)
        inputs = json.loads(Path(report['manifest']).read_text())['link_inputs']
        links = [Path(p).resolve() for p in inputs]
        if modes[name]:
            assert links and all(p.is_relative_to(layout) for p in links), links
        else:
            assert not any(p.is_relative_to(root/'installed') for p in links), links
        return report

    expected = 'a|c:a-changed-c'
    for i, name in enumerate(('production', 'cpp', 'llvm', 'cpp', 'production')):
        _, cwd, layout, config = settings[name]
        fields = json.loads(config.read_text())
        fields['cache'] = str(base/'cache')
        active.write_text(json.dumps(fields))
        if i == 3:
            (app/'parts.phs').write_text(HELPER.replace('$s);', '$s.",d");'))
            expected += '-d'
        build(base, expected)
        before = (base/'bin/program').stat().st_mtime_ns
        report = build(base, expected)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        assert before == (base/'bin/program').stat().st_mtime_ns
        clean = base/f'clean-{i}'
        fields['cache'] = str(clean/'cache')
        active.write_text(json.dumps(fields))
        build(clean, expected)
        files, oracle = generated(base), generated(clean)
        assert files and files == oracle, (target, name, files.keys() ^ oracle.keys(),
            [str(k) for k in files.keys() & oracle.keys() if files[k] != oracle[k]])
        print(target, i, name, 'clean and no-op passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    with tempfile.TemporaryDirectory(dir=work, prefix='rotation-') as trial:
        base = Path(trial)
        modes = dict(configurations(base, work))
        for target in TARGETS:
            rotate(base, modes, target)
