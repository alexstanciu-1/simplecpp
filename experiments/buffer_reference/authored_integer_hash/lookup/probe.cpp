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
using owner = std::unique_ptr<lookup_fixture, decltype(&drop_lookup_fixture)>;

struct arm {
    std::string_view name;
    lookup_fn lookup;
};

constexpr std::array arms{
    arm{"handwritten", handwritten_lookup},
    arm{"emitted_cpp", emitted_cpp_lookup},
    arm{"emitted_llvm", fn_ordered_lookup},
    arm{"ordered_swiss", ordered_swiss_lookup},
};

word number(std::string_view text, word maximum) {
    word result = 0;
    const auto [end, error] = std::from_chars(text.data(), text.data() + text.size(), result);
    if (error != std::errc{} || end != text.end() || result < 1 || result > maximum)
        throw std::invalid_argument("number outside supported range");
    return result;
}

void check_case(word size, bool misses) {
    const owner data(make_lookup_fixture(size, misses, false), drop_lookup_fixture);
    const owner swiss(make_lookup_fixture(size, misses, true), drop_lookup_fixture);
    for (const auto& implementation : arms) {
        const auto view = lookup_view(implementation.lookup == ordered_swiss_lookup ? *swiss : *data);
        if (implementation.lookup(view.table, view.buckets, view.entries, view.queries) != view.checksum)
            throw std::runtime_error("lookup checksum mismatch");
    }
}

} // namespace

int main(int argc, char** argv) {
    try {
        if (argc == 2 && std::string_view(argv[1]) == "--check") {
            for (const auto size : {0, 1, 13, 14, 17, 27, 28, 65, 4097}) {
                check_case(size, false);
                check_case(size, true);
            }
            check_ordered_lookup();
            std::cout << "Four lookup arms agree on hits and misses. Matched probes pass wraparound, collision and tombstone checks.\n";
            return 0;
        }
        if (argc != 6 || std::string_view(argv[1]) != "int64") {
            throw std::invalid_argument("usage: probe --check | int64 ARM hits|misses SIZE ROUNDS");
        }
        const std::string_view workload = argv[3];
        if (workload != "hits" && workload != "misses") throw std::invalid_argument("unknown lookup workload");
        const auto size = number(argv[4], 1048576);
        const auto rounds = number(argv[5], 100000000);
        for (const auto& implementation : arms) {
            if (implementation.name != argv[2]) continue;
            const auto lookup = implementation.lookup;
            const owner data(make_lookup_fixture(size, workload == "misses", lookup == ordered_swiss_lookup),
                drop_lookup_fixture);
            const auto view = lookup_view(*data);
            if (lookup(view.table, view.buckets, view.entries, view.queries) != view.checksum)
                throw std::runtime_error("warmup checksum mismatch");
            std::uint64_t sum = 0;
            const auto start = std::chrono::steady_clock::now();
            for (word i = 0; i < rounds; ++i) {
                sum += static_cast<std::uint64_t>(lookup(view.table, view.buckets, view.entries, view.queries));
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
