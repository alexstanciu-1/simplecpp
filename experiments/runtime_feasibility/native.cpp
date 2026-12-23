// Build twice, with PRODUCTION selecting the distributed runtime helpers.
// Both arms use the production 24-byte string owner. The handwritten arm
// uses contiguous vector storage and an unordered frequency table. Its hash
// timings include a different table algorithm and no ordering guarantee.
#include <scpp/string.hpp>
#include <stdexcept>
#include <string_view>

#ifdef PRODUCTION
#include <scpp/conversions.hpp>
#include <scpp/hashes.hpp>
#include <scpp/php/string_vectors.hpp>
#else
#include <algorithm>
#include <limits>
#include <string>
#include <unordered_map>
#include <vector>
#endif

namespace {
#ifdef MATCHED_SDK
using int64 = int64_t;
#else
using scpp::int64;
#endif
using scpp::string;

int64 field_score(const string& field) {
    const auto length = field.size();
    return 1 + length + (length ? static_cast<unsigned char>(field.data()[0]) : 0);
}

#ifdef PRODUCTION
int64 score(scpp::vector_string fields) {
    int64 total = 0;
    const auto count = fields.size();
    for (int64 i = 0; i < count; ++i) total += field_score(fields.iteration_reference(i));
    return total;
}

int64 join(const string& input) {
    scpp::vector_string fields;
    for (int i = 0; i < 16; ++i) fields.append(input);
    const auto result = scpp::php::implode(string{","}, fields);
    return result.size() + static_cast<unsigned char>(result.data()[result.size() - 1]);
}

int64 frequency(std::string_view input) {
    scpp::hash_int64_int64 counts;
    for (unsigned char byte : input) {
        const int64 key = byte;
        const auto old = counts.lookup_entry(key);
        counts.set(key, old.found ? old.value + 1 : 1);
    }
    int64 position = 0, count = 0, total = 0;
    const auto limit = counts.iteration_limit();
    while (counts.iteration_next(position, limit, count)) total += count * count;
    return total;
}
#else
// The CSV corpus contains ordinary fields and quoted fields with doubled
// quotes, without backslash escapes or line endings. Preserve empty fields.
template<bool csv>
int64 split(std::string_view input) {
    std::vector<string> fields;
    auto deliver = [&](const char* data, int64 length) {
#ifdef STAGED
        fields.push_back(string(data, length));
#else
        fields.emplace_back(data, length);
#endif
    };
    for (;;) {
        if (csv && input.starts_with('"')) {
            input.remove_prefix(1);
            std::string field;
            while (!input.empty()) {
                const char ch = input.front();
                input.remove_prefix(1);
                if (ch == '"') {
                    if (!input.starts_with('"')) break;
                    input.remove_prefix(1);
                }
                field.push_back(ch);
            }
            const auto end = input.find(',');
            field.append(input.substr(0, end));
            deliver(field.data(), static_cast<int64>(field.size()));
            if (end == input.npos) break;
            input.remove_prefix(end + 1);
        } else {
            const auto end = input.find(',');
            const auto field = input.substr(0, end);
            deliver(field.data(), static_cast<int64>(field.size()));
            if (end == input.npos) break;
            input.remove_prefix(end + 1);
        }
    }
    int64 total = 0;
    for (const auto& field : fields) total += field_score(field);
    return total;
}

#ifndef MATCHED_SDK
int64 join(const string& input) {
    std::vector<string> fields;
    for (int i = 0; i < 16; ++i) fields.push_back(input);
    const string comma{","};
    string result;
    for (std::size_t i = 0; i < fields.size(); ++i) {
        if (i) result.append(comma);
        result.append(fields[i]);
    }
    return result.size() + static_cast<unsigned char>(result.data()[result.size() - 1]);
}

int64 decimal(std::string_view input) {
    if (input.empty()) throw std::invalid_argument("empty integer");
    int64 value = 0;
    for (unsigned char ch : input) {
        const int digit = ch - '0';
        if (digit < 0 || digit > 9) throw std::invalid_argument("invalid digit");
        if (value > (std::numeric_limits<int64>::max() - digit) / 10)
            throw std::out_of_range("integer overflow");
        value = value * 10 + digit;
    }
    return value;
}

int64 frequency(std::string_view input) {
    std::unordered_map<int64, int64> counts;
    for (unsigned char byte : input) ++counts[byte];
    int64 total = 0;
    for (const auto& entry : counts) total += entry.second * entry.second;
    return total;
}
#endif
#endif

std::string_view bytes(const string& input) {
    return {input.data(), static_cast<std::size_t>(input.size())};
}
} // namespace

long long workload(int kind, const scpp::string& input) {
    switch (kind) {
#ifdef PRODUCTION
        case 1: return scpp::str::count_matches(input, scpp::string{","});
        case 2: return score(scpp::php::explode(scpp::string{","}, input));
        case 4: return score(scpp::php::str_getcsv(input));
        case 5: return scpp::checked_string_to_int64(input);
#else
        case 1: {
            const auto text = bytes(input);
            return std::count(text.begin(), text.end(), ',');
        }
        case 2: return split<false>(bytes(input));
        case 4: return split<true>(bytes(input));
#ifndef MATCHED_SDK
        case 5: return decimal(bytes(input));
#endif
#endif
#ifndef MATCHED_SDK
        case 3: return join(input);
        case 6: return frequency(bytes(input));
        case 7: return scpp::str::byte_length(input);
#endif
        default: throw std::invalid_argument("unknown benchmark");
    }
}
