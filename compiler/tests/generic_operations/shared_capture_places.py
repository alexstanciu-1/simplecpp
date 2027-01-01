"""Check lexical Integer capture slots and descriptor forwarding in the LLVM 2 ABI."""
import argparse
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


CASES = (
    *comparisons('captures', '', [
        Probe('reference', '''
            $f=function() use (&$z):int {
                echo (int)$z,":";
                $z+=1;
                return (int)$z;
            };
            return $f();
        ''', '-1:0|0', extra_module='runtime-numeric'),
        Probe('reborrow', '''
            $outer=function() use (&$z):int {
                $inner=function() use (&$z):int {
                    echo (int)$z,":";
                    $z+=1;
                    return (int)$z;
                };
                $answer=$inner();
                echo $answer,":";
                return (int)$z;
            };
            return $outer();
        ''', '-1:0:0|0', extra_module='runtime-numeric'),
    ], parameters='T &$z', type_arguments=('int16',),
       main='$n int16=-1; echo probe<int16>($n),"|",$n;'),
    *comparisons('captures', 'function readValue<U>(U $n):int where U:Integer {return (int)$n;} ', [
        Probe('forward', '$f=fn():int=>readValue<T>($z); return $f();',
              '-300', extra_module='runtime-numeric'),
    ], type_arguments=('int16',), arguments='(int16)(-300)'),
    # Capture in reverse declaration order to expose any accidental use of the first provider.
    *comparisons('captures', '', [
        Probe('independent', '$f=fn():int=>100*(int)$b+(int)$a; return $f();',
              '-61', extra_module='runtime-numeric'),
    ], parameters='A $a,B $b', binders=('A', 'B'), constraints='A:Integer,B:Integer',
       type_arguments=('byte', 'int16'), arguments='(byte)239,(int16)(-3)'),
    *comparisons('captures', '', [
        Probe('repeated', '$f=fn():int=>10*(int)$a+(int)$b; $a+=1; return $f();', '2392'),
    ], parameters='T $a,T $b', type_arguments=('byte',), arguments='(byte)239,(byte)2'),
    *comparisons('captures', '', [
        Probe('nested', '''
            $outer=function() use ($z):int {
                $inner=fn():int=>(int)$z;
                return $inner();
            };
            return $outer();
        ''', '-300', extra_module='runtime-numeric'),
    ], type_arguments=('int16',), arguments='(int16)(-300)'),
)


def verify_abi(folder, name):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    entries = re.findall(r'^define internal [^@\n]+@(fn_Q_lambda_\w+)\(', ir, re.M)
    calls = re.findall(r'\bcall [^@\n]+@(fn_Q_lambda_\w+)\(([^)]*)\)', ir)
    if len(entries) != (2 if name in ('nested', 'reborrow') else 1) or sorted(entries) != sorted(entry for entry, _ in calls):
        raise AssertionError(f'Expected one direct call per lexical entry, got {entries} and {calls}')
    if name == 'forward':
        helpers = re.findall(r'^define [^@\n]+@fn_g\.readValue\(', ir, re.M)
        forwarded = re.findall(r'\bcall [^@\n]+@fn_g\.readValue\(ptr %p1,', ir)
        if len(helpers) != 1 or len(forwarded) != 1:
            raise AssertionError('Expected one shared helper call with the closure descriptor')
    # Independent captures need distinct descriptors. A repeated binder shares one.
    # A writable reference additionally needs the caller's destination width.
    expected = {
        'reference': [(1, ['%d0', '%slot0'])],
        'reborrow': [(1, ['%d0', '%slot0']), (1, ['%p1', '%p2'])],
        'forward': [(1, ['%d0'])],
        'independent': [(2, ['%d1', '%d0'])],
        'repeated': [(2, ['%d0'])],
        'nested': [(1, ['%d0']), (1, ['%p1'])],
    }
    for (_, args), (captures, providers) in zip(calls, expected[name], strict=True):
        operands = re.findall(r'ptr (%\w+)', args)
        if operands[captures:] != providers:
            raise AssertionError(f'Expected {providers} after {captures} capture slots, got {args}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if (args.case and case.name != args.case) or (args.mode and case.mode != args.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-capture-') as tmp:
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            if case.mode == 'shared':
                verify_abi(Path(tmp), case.name)
