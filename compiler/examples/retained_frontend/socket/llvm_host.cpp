#include "frontend_host.hpp"
#include "../../../../runtime/src/output/string_frame.hpp"

extern "C" void* scpp_llvm_host_sha256_bytes(llvm_string_frame* frame, const scpp::string* bytes) {
    return frame->own(App::host_sha256_bytes_(*bytes));
}

extern "C" void* scpp_llvm_host_sha256_file(llvm_string_frame* frame, const scpp::string* path) {
    return frame->own(App::host_sha256_file_(*path));
}

extern "C" void* scpp_llvm_host_self(llvm_string_frame* frame) {
    return frame->own(App::host_self_());
}

extern "C" void* scpp_llvm_host_abspath(llvm_string_frame* frame, const scpp::string* path) {
    return frame->own(App::host_abspath_(*path));
}

extern "C" void* scpp_llvm_host_stat_tuple(llvm_string_frame* frame, const scpp::string* path) {
    return frame->own(App::host_stat_tuple_(*path));
}

extern "C" void* scpp_llvm_host_include_tree(llvm_string_frame* frame, const scpp::string* path) {
    return frame->own(App::host_include_tree_(*path));
}

extern "C" void* scpp_llvm_host_probe_command(llvm_string_frame* frame, const scpp::string* args, const bool* want_stderr) {
    return frame->own(App::host_probe_command_(*args, *want_stderr));
}

extern "C" void* scpp_llvm_host_probe_words(llvm_string_frame* frame, const scpp::string* text) {
    return frame->own(App::host_probe_words_(*text));
}

extern "C" void* scpp_llvm_host_executable(llvm_string_frame* frame, const scpp::string* path) {
    return frame->own(App::host_executable_(*path));
}

extern "C" void scpp_llvm_host_directory(llvm_string_frame*) {
    App::host_directory_();
}

extern "C" void scpp_llvm_host_listen(llvm_string_frame*) {
    App::host_listen_();
}

extern "C" void* scpp_llvm_host_request(llvm_string_frame* frame) {
    return frame->own(App::host_request_());
}

extern "C" void scpp_llvm_host_reply(llvm_string_frame*, const scpp::string* response) {
    App::host_reply_(*response);
}

extern "C" void scpp_llvm_host_close(llvm_string_frame*) {
    App::host_close_();
}

extern "C" void* scpp_llvm_host_pid(llvm_string_frame* frame) {
    return frame->own(App::host_pid_());
}

extern "C" void* scpp_llvm_host_exchange(llvm_string_frame* frame, const scpp::string* app, const scpp::string* command) {
    return frame->own(App::host_exchange_(*app, *command));
}
