"""Profile a single edit compile with Clang's time trace, outside the timed trials."""
import argparse
import json
from pathlib import Path
import shlex
import subprocess
import tempfile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("work",type=Path)
parser.add_argument("object")
args = parser.parse_args()
commands = subprocess.check_output(["ninja","-t","commands",args.object],cwd=args.work,text=True)
command = shlex.split(commands.splitlines()[-1])
with tempfile.TemporaryDirectory() as temp:
    output = Path(temp)
    command[command.index("-o")+1]=str(output/"trace.o")
    command[command.index("-MF")+1]=str(output/"trace.d")
    subprocess.run([*command,"-ftime-trace="+str(output/"trace.json")],cwd=args.work,check=True)
    events=json.loads((output/"trace.json").read_text())["traceEvents"]
    print(json.dumps({e["name"][6:]:round(e["dur"]/1000,1) for e in events if e["name"] in
                      ("Total Frontend","Total Backend","Total Optimizer","Total CodeGenPasses","Total ExecuteCompiler")}))
