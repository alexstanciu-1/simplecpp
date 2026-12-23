"""Installed interface dispatch and callback borrowing. Use the same WORK as fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/interface_collections.py WORK --sanitize
"""
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import ROOT, execute

# Match the ordinary lowered_ir_collections.py fixtures including embedded NULs.
CASES = {
    'hash_prices': '9:A\0B=9;A=7;22:13:7/31:',
    'vector_returns': '7294A\0B80',
    'borrowed_collection_callbacks': '2:6|3:7|4:11|8:8|9:9|10:10',
}


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='interface-', dir=work))
    print(trial, flush=True)
    for client, sanitized in clients(work, trial):
        client.build('record-slot', 'struct R {public int $x;} interface I {public function write(R &$r):void;}',
                     error='Writable inline record parameters require a direct synchronous call')
        client.build('record-input', 'struct R {public int $x;} $op function<int(R&)>;',
                     error='Unsupported callback signature component')
        client.build('readonly-input', 'function f(callback<int,vector<int>&> $op, const vector<int> &$v):int '
                     '{return $op($v);}', error='Cannot write through read-only reference')
        client.build('wrong-input', 'function f(callback<int,hash<bool,string>&> $op, hash<int,string> &$h):int '
                     '{return $op($h);}', error='Reference argument requires exact storage type')
        for name, expected in CASES.items():
            source = ROOT/'compiler/tests/fixtures/lowered_ir'/name
            helpers = [(p.name, p.read_text()) for p in sorted(source.glob('*.phs')) if p.name != 'main.phs']
            body = (source/'main.phs').read_text()
            out, _, paths = client.build(name, body, helpers=helpers)
            execute(out/'bin/program', expected)
            if sanitized:
                client.sanitize(out, paths, sanitized, expected)
            _, report, _ = client.build(name, body, helpers=helpers)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
            print(client.name, name, 'passed', flush=True)


if __name__ == '__main__':
    main()
