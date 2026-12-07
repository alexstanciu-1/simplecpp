"""Common five-file change for the OpenM3 billing parity checks."""
from pathlib import Path
import re


def five_file_edit(app, manifest):
    edits={}
    for name in ("carrier_manifest","contract_calendar","milestone_billing","remittance","returns"):
        path,=[app/u for u in manifest["sources"] if Path(u).name==name+".phs"]
        source=path.read_text()
        changed,n=re.subn(r'^(\s*)throw new Exception\("([^"\n]+)"\);',lambda m:m[1]+'throw new Exception(\n'+m[1]+f'    "[edit {name}] '+m[2]+'");',source,count=10,flags=re.M)
        assert n==10
        edits[path]=(source,changed)
    return edits
