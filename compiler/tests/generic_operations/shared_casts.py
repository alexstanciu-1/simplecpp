"""Check descriptor selection for Integer binders that appear only in casts."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check, definitions, verify_ir
from writable_inline_paths import llvm


def probes():
    # A symbolic first parameter selects record projections. With only a word
    # input, the whole-value convention must also publish U independently of T.
    for name, parameters, prefix in [('record', 'T $z,int $n', '2,'), ('whole', 'int $n', '')]:
        call = 'probe<int,byte>(' + prefix
        yield from comparisons('casts', '', [
            Probe(name, 'return (int)(U)(U)$n;', '255|'),
        ], parameters, f'echo {call}255),"|",{call}256);', binders=('T', 'U'),
            constraints='T:Integer,U:Integer', type_arguments=('int', 'byte'))
    yield from comparisons('casts', 'function effect(int $n):int {echo "E"; return $n;} ', [
        Probe('effect', 'return (int)(T)effect((int)$z+1);', 'E255|E'),
    ], main='echo probe<byte>(254),"|",probe<byte>(255);', type_arguments=('byte',))
    yield from comparisons('casts', '', [
        Probe('constant', 'return (int)(U)256;', '', generic_error='Conversion is outside uint8 range (constant 256 for U)'),
        Probe('distinct', 'return (int)(U)$z;', '', generic_error='Unsupported explicit conversion from T to U'),
    ], 'T $z,int $n', binders=('T', 'U'), constraints='T:Integer,U:Integer',
        type_arguments=('int', 'byte'), arguments='2,3')
    yield from comparisons('casts', '', [
        Probe('identity', 'return (T)$z;', 'ok',
              shared_error='Unavailable descriptor for probe<T=string> (element.cast_provider at '),
    ], constraints='T:Element', type_arguments=('string',), arguments='"ok"', result='T')


def verify(sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in probes():
        if case.mode == 'explicit' or (case.mode == 'ordinary' and case.name in ('constant', 'distinct')):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-cast-') as tmp:
            folder = Path(tmp)
            if case.name in ('record', 'whole', 'effect'):
                llvm(folder, sdk, case.source, (1, case.output.encode(), b'integer_cast_out_of_range\n'))
                verify_ir(folder)
                definitions(folder, case, probe_only=True)
            else:
                check(folder, sdk, case, probe_only=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    verify(parser.parse_args().sdk.resolve())
