#include "../../native/file_once.hpp"
#include <scpp/cli/argument_count.hpp>
#include <scpp/entry.hpp>
#include <stdexcept>

SCPP_REQUIRE_ENTRY_TARGET(31);
extern "C" int scpp_scalar_entry();
extern "C" int64_t scpp_scalar_argc() { return scpp::cli::argument_count(); }
extern "C" int scpp_scalar_exit(int64_t value) { return scpp::entry_exit_checked(value); }

int main(int argc, char** argv) {
    return scpp::run_entry_with_exceptions(scpp_scalar_entry, argc, argv);
}


extern "C" void scpp_file_enter(unsigned char*& prior, unsigned char* states) noexcept { scpp_ir::file_enter(prior, states); }
extern "C" void scpp_file_leave(unsigned char*& prior) noexcept { scpp_ir::file_leave(prior); }
extern "C" std::int64_t scpp_file_try(unsigned char*& attempt, std::int64_t index) { return scpp_ir::file_try(attempt, index); }
extern "C" void scpp_file_finish(unsigned char*& attempt) noexcept { scpp_ir::file_finish(attempt); }
extern "C" void scpp_file_retry(unsigned char*& attempt) noexcept { scpp_ir::file_retry(attempt); }

extern "C" void scpp_union_require(std::int64_t active, std::int64_t expected) {
    if (active != expected) throw std::domain_error("inactive_union_member");
}
