function mark(value: int): int {
    echo value;
    return value;
}

function fail_value(): int {
    echo "F";
    throw new Exception("value failed");
}

function keyed_mixed(mode: int): mixed {
    if (mode === 1) {
        return ["1" => mark(1), 1 => mark(2), "later" => mark(3)];
    }
    if (mode === 2) {
        return [2147483648 => mark(1), "later" => mark(2)];
    }
    if (mode === 3) {
        return ["same" => mark(1), "same" => fail_value(), "later" => mark(3)];
    }
    return ["left" => mark(1), "0" => mark(2), "A\0B" => "heap-backed text with\0a counted byte"];
}

function keyed_dynamic(mode: int): dynamic {
    if (mode === 1) {
        return {same: mark(1), same: mark(2), later: mark(3)};
    }
    let object = {left: mark(3), "0": mark(4), "other": mark(5)};
    return object;
}
