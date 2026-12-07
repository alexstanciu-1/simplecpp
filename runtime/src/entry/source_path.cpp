// This object is linked only by programs that read PHP source locations.
#include <scpp/string.hpp>
#include "../output/string_frame.hpp"
#include <filesystem>
#include <new>
#include <system_error>

namespace scpp::php {
namespace {
struct executable_location {
    std::error_code error;
    std::filesystem::path directory = std::filesystem::read_symlink("/proc/self/exe", error).parent_path();
};

// The startup snapshot follows the running Linux executable, including through symlink launches.
const executable_location location;
}

string source_path(const char* suffix)
{
    if (location.error) throw std::system_error(location.error, "Cannot locate running executable");
    auto path = (location.directory / suffix).lexically_normal();
    if (path.has_relative_path() && !path.has_filename()) path = path.parent_path();
    const auto& bytes = path.native();
    return string{bytes.data(), static_cast<int64>(bytes.size())};
}
}

// Standalone IR uses the executable directory. Project links supply the displacement
// to the source root in a separate object shared by all source-location reads.
extern "C" const char scpp_llvm_source_root[] __attribute__((weak));
static scpp::string executable_source_path(const char* path) {
    std::filesystem::path suffix(scpp_llvm_source_root ? scpp_llvm_source_root : ".");
    suffix /= path;
    return scpp::php::source_path(suffix.c_str());
}

extern "C" void* scpp_llvm_source_path(llvm_string_frame* frame, const char* path) {
    return frame->own(executable_source_path(path));
}

extern "C" void fresh_source_path(void* destination, const char* path) {
    new (destination) scpp::string(executable_source_path(path));
}
