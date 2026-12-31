"""Generate linear-size PHS probes for nested destinations and committed values."""


def cases(depth: int) -> dict[str, tuple[str, bytes]]:
    """Return standalone programs and their expected traces at a positive nesting depth."""
    if depth < 1:
        raise ValueError('depth must be positive')

    target = '$items[key(0)]'
    compound = 'seed()'
    for index in reversed(range(depth)):
        # Alternate which arm continues so either side can hide an unwanted evaluation.
        skipped = '$items[key(1)]'
        left, right = (target, skipped) if index % 2 == 0 else (skipped, target)
        target = f'(pick({index}) ? {left} : {right})'
        compound = f'($items[key({index})] += observe({compound}))'

    key = 'function key(int $i):int { echo "K",$i,","; return $i; }\n'
    selection = key + f"""
function pick(int $i):bool {{ echo "P",$i,","; return $i % 2 === 0; }}
$items vector<int> = [4,90];
$prior=({target} += 3)++;
echo "|",$prior,":",$items[0],":",$items[1];
return 8;
"""
    picks = ''.join(f'P{i},' for i in range(depth))

    # Keys run outside-in. Each enclosing call observes its child's committed value.
    initial = ','.join(['1'] * depth)
    writes = key + f"""
function seed():int {{ echo "S"; return 2; }}
function observe(int $v):int {{ echo "V",$v,","; return $v; }}
$items vector<int> = [{initial}];
$result={compound};
echo "|",$result;
for ($i int=0; $i<{depth}; $i++) {{ echo ":",$items[$i]; }}
return 8;
"""
    keys = ''.join(f'K{i},' for i in range(depth))
    observations = ''.join(f'V{v},' for v in range(2, depth + 2))
    slots = ''.join(f':{v}' for v in range(depth + 2, 2, -1))
    return {
        'selection': (selection, f'{picks}K0,|7:8:90'.encode()),
        'compound': (writes, f'{keys}S{observations}|{depth + 2}{slots}'.encode()),
    }
