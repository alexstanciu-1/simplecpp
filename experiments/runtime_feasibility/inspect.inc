// Exercise delimiters, disjoint runs, high bytes, empty tails and heap ownership.
#include <vector>
static void expect(int kind, const std::string& row, std::vector<std::string> fields) {
    scpp::string input(row.data(), row.size());
    const int base = 100000 * kind;
    if (RUN(base, input) != fields.size()) std::abort();
    for (int i = 0; i < fields.size(); ++i) {
        const int request = base + (i + 1) * 1024;
        if (RUN(request, input) != fields[i].size()) std::abort();
        for (int j = 0; j < fields[i].size(); ++j)
            if (RUN(request + j + 1, input) != static_cast<unsigned char>(fields[i][j])) std::abort();
    }
}
static void check_fields() {
    std::string binary("a\0\xff", 3);
    std::string heap(54, 'x');
    for (int kind : {2, 4, 8}) {
        expect(kind, "", {""});
        expect(kind, ",,", {"", "", ""});
        expect(kind, heap + "," + binary + ",,", {heap, binary, "", ""});
    }
    expect(4, R"(a,"b,c","d""e",,f)", {"a", "b,c", "d\"e", "", "f"});
    expect(4, R"("","""","x""y""z",)", {"", "\"", "x\"y\"z", ""});
    expect(4, "\"" + heap + "\"\"" + binary + "\",\"" + heap + "\"", {heap + "\"" + binary, heap});
    expect(4, R"(a"b"c,"x)", {"abc", "x"});
    std::string row(41, 'z');
    row += ",more";
    for (int kind : {2, 4}) {
        try { RUN(kind, scpp::string(row.data(), row.size())); std::abort(); }
        catch (const scpp::str::injected_failure&) {}
    }
}
