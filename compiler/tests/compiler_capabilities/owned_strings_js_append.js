function rewrite_js_append(&left: string, &calls: int): string {
    ++calls;
    left = "changed";
    return "+";
}

function require_js_append(): bool {
    let left: string = "a\0";
    let calls: int = 0;
    let joined: string = left + rewrite_js_append(left, calls);
    left = joined;
    left += rewrite_js_append(left, calls);
    return joined === "a\0+" && left === "a\0++" && calls === 2;
}
