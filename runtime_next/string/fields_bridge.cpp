#include <scpp/value_error.hpp>
#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"

namespace {
using text = scpp::string;
using owner = scpp_ir::buffer_owner<text>;
using header = scpp_ir::buffer_header;
const text& read_text(const void* p) { return *static_cast<const text*>(p); }

#ifdef SCPP_FIELDS_LLVM
extern "C" void fn_split_fields(header*, const text*, const text*, int64_t, int64_t);
extern "C" void fn_csv_fields(header*, const text*, const text*, const text*, const text*);
template<class F, class... Args>
void deliver(void* out, F fn, const Args&... args) {
    owner staged;
    auto abi = [](const auto& value) {
        if constexpr (std::is_same_v<std::decay_t<decltype(value)>, text>) return &value;
        else return value;
    };
    fn(&staged, abi(args)...);
    scpp_ir::buffer_replace(owner::layout, *static_cast<header*>(out), staged);
}
#else
using scpp_scalar::fn_split_fields;
using scpp_scalar::fn_csv_fields;
template<class Record, class... Params, class... Args>
void deliver(void* out, void (*fn)(Record&, Params...), const Args&... args) {
    static_assert(sizeof(Record) == sizeof(header) && alignof(Record) == alignof(header));
    Record staged{};
    fn(staged, args...);
    scpp_ir::buffer_replace(owner::layout, *static_cast<header*>(out), staged.f_items);
}
#endif

void split(void* out, const void* input, const void* separator, int64_t limit, bool remainder) {
    if (!read_text(separator).size()) throw scpp::ValueError("Split requires a nonempty separator");
    if (!remainder && limit < 0) throw scpp::ValueError("Split limit must be nonnegative");
    deliver(out, fn_split_fields, read_text(input), read_text(separator),
        remainder && !limit ? int64_t{1} : limit, int64_t{remainder});
}
}

extern "C" void scpp_split_php(void* out, const void* sep, const void* input, int64_t limit) {
    split(out, input, sep, limit, true);
}
extern "C" void scpp_split_cpp(void* out, const void* input, const void* sep, int64_t limit) {
    split(out, input, sep, limit, false);
}
extern "C" void scpp_split_js(void* out, const void* input, const void* sep, int64_t limit) {
    split(out, input, sep, limit, false);
}
extern "C" void scpp_csv(void* out, const void* input, const void* sep, const void* enc, const void* esc) {
    if (sep && read_text(sep).size() != 1) throw scpp::ValueError("CSV separator must be one byte");
    if (enc && read_text(enc).size() != 1) throw scpp::ValueError("CSV enclosure must be one byte");
    if (esc && read_text(esc).size() > 1) throw scpp::ValueError("CSV escape must be empty or one byte");
    static const text comma(",", 1), quote("\"", 1), slash("\\", 1);
    deliver(out, fn_csv_fields, read_text(input), sep ? read_text(sep) : comma,
        enc ? read_text(enc) : quote, esc ? read_text(esc) : slash);
}
