// Fixed predecoded fields isolate SDK construction, staging and destruction.
// Reserve outside timed construction. Allocate fresh owners on every pass.
#include <scpp/string.hpp>
#include <algorithm>
#include <chrono>
#include <cstdio>
#include <string>
#include <vector>

using Clock = std::chrono::steady_clock;
template<bool staged>
void trial(const char* label, const std::vector<std::string>& input) {
    std::vector<scpp::string> out;
    out.reserve(input.size());
    std::vector<double> build, drop;
    for (int i = 0; i < 1001; ++i) {
        const auto start = Clock::now();
        for (const auto& s : input) {
            if constexpr (staged) out.push_back(scpp::string(s.data(), s.size()));
            else out.emplace_back(s.data(), s.size());
        }
        const auto end = Clock::now();
        if (out.back().size() != static_cast<int64_t>(input.back().size())) std::abort();
        const auto release = Clock::now();
        out.clear();
        const auto done = Clock::now();
        build.push_back(std::chrono::duration<double, std::nano>(end - start).count());
        drop.push_back(std::chrono::duration<double, std::nano>(done - release).count());
    }
    std::sort(build.begin(), build.end());
    std::sort(drop.begin(), drop.end());
    std::printf("%s,%s,%.0f,%.0f\n", label, staged ? "staged" : "direct", build[500], drop[500]);
}

int main() {
    std::vector<std::string> split(128, std::string(31, 'x')), csv;
    split.emplace_back();
    for (int i = 0; i < 128; ++i) csv.insert(csv.end(), {"a","b,c","d\"e","","f"});
    trial<false>("split", split);
    trial<true>("split", split);
    trial<true>("csv", csv);
    trial<false>("csv", csv);
}
