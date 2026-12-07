#include <scpp/cli/argument_count.hpp>
#include <scpp/entry.hpp>

SCPP_REQUIRE_ENTRY_TARGET(31);
extern "C" int scpp_scalar_entry();
extern "C" int64_t scpp_scalar_argc() { return scpp::cli::argument_count(); }
extern "C" int scpp_scalar_exit(int64_t value) { return scpp::entry_exit_checked(value); }

int main(int argc, char** argv) {
    return scpp::run_entry_with_exceptions(scpp_scalar_entry, argc, argv);
}
