"""Execute an exception from an unchanged writer object before and after the five-file edit."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess

from five_edits import edit_writer, feature


def check(pin, compiler, work):
    work.mkdir(parents=True)
    subprocess.run(['tar', '-xf', pin/'invoice.tar', '-C', work], check=True)
    app, cpp, native = (work/name for name in ('app', 'cpp', 'native'))
    src = app/'samples/invoice/app/invoice_writes.phs'
    logical = 'invoice/samples/invoice/app/invoice_writes.phs'
    main = app/'samples/invoice/main.phs'
    main.write_text(main.read_text().replace('$args = cli_arguments();', '''$args = cli_arguments();
if (count($args) === 2 && $args[1] === "--line-probe") {
    try {
        $items vector<InvoiceData> = [];
        invoice_delete_ids(new Schema(), "line-probe", $items);
        return 2;
    } catch (Exception $error) {
        echo $error->get_file(), ":", $error->get_line(), " ", $error->get_message(), "\\n";
        return 0;
    }
}'''))
    config = work/'toolchain.json'
    config.write_text(json.dumps(dict(json.loads((pin/'toolchain-j12.json').read_text()), jobs=8)))
    env = dict(os.environ, XDEBUG_MODE='off',
               SCPP_SOURCE_GENERATORS=json.dumps({'openm3.models': str(pin/'openm3-modelgen')}),
               SCPP_EXPRESSION_PROVIDERS=json.dumps({'openm3.orm': {'executable': str(pin/'openm3-query-provider')}}))

    def observe():
        subprocess.run(['php8.5', compiler/'compiler/main.php', 'build', app/'module.json',
                        compiler/'build/clang/native-layout/facts.json', cpp, native, config],
                       cwd=app, env=env, stdout=subprocess.DEVNULL, check=True)
        text = src.read_text()
        start = text.index('function invoice_delete_ids(')
        pos = text.index('throw new Exception("Unknown top-level collection', start)
        line = text.count('\n', 0, pos) + 1
        output = subprocess.check_output([native/'program', '--line-probe'], cwd=app/'samples/invoice', env=env)
        assert output == f'{logical}:{line} Unknown top-level collection line-probe\n'.encode(), output
        manifest = json.loads((cpp/'manifest.json').read_text())
        plan = manifest['partitions'][logical]
        stamps = {}
        for path in [manifest['sources'][logical], *plan['files']]:
            if path.endswith('.cpp'):
                obj = native/('unit-' + hashlib.sha256(str(cpp/path).encode()).hexdigest() + '.o')
                stamps[path] = obj.stat().st_mtime_ns
        probe, = [p for p in stamps if any('invoice_delete_ids_(' in row and row.endswith(')')
                                            for row in (cpp/p).read_text().splitlines())]
        print(output.decode().strip(), flush=True)
        return line, stamps, probe, plan['locations']

    original = {p: p.read_bytes() for p in [src, main, app/'samples/invoice/app/load_models.phs',
                                              app/'modules/orm/schema.phs', app/'modules/orm/mariadb/ddl.phs']}
    line, before, probe, table = observe()
    feature(app, include_sync=False)
    edit_writer(app)
    shifted, after, _, _ = observe()
    assert shifted == line + 14
    for p, data in original.items():
        p.write_bytes(data)
    reverted, restored, _, _ = observe()
    assert reverted == line
    for a, b in [(before, after), (after, restored)]:
        changed = {p for p in a if a[p] != b[p]}
        assert len(changed) == 2 and table in changed and probe not in changed


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('pin', 'compiler', 'work'):
        parser.add_argument(name, type=Path)
    args = parser.parse_args()
    check(args.pin.resolve(), args.compiler.resolve(), args.work.resolve())
