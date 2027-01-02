"""BP01 exact reference probes. Use --baseline to replay the C08.8 gaps."""
import argparse
from pathlib import Path

from support import reject_case, run_case


SESSION = """
data struct Slot { public int $n; }
class Session { public vector<Slot> $rows; public int $count=2; }
"""
SETUP = """
$s=new Session();
$row Slot={n:10};
$s->rows[]=$row;
$alias=$s;
"""
ACTIONS = {
    'F4A': '++$x;',
    'F4B': '$x += $s->count;',
    'F4C': '++$s->count; ++$x;',
    'F4D': '$s->rows=[]; ++$x;',
    'F4E': '$s->rows=[]; ++$x;',
}
MODES = ('ordinary', 'shared', 'explicit')
PROJECTED = 'Cannot prove the projected reference survives the call'
STABLE = 'Reference argument requires stable variable storage'


def program(case, mode):
    generic = mode != 'ordinary'
    prefix = '#[Specialize]\n' if mode == 'explicit' else ''
    name = 'bump<T>(T &$x' if generic else 'bump(int &$x'
    call = 'bump<int>' if generic else 'bump'
    constraint = ' where T: Integer' if generic else ''
    formal = ', Session $s' if case in ACTIONS else ''
    argument = ', $s' if case in ACTIONS else ''
    setup = SETUP
    location = '$s->rows[0]->n'
    observe = '$alias->rows[0]->n'
    body = ACTIONS.get(case, '++$x;')
    if case == 'F2Assign':
        formal = ', T $next' if generic else ', int $next'
        constraint = ' where T: Element' if generic else ''
        argument = ', 11'
        body = '$x=$next;'
    if case == 'F4F':
        formal = ', int $count'
        argument = ', $s->count'
        body = '$x += $count;'
    if case == 'F4E':
        setup += '$other=new Session(); $other->rows[]=$row;\n'
        argument = ', $other'
    if case == 'F4C':
        observe += ',":",$alias->count'
    if case == 'F5':
        setup = '$v vector<int>=[10];'
        location = observe = '$v[0]'
    return ('' if case == 'F5' else SESSION) + f"""
{prefix}function {name}{formal}): void{constraint} {{ {body} }}
{setup}
{call}({location}{argument});
echo {observe};
return 0;
"""


def rejection(case, mode, baseline):
    # D invalidates the borrow. E remains conservative pending distinct-owner proof.
    if case == 'F4E' or (baseline and case in ACTIONS):
        return PROJECTED
    if baseline and case == 'F5':
        return STABLE
    if case == 'F4D' or (baseline and case in ('F2', 'F2Assign') and mode == 'shared'):
        return 'Cannot prove the selected element survives the call to bump()'
    return None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('--baseline', action='store_true')
    cases = ('F2', 'F2Assign', *ACTIONS, 'F4F', 'F5')
    parser.add_argument('--case', choices=cases)
    parser.add_argument('--mode', choices=MODES)
    args = parser.parse_args()
    sdk = args.sdk.resolve()
    for case in ([args.case] if args.case else cases):
        for mode in ([args.mode] if args.mode else MODES):
            source = program(case, mode)
            diagnostic = rejection(case, mode, args.baseline)
            if diagnostic:
                reject_case(sdk, source, diagnostic)
                result = 'rejected ' + diagnostic
            else:
                result = {'F4B': '12', 'F4C': '11:3', 'F4F': '12'}.get(case, '11')
                run_case(sdk, source, result)
            print(case, mode, result, flush=True)


if __name__ == '__main__':
    main()
