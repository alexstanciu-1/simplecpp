"""Compare emitted scalar results with independent signed-word and IEEE oracles."""
import ctypes as c
from itertools import product
import math
from pathlib import Path
import random
import struct
import subprocess
import sys
import tempfile


class Result(c.Structure):
    _fields_ = [('value', c.c_int64), ('failure', c.c_int64)]


def bits(x):
    return struct.unpack('q',struct.pack('d',x))[0]


def number(word):
    return struct.unpack('d',struct.pack('q',word))[0]


def check(library, smoke):
    def bind(symbol):
        fn = getattr(library, 'fn_'+symbol)
        fn.argtypes = [c.c_int64, c.c_int64]
        fn.restype = Result
        return fn

    ratio, quotient, residue, floor, trunc = map(bind, ('ratio','quotient','residue','floor_mod','trunc_mod'))
    minimum = -(1 << 63)
    rng = random.Random(217)
    count = 4 if smoke else 10000
    selected = [minimum,-1,0,1,3,2**53+1,-1-minimum]
    if not smoke:
        selected += [sign*(2**shift+delta) for shift in (31,52,53,54,60,62)
                     for delta in (-1,0,1,3) for sign in (-1,1)]
    pairs = list(product(selected,repeat=2))
    pairs.extend((rng.randrange(minimum,-minimum),rng.randrange(minimum,-minimum)) for _ in range(count))
    integer_checks = float_checks = 0
    for a,b in pairs:
        for fn, valid in ((ratio,b!=0),(quotient,b!=0 and (a,b)!=(minimum,-1)),(residue,b!=0)):
            result = fn(a,b)
            assert bool(result.failure)!=valid,(fn.__name__,a,b,result.failure)
            if valid:
                expected = bits(a/b) if fn is ratio else a//b if fn is quotient else a%b
                assert result.value==expected,(fn.__name__,a,b,result.value,expected)
            integer_checks += 1
    floats = [0.,-0.,1.,-3.,5e-324,sys.float_info.max,math.inf,-math.inf,math.nan]
    if not smoke:
        floats += [sys.float_info.min,-sys.float_info.min,-5e-324,-sys.float_info.max,0.3,-1e300,1e-300]
    words = list(product(map(bits,floats),repeat=2)) + pairs[-count:]
    for a,b in words:
        x,y = number(a), number(b)
        for fn in (floor,trunc):
            result = fn(a,b)
            assert bool(result.failure)==(y==0.),(fn.__name__,x,y,result.failure)
            if y!=0.:
                expected = math.nan if math.isinf(x) else (x%y if fn is floor else math.fmod(x,y))
                ok = math.isnan(number(result.value)) if math.isnan(expected) else result.value==bits(expected)
                assert ok,(fn.__name__,x,y,number(result.value),expected)
            float_checks += 1
    print('integer',integer_checks,'floating',float_checks)


if __name__ == '__main__':
    assert __debug__
    with tempfile.TemporaryDirectory() as tmp:
        target = Path(tmp)/'words.so'
        sources = list((Path(sys.argv[1])/'gen').glob('llvm-*.ll'))
        subprocess.run(['clang','-O2','-fPIC','-shared',*sources,'-o',target],check=True)
        check(c.CDLL(str(target)), '--smoke' in sys.argv)
