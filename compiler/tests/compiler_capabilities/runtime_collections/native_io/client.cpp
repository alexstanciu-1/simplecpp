string change_separator(vector<string>& values) {
    values[0] = "changed";
    return ",";
}

string check_cpp(vector<string> values) {
    string text = join(values, change_separator(values));
    if (values[0] != "changed") { return "missing argument effect"; }
    return text;
}
