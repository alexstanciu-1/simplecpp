namespace scpp::detail {
cli_context invocation{};
}
namespace scpp {
int run_entry_with_exceptions(int (*entry)(), int argc, char** argv) {
    detail::invocation = {argc, argv};
    return run_entry_with_exceptions(entry);
}
}

extern "C" int scpp_llvm_run_entry_args(int (*entry)(), int argc, char** argv) {
    return scpp::run_entry_with_exceptions(entry, argc, argv);
}
