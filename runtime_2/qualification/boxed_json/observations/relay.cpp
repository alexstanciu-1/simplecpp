bool has_cpp(mixed value, string key) {
    return count(value) == 5 && !empty(value) && value->has(key);
}
