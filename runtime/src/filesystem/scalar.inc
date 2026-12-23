// Shared by the full filesystem provider and the qualified SDK subset.
// The including unit supplies the generated declarations for its active string ABI.
#include <cstdio>
#include <cstring>
#include <filesystem>
#include <string>
#ifdef _WIN32
#ifndef NOMINMAX
#define NOMINMAX
#endif
#include <windows.h>
#else
#include <unistd.h>
#endif

namespace {
const char* c_path(const scpp::string& path) {
    const auto* bytes = path.data();
    return std::memchr(bytes, '\0', static_cast<std::size_t>(path.size())) == nullptr ? bytes : nullptr;
}
}

namespace {
namespace files = std::filesystem;

scpp::string owned_string(const std::string& bytes) {
    return scpp::string{bytes.data(), static_cast<scpp::int64>(bytes.size())};
}

files::file_status status_of(const scpp::string& path, bool follow) {
    const auto* name = c_path(path);
    if (!name) return {};
    std::error_code error;
    return follow ? files::status(name, error) : files::symlink_status(name, error);
}

#ifdef _WIN32
// Inspect and delete the same entry even if another process replaces its path.
bool remove_windows_entry(const char* name, bool directory_only) {
    if (!name) return false;
    HANDLE entry = ::CreateFileA(name, DELETE | FILE_READ_ATTRIBUTES,
        FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, nullptr, OPEN_EXISTING,
        FILE_FLAG_OPEN_REPARSE_POINT | FILE_FLAG_BACKUP_SEMANTICS, nullptr);
    if (entry == INVALID_HANDLE_VALUE) return false;
    BY_HANDLE_FILE_INFORMATION info{};
    bool removed = false;
    if (::GetFileInformationByHandle(entry, &info)) {
        const bool directory = (info.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) != 0
            && (info.dwFileAttributes & FILE_ATTRIBUTE_REPARSE_POINT) == 0;
        if (directory == directory_only) {
            FILE_DISPOSITION_INFO disposition{TRUE};
            removed = ::SetFileInformationByHandle(entry, FileDispositionInfo, &disposition, sizeof(disposition)) != 0;
        }
    }
    return ::CloseHandle(entry) && removed;
}
#endif

files::path lexical_path(const scpp::string& path) {
    return files::path(path.data(), path.data() + path.size());
}
}

namespace scpp::fs {
bool_t exists(const string& path) { return files::exists(status_of(path, true)); }
bool_t is_file(const string& path) { return files::is_regular_file(status_of(path, true)); }
bool_t is_dir(const string& path) { return files::is_directory(status_of(path, true)); }
bool_t is_link(const string& path) { return files::is_symlink(status_of(path, false)); }
bool_t is_windows() { return files::path::preferred_separator == '\\'; }

string basename(const string& path) { return owned_string(lexical_path(path).filename().string()); }
string dirname(const string& path) { return owned_string(lexical_path(path).parent_path().string()); }

bool_t rename(const string& source, const string& destination) {
    const auto* from = c_path(source);
    const auto* to = c_path(destination);
    if (from == nullptr || to == nullptr) return false;

    std::error_code error;
    std::filesystem::rename(from, to, error);
    return !error;
}

bool_t remove(const string& path) {
    const auto* filename = c_path(path);
    if (filename == nullptr) return false;

    std::error_code error;
    return std::filesystem::remove(filename, error) && !error;
}

bool_t mkdir(const string& path) {
    const auto* name = c_path(path);
    std::error_code error;
    return name && files::create_directory(name, error);
}

bool_t rmdir(const string& path) {
    const auto* name = c_path(path);
#ifdef _WIN32
    return remove_windows_entry(name, true);
#else
    return name && ::rmdir(name) == 0;
#endif
}

bool_t copy(const string& source, const string& destination) {
    const auto* from = c_path(source);
    const auto* to = c_path(destination);
    std::error_code error;
    return from && to && files::copy_file(from, to, files::copy_options::overwrite_existing, error);
}

bool_t touch(const string& path) {
    const auto* name = c_path(path);
    if (!name) return false;
    std::error_code error;
    files::last_write_time(name, files::file_time_type::clock::now(), error);
    if (!error) return true;
    if (error != std::errc::no_such_file_or_directory) return false;
    auto* file = std::fopen(name, "ab");
    return file && std::fclose(file) == 0;
}

} // namespace scpp::fs

namespace scpp::php {
bool_t unlink(const string& path) {
    const auto* name = c_path(path);
#ifdef _WIN32
    return remove_windows_entry(name, false);
#else
    return name && ::unlink(name) == 0;
#endif
}
}
