"""Reusable binary-string condition probe for native backends."""

functions = r'''
function choose(string $input):string { echo "L"; return $input; }
function fallback():string { echo "R"; return "selected"; }
'''

checks = r'''
if (choose("0") || choose("") || !choose("\0")) { return 1; }
if ((choose($original) ?: fallback()) !== $original || (choose("0") ?: fallback()) !== "selected") { return 1; }
'''

trace = b"LLLLLR"
