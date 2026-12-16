function update_js(): int {
    \root += 1;
    \root--;
    ++Data.count;
    \Data.label += "J";
    echo Data.label, Data.count;
    return \root;
}
