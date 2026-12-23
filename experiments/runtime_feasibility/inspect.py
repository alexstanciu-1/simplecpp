"""Inspect a completed G4.1 run on the same host, outside timed execution."""
import csv
from pathlib import Path
import re
import statistics
import subprocess
import sys
import time

out, cpp, llvm = map(Path, sys.argv[1:])
with (out/'units.csv').open('w') as stream:
    writer = csv.writer(stream)
    writer.writerow(['arm','input_bytes','optimized_ir_bytes','object_bytes','exe_bytes','compile_ms',
                     'scan_vector_ir','scan_vector_asm','scan_calls'])
    for arm in ['cpp','ll','view-cpp','view-ll']:
        mode = arm.split('-')[-1]
        sdk = cpp if mode == 'cpp' else llvm
        pkg = sdk/(sdk/'current').read_text().strip()
        unit = out/arm/('unit0.'+mode)
        obj = Path(str(unit)+'.o')
        ir = Path(str(obj)+'.ll')
        body = re.search(r'^define [^\n]*fn_count_commas[^\n]*\{\n(.*?)^\}',ir.read_text(),re.M|re.S)[1]
        asm = re.search(r'^[0-9a-f]+ <[^\n]*fn_count_commas[^\n]*>:\n(.*?)(?:\n\n|\Z)',Path(str(obj)+'.asm').read_text(),re.M|re.S)[1]
        calls = sorted(set(re.findall(r'(?:call|invoke) [^@\n]*@([^ (]+)',body)))
        times = []
        for iteration in range(6):
            start = time.monotonic()
            subprocess.run(['clang++','-std=c++23','-stdlib=libc++','-O2','-Wno-unused-command-line-argument',
                            '-Wno-override-module','-Dmain=app_main','-I'+str(pkg),'-c',unit,'-o',out/'sample.o'],check=True)
            if iteration:
                times.append(1000*(time.monotonic()-start))
        writer.writerow([arm,unit.stat().st_size,ir.stat().st_size,obj.stat().st_size,(out/arm/'time').stat().st_size,
                         round(statistics.median(times),2),'llvm.vector.reduce' in body or 'vector.body' in body,
                         bool(re.search(r'\b(?:xmm|ymm|zmm)\d+',asm)),' '.join(calls)])
