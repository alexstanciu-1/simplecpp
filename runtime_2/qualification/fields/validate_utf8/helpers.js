function js_utf8_valid(input: string): bool {
    return string_utf8_is_valid(input);
}

function js_codepoint_at(input: string, index: int): int {
    return string_utf8_codepoint_at(input, index);
}
