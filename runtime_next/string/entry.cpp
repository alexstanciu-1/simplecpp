#include "boot.hpp"
#include <scpp/entry.hpp>
#include <scpp/string.hpp>
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
#include <scpp/exception.hpp>
#endif
#include <cstdio>
#include <new>
#include <stdexcept>

// Terminal boundary for the isolated SDK. No string construction on a failure path.
int scpp::run_entry_with_exceptions(int (*entry)()) {
    try { return entry(); }
    catch (const scpp_boot::failure& error) {
        std::fwrite(error.message, 1, error.length, stderr);
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
    } catch (const scpp::exception& error) {
        const auto& message = error.view->message();
        std::fwrite(message.data(), 1, static_cast<std::size_t>(message.size()), stderr);
#endif
    } catch (const std::bad_alloc&) {
        std::fputs("allocation failed", stderr);
    } catch (const std::exception& error) {
        // Published providers can report checked access through std::runtime_error.
        std::fputs(error.what(), stderr);
    }
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
    // Published program entry uses the same diagnostic line boundary as the native runtime.
    std::fputc('\n', stderr);
#endif
    return 1;
}
