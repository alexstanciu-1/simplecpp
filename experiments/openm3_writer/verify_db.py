"""Drive the pinned upstream save suite with an edited source and the experimental writer objects."""
import argparse
from pathlib import Path
import sys
import shutil

from bench import configure, measure, ORIGINAL, REVISED

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("sample",type=Path)
parser.add_argument("compiler",type=Path)
parser.add_argument("toolchain",type=Path)
parser.add_argument("invoice",type=Path)
parser.add_argument("--variant",choices=["four-pch","auto-pch","auto-callback-pch"],default="four-pch")
args = parser.parse_args()
test = (args.sample/"tests/check_db_save.py").resolve()


def replace_writer(work):
    # The upstream test calls its publication directory 'generated'.
    (work/"cpp").symlink_to(work/"generated",target_is_directory=True)
    target = work/"partition"
    target.mkdir()
    translation = configure(work,target,args.variant)
    assert REVISED in translation and ORIGINAL not in translation
    measure(target,8)
    shutil.copy2(target/"program",work/"native/program")


source = test.read_text()
needle = "    compile_writer()\n"
assert source.count("\n"+needle)==1 and source.count(ORIGINAL)==1
source = source.replace(ORIGINAL,REVISED).replace("\n"+needle, '''
    writer = app / "samples/invoice/app/invoice_writes.phs"
    before = writer.read_text()
    assert before.count(ORIGINAL) == 1
    writer.write_text(before.replace(ORIGINAL, REVISED))
    compile_writer()
    replace_writer(work)
''',1)
sys.argv = [str(test),str(args.compiler),str(args.toolchain),str(args.invoice)]
exec(compile(source,str(test),"exec"), dict(__file__=str(test),__name__="__main__",
     replace_writer=replace_writer, ORIGINAL=ORIGINAL,REVISED=REVISED))
