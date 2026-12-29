def py_utf8_valid(input: string) -> bool:
    return string_utf8_is_valid(input)


def py_slice_codepoints(input: string, start: int, length: int) -> string:
    return string_utf8_slice_codepoints(input, start, length)
