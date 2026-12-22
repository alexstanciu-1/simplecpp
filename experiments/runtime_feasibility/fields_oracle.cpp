// Seeded binary differential. Emit length-prefixed fields, including empty ones.
#include <cstdint>
#include <cstdio>
#include <random>
#include <string>
#ifdef PRODUCTION
#include <scpp/php/string_vectors.hpp>
#else
#include <scpp/string.hpp>
#include <scpp/detail/buffer_boot.hpp>
#include "compact_buffer.hpp"
extern "C" void scpp_csv(void*, const void*, const void*, const void*, const void*);
extern "C" void scpp_split_php(void*, const void*, const void*, int64_t);
#endif

static void number(uint64_t n) { std::fwrite(&n, sizeof(n), 1, stdout); }
static void field(const scpp::string& value) {
    number(value.size());
    std::fwrite(value.data(), 1, value.size(), stdout);
}

int main() {
    std::mt19937 rng(4501);
    constexpr char alphabet[] = "aaab,;\\\\\"\"'' \t\r\n\0\xff";
    auto sample = [&](unsigned count) {
        std::string text;
        while (count--) text.push_back(alphabet[rng() % (sizeof(alphabet)-1)]);
        return scpp::string(text.data(), text.size());
    };
    for (unsigned i = 0; i < 25000; ++i) {
        const auto text = sample(rng() % 128);
        const auto sep = i%2 ? sample(1) : scpp::string(",", 1);
        const auto quote = i%3 ? sample(1) : scpp::string("\"", 1);
        const auto escape = i%4 ? sample(rng()%2) : scpp::string("\\", 1);
        const auto delim = sample(1 + rng()%4);
        const int64_t limit = static_cast<int64_t>(rng()%11) - 5;
#ifdef PRODUCTION
        auto emit = [](const auto& items) {
            number(items.size());
            for (int64_t j=0; j<items.size(); ++j) field(items.at(j));
        };
        emit(scpp::php::str_getcsv(text, sep, quote, escape));
        emit(scpp::php::explode(delim, text, limit));
#else
        auto emit = [](const auto& items) {
            number(items.live);
            for (unsigned j=0; j<items.live; ++j)
                field(*reinterpret_cast<const scpp::string*>(items.data + items.layout.width*j));
        };
        scpp_ir::buffer_owner<scpp::string> items;
        scpp_csv(&items, &text, &sep, &quote, &escape);
        emit(items);
        scpp_split_php(&items, &delim, &text, limit);
        emit(items);
#endif
    }
    return std::ferror(stdout) != 0;
}
