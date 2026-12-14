#pragma once

#include <scpp/string.hpp>

namespace App {
double host_parse_decimal_(scpp::string spelling);
scpp::string host_cpp_binary64_(double value);
scpp::string host_decimal_literal_(scpp::string spelling);
scpp::string host_sha256_bytes_(scpp::string bytes);
scpp::string host_sha256_file_(scpp::string path);
scpp::string host_self_();
scpp::string host_abspath_(scpp::string path);
scpp::string host_stat_tuple_(scpp::string path);
scpp::string host_include_tree_(scpp::string path);
scpp::string host_probe_command_(scpp::string args, bool want_stderr);
scpp::string host_probe_words_(scpp::string text);
bool host_executable_(scpp::string path);
scpp::string host_shell_quote_(scpp::string argument);
void host_client_directory_();
void host_directory_();
void host_listen_();
scpp::string host_request_();
void host_reply_(scpp::string response);
void host_close_();
scpp::int64 host_pid_();
scpp::string host_exchange_(scpp::string app, scpp::string command);
}
