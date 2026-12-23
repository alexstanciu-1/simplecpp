#include <scpp/string.hpp>
#include <new>
#include <string>

namespace scpp::php { string source_path(const char*); }

extern "C" void scpp_resolve_source_path(void* destination, const char* root, const char* suffix) {
    std::string path{root};
    path += '/';
    path += suffix;
    ::new (destination) scpp::string(scpp::php::source_path(path.c_str()));
}
