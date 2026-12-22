#include "process_provider.hpp"
#include "operations.inc"
#include "fragment_client.hpp"
#include "channel.hpp"
#include "process_values.hpp"

namespace scpp::process {
result_process_handle start(const string &executable, const vector_string &args, const string &input, int64 timeout_ms, const string &cwd) {
	return launch(executable, args, input, timeout_ms, cwd, launch_mode::captured);
}

result_process_handle start(const string& executable, const vector_string& args, const string& input, int64 timeout_ms) {
	return start(executable, args, input, timeout_ms, string{});
}

process_channel channel_open(const string& executable, const vector_string& args, const string& cwd) {
    return open_with_arguments(executable, args, cwd);
}
}
