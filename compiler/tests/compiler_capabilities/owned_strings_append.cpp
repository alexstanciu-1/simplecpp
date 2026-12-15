string rewrite_cpp_append(string &left, int &calls) {
    ++calls;
    left = "changed";
    return "+";
}

bool require_cpp_append() {
    string left = "a\0";
    int calls = 0;
    string joined = left + rewrite_cpp_append(left, calls);
    left = joined;
    left += rewrite_cpp_append(left, calls);
    return joined === "a\0+" && left === "a\0++" && calls === 2;
}
