class Trace:
    word: int = 0

def integer(trace: Trace, value: int, digit: int) -> int:
    trace.word = trace.word * 10 + digit
    return value

def floating(trace: Trace, value: float, digit: int) -> float:
    trace.word = trace.word * 10 + digit
    return value

def all_float(trace: Trace, a: float, b: float, c: float) -> bool:
    if floating(trace, a, 1) < floating(trace, b, 2) <= floating(trace, c, 3):
        return True
    return False

def mixed(trace: Trace, a: int, b: float, c: int) -> bool:
    return integer(trace, a, 1) < floating(trace, b, 2) <= integer(trace, c, 3)

def rounds(a: int, b: float, c: int) -> bool:
    return a == b == c

def keeps_middle(a: float, b: int, c: int) -> bool:
    return a <= b > c

def audit() -> int:
    trace: Trace = Trace()
    if not all_float(trace, -0.0, 0.5, 0.5) or trace.word != 123:
        return 1
    trace.word = 0
    if all_float(trace, 0.5, 0.5, 9.0) or trace.word != 12:
        return 2
    trace.word = 0
    if all_float(trace, 0.0, 0.5, 0.25) or trace.word != 123:
        return 3
    trace.word = 0
    if not mixed(trace, 1, 1.5, 2) or trace.word != 123:
        return 4
    trace.word = 0
    if mixed(trace, 2, 1.5, 9) or trace.word != 12:
        return 5
    trace.word = 0
    if mixed(trace, 1, 1.5, 1) or trace.word != 123:
        return 6
    # Mixed comparison rounds 2^53 + 1 to 2^53.
    if not rounds(9007199254740993, 9007199254740992.0, 9007199254740992):
        return 7
    # The integer-only second link needs the original integer to distinguish the two.
    if not keeps_middle(9007199254740992.0, 9007199254740993, 9007199254740992):
        return 8
    return 0

return audit()
