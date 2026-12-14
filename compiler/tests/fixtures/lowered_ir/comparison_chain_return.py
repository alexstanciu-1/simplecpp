class Trace:
    word: int = 0

def mark(trace: Trace, value: int, digit: int) -> int:
    trace.word = trace.word * 10 + digit
    return value

def ordered(a: int, b: int, c: int) -> bool:
    return a < b <= c

def in_condition(trace: Trace, a: int, b: int, c: int) -> bool:
    if mark(trace, a, 1) < mark(trace, b, 2) <= mark(trace, c, 3):
        return True
    return False

def direct(trace: Trace, a: int, b: int, c: int) -> bool:
    return mark(trace, a, 1) < mark(trace, b, 2) <= mark(trace, c, 3)

def check(a: int, b: int, c: int, expected: bool, word: int) -> bool:
    actual: Trace = Trace()
    control: Trace = Trace()
    if direct(actual, a, b, c) != expected or actual.word != word:
        return False
    return in_condition(control, a, b, c) == expected and control.word == word

def audit() -> int:
    if not ordered(1, 2, 2):
        return 1
    if not check(1, 3, 3, True, 123):
        return 2
    if not check(3, 3, 9, False, 12):
        return 3
    if not check(0, 7, 6, False, 123):
        return 4
    return 0

return audit()
