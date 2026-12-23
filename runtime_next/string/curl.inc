#include "string_list.hpp"

extern "C" void scpp_curl_set_headers(void* output, const void* handle, scpp::int64 option, const void* list) {
    *static_cast<scpp::result_bool_t*>(output) = scpp::curl::apply_headers(
        *static_cast<const scpp::curl_handle*>(handle), option, scpp::sdk_detail::string_list(list));
}

extern "C" void scpp_curl_php_set_headers(void* output, const void* handle, scpp::int64 option, const void* list) {
    *static_cast<scpp::int64*>(output) = scpp::curl::apply_headers(
        *static_cast<const scpp::curl_handle*>(handle), option, scpp::sdk_detail::string_list(list)).has_value();
}
