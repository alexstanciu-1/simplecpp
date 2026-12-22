// Both consumers supply c_path() and the filesystem alias from scalar.inc.
#include <algorithm>
#include <vector>

namespace {
const char* scan_names(const scpp::string& path, std::vector<std::string>& names) {
    const auto* name = c_path(path);
    if (!name) return "fs_scan: invalid path";
    std::error_code error;
    files::directory_iterator entry(name, error), end;
    while (!error && entry != end) {
        names.push_back(entry->path().filename().string());
        entry.increment(error);
    }
    if (error) return "fs_scan: cannot enumerate directory";
    std::sort(names.begin(), names.end());
    return nullptr;
}
}
