#include "filesystem_provider.hpp"
#if __has_include(<scpp/filesystem/stamp.hpp>)
#include <scpp/filesystem/stamp.hpp>
#endif

#include "values.inc"

namespace scpp::fs {
#if __has_include(<scpp/filesystem/stamp.hpp>)
result_file_stamp stamp(const string& path) {
    const auto* name = c_path(path);
#ifdef _WIN32
    struct _stat64 info{};
    const bool ok = name && ::_stat64(name, &info) == 0;
#else
    struct stat info{};
    const bool ok = name && ::stat(name, &info) == 0;
#endif
    if (!ok) return result_file_stamp{failure("fs_file_stamp: cannot stat path")};
    if (!std::in_range<int64>(info.st_mtime) || !std::in_range<int64>(info.st_size) || info.st_size < 0) {
        return result_file_stamp{failure("fs_file_stamp: metadata out of range")};
    }
    return result_file_stamp{file_stamp{static_cast<int64>(info.st_mtime), static_cast<int64>(info.st_size)}};
}
#endif

result_vector_string scan(const string& path) {
    std::vector<std::string> names;
    if (const auto* error = scan_names(path, names)) return result_vector_string{failure(error)};
    vector_string values;
    for (const auto& item : names) values.append(owned_string(item));
    return result_vector_string{std::move(values)};
}
}
