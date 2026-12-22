#include "boot.hpp"
#include <scpp/entry.hpp>
#include <scpp/string.hpp>
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
#include <scpp/exception.hpp>
#endif
#include <cstdio>
#include <new>
#include <stdexcept>

namespace scpp_boot {
int argument_count = 0;
char** argument_values = nullptr;
}

// Terminal boundary for the isolated SDK. No string construction on a failure path.
int scpp::run_entry_with_exceptions(int (*entry)(), int argc, char** argv) {
    scpp_boot::argument_count = argc;
    scpp_boot::argument_values = argv;
    try { return entry(); }
    catch (const scpp_boot::failure& error) {
        std::fwrite(error.message, 1, error.length, stderr);
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
    } catch (const scpp::exception& error) {
        const auto& message = error.view->message();
        std::fwrite(message.data(), 1, static_cast<std::size_t>(message.size()), stderr);
#endif
    } catch (const std::logic_error& error) {
        std::fputs(error.what(), stderr);
    } catch (const std::bad_alloc&) {
        std::fputs("allocation failed", stderr);
    }
    return 1;
}
