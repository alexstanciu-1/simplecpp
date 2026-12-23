"""Run callback_parity.py WORK [--sanitize] after publishing SDKs as in fields.py."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from modules import generated
from run import FLAGS, TARGETS


CASES = {
    'callback_presence': ('K6;Rfalse0;falseKfalsetrue;falsetruefalse;truefalse;truefalsefalsefalseMfalse0'
                          ';truefalsefalseLfalse0;Ntruefalsefalse;Ntruefalse'),
    'callback_reference': '10010932',
    'callback_table_cursor': '55001550;2122232;57stop2042;6273',
    'callback_rows': 'leftzrightchanged23;120zchanged;stop20retained value;1first01first01z0;120170',
}


if __name__ == '__main__':
    # Prefix checks may intentionally discard a checked borrow before the next key.
    FLAGS.extend(['-Wall', '-Wextra', '-Werror'])
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='callback-parity-', dir=root))
    print(work, flush=True)
    programs = {name: Path(__file__).with_name(name+'.phs').read_text() for name in CASES}
    for target in TARGETS:
        label, rows = census(work, programs, 'production', target, None)
        for name, expected in CASES.items():
            assert rows[name] == ['run', 0, expected.encode().hex(), ''], (label, name, rows[name])
        print(label, len(CASES), 'passed', flush=True)
    for client, sanitized in clients(root, work):
        for name, expected in CASES.items():
            out, _, links = client.check(name, programs[name], expected)
            if sanitized:
                client.sanitize(out, links, sanitized, expected)
            _, report, _ = client.check(name, programs[name], expected)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
        source = programs['callback_reference']
        client.build('callback_reference', source.replace('return $slot;', 'return $view;', 1),
                     error='must originate in its writable parameter')
        client.build('callback_reference', '$f function<vector<int>&(const vector<int>&)>;',
                     error='exactly one writable parameter')
        expected = CASES['callback_reference']
        restored, _, _ = client.check('callback_reference', source, expected)
        clean, _, _ = client.check('clean_reference', source, expected)
        assert generated(restored) and generated(restored) == generated(clean)
        print(client.name, len(CASES), 'passed with incremental checks', flush=True)
