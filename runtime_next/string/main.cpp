#include <scpp/entry.hpp>
SCPP_REQUIRE_ENTRY_TARGET(31);
extern "C" int scpp_scalar_entry();
int main(int argc, char** argv) {
    return scpp::run_entry_with_exceptions(scpp_scalar_entry, argc, argv);
}
