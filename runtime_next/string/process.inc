#include "string_list.hpp"

extern "C" void scpp_process_start(void* out, const void* exe, const void* list, const void* input,
    scpp::int64 timeout, const void* cwd) {
    *static_cast<scpp::result_process_handle*>(out) = scpp::process::launch(
        *static_cast<const scpp::string*>(exe), scpp::sdk_detail::string_list(list),
        *static_cast<const scpp::string*>(input), timeout, cwd ? *static_cast<const scpp::string*>(cwd) : scpp::string{},
        scpp::process::launch_mode::captured);
}

extern "C" void scpp_channel_open(void* out, const void* exe, const void* list, const void* cwd) {
    *static_cast<scpp::process_channel*>(out) = scpp::process::open_with_arguments(
        *static_cast<const scpp::string*>(exe), scpp::sdk_detail::string_list(list),
        cwd ? *static_cast<const scpp::string*>(cwd) : scpp::string{});
}
