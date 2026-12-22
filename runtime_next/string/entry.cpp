#include "boot.hpp"
#include <scpp/entry.hpp>
#include <cstdio>
#include <new>

// Terminal boundary for the isolated SDK. No string construction on a failure path.
int scpp::run_entry_with_exceptions(int (*entry)(), int, char**) {
    try { return entry(); }
    catch (const scpp_boot::failure& error) {
        std::fwrite(error.message, 1, error.length, stderr);
    } catch (const std::bad_alloc&) {
        std::fputs("allocation failed", stderr);
    }
    return 1;
}
