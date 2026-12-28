"""Exercise the actual compiled output routine on raw words independent of literal parsing."""
import argparse
from decimal import Decimal, ROUND_HALF_UP, localcontext
import json
import math
from pathlib import Path
import random
import re
import struct
import subprocess
import tempfile


def expected(bits):
    # Python supplies shortest digits. The source contract chooses notation
    # by byte length, choosing fixed on a tie, including exact large integers.
    x = struct.unpack('<d',struct.pack('<Q',bits))[0]
    if math.isnan(x):
        return 'nan'
    if math.isinf(x):
        return '-inf' if x < 0 else 'inf'
    if x == 0:
        return '-0' if bits >> 63 else '0'
    digits = Decimal(repr(x)).normalize()
    fixed = str(int(x)) if x.is_integer() else format(digits,'f')
    coefficient, exponent = format(digits,'e').split('e')
    scientific = f'{coefficient}e{int(exponent):+03d}'
    return min((fixed,scientific),key=len)


def words():
    # Powers of two change the midpoint spacing. Include both parities at
    # the surrounding exponent transitions and the extremes of each binade.
    for exponent in range(2048):
        for mantissa in (0,1,2,(1<<52)-2,(1<<52)-1):
            yield exponent<<52 | mantissa
    for exponent in range(-323,309):
        bits = struct.unpack('<Q',struct.pack('<d',float(f'1e{exponent}')))[0]
        yield from (bits-1,bits,bits+1)
    rng = random.Random(21622)
    for _ in range(8192):
        yield rng.getrandbits(64)


def grouped(bits):
    x = struct.unpack('<d',struct.pack('<Q',bits))[0]
    if not math.isfinite(x):
        return '|'.join(['nan' if math.isnan(x) else 'inf']*3)
    # Exact whole digits are used even if scientific display would be shorter.
    exact = Decimal.from_float(x)
    shortest = exact if x.is_integer() else Decimal(repr(x))
    fraction = max(0,-shortest.as_tuple().exponent)
    answers = []
    with localcontext() as context:
        context.prec = 350
        for places in (-2,2,20):
            source = exact if places > fraction else shortest
            number = source.quantize(Decimal(1).scaleb(-places),rounding=ROUND_HALF_UP)
            answers.append(format(number if number else abs(number),f',.{max(0,places)}f'))
    return '|'.join(answers)


def json_expected(bits):
    value = struct.unpack('<d',struct.pack('<Q',bits))[0]
    if not math.isfinite(value):
        return 'failed|failed'
    text = format(value, '.17g')
    return f'{text}|{text}'


def json_boundaries():
    # Keep both signs, extreme subnormals, and values on either side of the
    # rounded exponent thresholds and exact ties to even.
    valid = (0.1, 1e-4, 1e-5, 1e16, 1e17, 1e23,
             1.00000762939453125, 1.00002288818359375, 2.2250738585072014e-308)
    boundaries = [0, 1, (1<<52)-1, 0x7fefffffffffffff, 0x7ff0000000000000,
                  0x7ff0000000000001, 0x7ff8000000000000]
    for number in valid:
        bits = struct.unpack('<Q', struct.pack('<d', number))[0]
        boundaries.extend((bits-1, bits, bits+1))
    return boundaries + [bits | (1<<63) for bits in boundaries]


def exercise(directory, values, oracle=expected, archives=()):
    with tempfile.TemporaryDirectory() as work:
        root = Path(work)
        units = []
        changed = 0
        for file in sorted((directory/'gen').glob('llvm-*.ll')):
            ir = file.read_text()
            if 'define i64 @fn_render(i64 %p0)' in ir:
                # The driver is the only substitute. Keep the emitted function,
                # output code, failure transport, string provider and linkage.
                n = len(values)
                data = ', '.join(f'i64 {x}' for x in values)
                driver = f'''@inputs = private constant [{n} x i64] [{data}]
define i32 @main(i32 %argc, ptr %argv) {{
entry:
  br label %body
body:
  %i = phi i64 [0, %entry], [%next, %advance]
  %addr = getelementptr [{n} x i64], ptr @inputs, i64 0, i64 %i
  %x = load i64, ptr %addr
  %fail = call i64 @fn_render(i64 %x)
  %ok = icmp eq i64 %fail, 0
  br i1 %ok, label %advance, label %error
advance:
  %next = add i64 %i, 1
  %done = icmp eq i64 %next, {n}
  br i1 %done, label %success, label %body
error:
  ret i32 1
success:
  ret i32 0
}}'''
                ir, count = re.subn(r'^define i32 @main\(.*?^}',driver,ir,flags=re.M|re.S)
                changed += count
            unit = root / file.name
            unit.write_text(ir)
            units.append(unit)
        if changed != 1:
            raise ValueError('Expected a binary64 driver fixture from the installed checks')
        program = root/'test'
        subprocess.run(['clang','-O1',*units,*archives,'-o',program],check=True)
        result = subprocess.run([program],capture_output=True,check=True,timeout=120)
        actual = result.stdout.decode('ascii').splitlines()
        if result.stderr or len(actual) != len(values):
            raise ValueError((result.stderr,len(values),len(actual)))
        for bits, text in zip(values,actual):
            want = oracle(bits)
            if want != text:
                raise ValueError((hex(bits),want,text))
        print(len(values),'binary64 words matched')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('fixture',type=Path)
    parser.add_argument('--smoke',action='store_true')
    profiles = parser.add_mutually_exclusive_group()
    profiles.add_argument('--grouped',action='store_true',help='Use the precision_stream fixture and number_format oracle')
    profiles.add_argument('--json',action='store_true',help='Use the json-binary64-stream fixture and classic general-format oracle')
    args = parser.parse_args()
    values = list(words())
    if args.json:
        manifest = json.loads((args.fixture/'gen/llvm-manifest.json').read_text())
        archive, = map(Path, manifest['link_inputs'])
        assert archive.parent.parent.name == 'json' and archive.is_file(), archive
        samples = values[::127] if args.smoke else values
        exercise(args.fixture, list(dict.fromkeys([*json_boundaries(), *samples])), json_expected, [archive])
    else:
        exercise(args.fixture, values[::511] if args.smoke else values, grouped if args.grouped else expected)
