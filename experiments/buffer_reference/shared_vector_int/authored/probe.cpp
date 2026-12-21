#include <charconv>
#include <chrono>
#include <climits>
#include <cstdint>
#include <iostream>
#include <limits>
#include <stdexcept>
#include <string_view>
#include <vector>

namespace scpp_scalar {
std::int64_t fn_authored_check();
std::int64_t fn_authored_reserved(std::int64_t, std::int64_t);
std::int64_t fn_authored_growing(std::int64_t, std::int64_t);
std::int64_t fn_authored_indexed(std::int64_t, std::int64_t);
}

extern "C" std::int64_t fn_authored_check();
extern "C" std::int64_t fn_authored_reserved(std::int64_t, std::int64_t);
extern "C" std::int64_t fn_authored_growing(std::int64_t, std::int64_t);
extern "C" std::int64_t fn_authored_indexed(std::int64_t, std::int64_t);
extern "C" void fill_std(std::vector<long long>*, std::int64_t);

namespace {

static_assert(sizeof(long long) * CHAR_BIT == 64);
using kernel = std::int64_t (*)(std::int64_t, std::int64_t);

std::int64_t std_reserved(std::int64_t count, std::int64_t rounds) {
    std::vector<long long> values;
    values.reserve(count);
    std::int64_t sum = 0;
    for (std::int64_t round = 0; round < rounds; ++round) {
        values.clear();
        fill_std(&values, count);
        sum += values.at(count - 1);
    }
    return sum;
}

std::int64_t std_growing(std::int64_t count, std::int64_t rounds) {
    std::int64_t sum = 0;
    for (std::int64_t round = 0; round < rounds; ++round) {
        std::vector<long long> values;
        fill_std(&values, count);
        sum += values.at(count - 1);
    }
    return sum;
}

std::int64_t std_indexed(std::int64_t count, std::int64_t rounds) {
    std::vector<long long> values;
    values.reserve(count);
    fill_std(&values, count);
    const auto size = values.size();
    std::int64_t sum = 0;
    for (std::int64_t round = 0; round < rounds; ++round) {
        asm volatile("" : : "r"(values.data()) : "memory");
        for (std::size_t i = 0; i < size; ++i) {
            sum += values.at(i);
        }
    }
    return sum;
}

struct arm {
    kernel reserved;
    kernel growing;
    kernel indexed;
};

arm select(std::string_view name) {
    if (name == "authored_cpp") {
        return {scpp_scalar::fn_authored_reserved, scpp_scalar::fn_authored_growing,
                scpp_scalar::fn_authored_indexed};
    }
    if (name == "authored_llvm") {
        return {fn_authored_reserved, fn_authored_growing, fn_authored_indexed};
    }
    if (name == "std") {
        return {std_reserved, std_growing, std_indexed};
    }
    throw std::invalid_argument("unknown implementation");
}

std::int64_t positive_count(std::string_view text) {
    std::uint32_t value = 0;
    const auto [end, error] = std::from_chars(text.data(), text.data() + text.size(), value);
    if (error != std::errc{} || end != text.data() + text.size() || value == 0) {
        throw std::invalid_argument("expected a positive 32-bit count");
    }
    return value;
}

void check() {
    const auto cpp_status = scpp_scalar::fn_authored_check();
    const auto llvm_status = fn_authored_check();
    if (cpp_status || llvm_status) {
        std::cerr << "source checks returned cpp=" << cpp_status << ", llvm=" << llvm_status << '\n';
        throw std::runtime_error("authored vector verification failed");
    }
    for (const auto name : {"authored_cpp", "authored_llvm", "std"}) {
        const auto candidate = select(name);
        if (candidate.reserved(33, 2) != 64 || candidate.growing(33, 2) != 64
            || candidate.indexed(33, 2) != 1056) {
            throw std::runtime_error("benchmark checksum mismatch");
        }
    }
    std::cout << "C++ and LLVM source checks and all three benchmark checksums passed\n";
}

} // namespace

int main(int argc, char** argv) {
    try {
        if (argc == 2 && std::string_view(argv[1]) == "--check") {
            check();
            return 0;
        }
        if (argc != 6 || std::string_view(argv[1]) != "long_long") {
            throw std::invalid_argument("usage: probe --check | long_long ARM WORKLOAD SIZE ROUNDS");
        }
        const auto candidate = select(argv[2]);
        const std::string_view workload = argv[3];
        const auto count = positive_count(argv[4]);
        const auto rounds = positive_count(argv[5]);
        auto per_round = count - 1;
        kernel operation;
        if (workload == "append_reserved") {
            operation = candidate.reserved;
        } else if (workload == "append_grow") {
            operation = candidate.growing;
        } else if (workload == "scan_indexed_checked") {
            operation = candidate.indexed;
            per_round = static_cast<std::uint64_t>(count) * (count - 1) / 2;
        } else {
            throw std::invalid_argument("unknown workload");
        }
        if (per_round > std::numeric_limits<std::int64_t>::max() / rounds) {
            throw std::invalid_argument("checksum would overflow");
        }
        static_cast<void>(operation(count, 1));
        const auto start = std::chrono::steady_clock::now();
        const auto checksum = operation(count, rounds);
        const auto elapsed = std::chrono::steady_clock::now() - start;
        if (checksum != per_round * rounds) {
            throw std::runtime_error("timed checksum mismatch");
        }
        std::cout << std::chrono::duration_cast<std::chrono::nanoseconds>(elapsed).count() << '\n';
    } catch (const std::exception& error) {
        std::cerr << error.what() << '\n';
        return 1;
    }
}
