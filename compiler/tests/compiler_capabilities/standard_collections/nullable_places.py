"""Replay the native nullable collection place oracle through installed SDKs."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import ROOT, TESTS

sys.path.insert(0, str(ROOT / 'compiler/tests'))
from collection_place_cases import outcomes


def verify(program):
    for count, expected in enumerate(outcomes(installed=True)):
        actual = observe(program, *['arg'] * count, host_exception=expected[0] == 1)
        assert actual == expected, (count, actual, expected)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    source = (ROOT / 'compiler/tests/fixtures/lowered_ir/nullable_collection_places/main.phs').read_text()
    with tempfile.TemporaryDirectory(prefix='places-', dir=work) as trial:
        for client, sanitized in clients(work, Path(trial)):
            out, _, links = client.build('places', source, modules=['numeric'])
            verify(out / 'bin/program')
            if sanitized:
                verify(client.instrument(out, links, sanitized))
            _, report, _ = client.build('places', source, modules=['numeric'])
            assert not report['rebuilt'] and not report['native'].get('linked'), report
            print(client.name, '37 nullable collection modes passed', flush=True)
            # Native lowering lacks these two nested literal layouts. Keep an independent oracle.
            maps = (TESTS / 'optional_maps.phs').read_text()
            expected = 'falseKfalsefalsetrue:falsefalsetruefalse:truefalse33:Cfalse0:long text held by a managed string'
            out, _, links = client.check('optional_maps', maps, expected)
            if sanitized:
                actual = observe(client.instrument(out, links, sanitized))
                assert actual == (0, expected.encode(), b''), actual
            print(client.name, 'nested nullable maps passed', flush=True)
