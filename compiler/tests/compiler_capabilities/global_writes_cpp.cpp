int update_cpp() {
    ::root = 4;
    ++::root;
    Data::count += 1;
    ::Data::label += "C";
    echo Data::label;
    return ::root;
}
