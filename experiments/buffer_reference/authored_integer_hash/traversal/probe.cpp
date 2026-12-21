#include "fixture.hpp"

#include <array>
#include <charconv>
#include <chrono>
#include <iostream>
#include <memory>
#include <stdexcept>
#include <string_view>

namespace {

using word = std::int64_t;
using owner = std::unique_ptr<fixture, decltype(&drop_fixture)>;

struct arm {
    std::string_view name;
    scan_fn scan;
    scan_fn digest;
};

constexpr std::array arms{
    arm{"handwritten", handwritten_scan, handwritten_digest},
    arm{"emitted_cpp", emitted_cpp_scan, emitted_cpp_digest},
    arm{"emitted_llvm", fn_ordered_scan, fn_ordered_digest},
};

holes pattern(std::string_view name) {
    if (name == "fresh") return holes::none;
    if (name == "alternating") return holes::alternating;
    if (name == "scattered") return holes::scattered;
    throw std::invalid_argument("unknown hole pattern");
}

word number(std::string_view text, word minimum, word maximum) {
    word result = 0;
    const auto [end, error] = std::from_chars(text.data(), text.data() + text.size(), result);
    if (error != std::errc{} || end != text.end() || result < minimum || result > maximum)
        throw std::invalid_argument("number outside supported range");
    return result;
}

void check_case(word size, holes distribution, bool mismatched = false) {
    const owner data(make_fixture(size, distribution, mismatched), drop_fixture);
    const auto view = scan_view(*data);
    for (const auto& implementation : arms) {
        if (implementation.scan(view.entries, view.live) != (mismatched ? -1 : view.checksum)
            || implementation.digest(view.entries, view.live) != (mismatched ? -1 : view.digest))
            throw std::runtime_error("traversal checksum or order mismatch");
    }
}

} // namespace

int main(int argc, char** argv) {
    try {
        if (argc == 2 && std::string_view(argv[1]) == "--check") {
            for (const auto size : {0, 1, 17, 64, 65, 4097}) {
                for (const auto distribution : {holes::none, holes::alternating, holes::scattered, holes::all})
                    check_case(size, distribution);
            }
            check_case(19, holes::scattered, true);
            std::cout << "Three traversal arms agree on checksums, order, empty tables and mismatched lengths\n";
            return 0;
        }
        if (argc == 4 && std::string_view(argv[1]) == "--live-count") {
            const auto size = number(argv[3], 1, 4194304);
            const owner data(make_fixture(size, pattern(argv[2])), drop_fixture);
            std::cout << scan_view(*data).live_count << '\n';
            return 0;
        }
        if (argc != 6 || std::string_view(argv[1]) != "int64") {
            throw std::invalid_argument("usage: probe --check | int64 ARM PATTERN SIZE ROUNDS");
        }
        const auto size = number(argv[4], 1, 4194304);
        const auto rounds = number(argv[5], 1, 100000000);
        const owner data(make_fixture(size, pattern(argv[3])), drop_fixture);
        const auto view = scan_view(*data);
        for (const auto& implementation : arms) {
            if (implementation.name != argv[2]) continue;
            if (implementation.scan(view.entries, view.live) != view.checksum)
                throw std::runtime_error("warmup checksum mismatch");
            std::uint64_t sum = 0;
            const auto start = std::chrono::steady_clock::now();
            for (word i = 0; i < rounds; ++i) {
                sum += static_cast<std::uint64_t>(implementation.scan(view.entries, view.live));
            }
            const auto elapsed = std::chrono::steady_clock::now() - start;
            if (sum != static_cast<std::uint64_t>(view.checksum) * static_cast<std::uint64_t>(rounds))
                throw std::runtime_error("timed checksum mismatch");
            std::cout << std::chrono::duration_cast<std::chrono::nanoseconds>(elapsed).count() << '\n';
            return 0;
        }
        throw std::invalid_argument("unknown implementation");
    } catch (const std::exception& error) {
        std::cerr << error.what() << '\n';
        return 1;
    }
}
