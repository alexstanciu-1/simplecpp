bool cpp_utf8_valid(string input) {
    return string_utf8_is_valid(input);
}

int cpp_codepoint_count(string input) {
    return string_utf8_codepoint_count(input);
}
