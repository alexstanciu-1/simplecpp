// Table calls walk pattern-first. Single callbacks walk subject-first. Both
// execute the production capture and rewrite code against owned working text.
namespace scpp::regex {
namespace {
struct callback_values {
    std::vector<string>& items;
    bool empty() const noexcept { return items.empty(); }
};
struct callback_status {
    bool success;
    static callback_status from_false() { return {false}; }
};

template<class Result, class Rewrite>
Result rewrite_callback_rows(const callback_values& values, int64& total, int64* count, Rewrite rewrite_one) {
    for (auto& text : values.items) {
        if (!rewrite_one(text)) {
            if (count) *count = total;
            return Result::from_false();
        }
    }
    if (count) *count = total;
    return {true};
}

#include <regex/callbacks.inc>

using render_slot = void (*)(void*, void*, const void*);
struct callback_invoker {
    render_slot render;

    // The trampoline consumes any live row fields and constructs one string
    // only on success. A throwing trampoline leaves no result to destroy.
    string operator()(const void* slot, auto&& row) const {
        alignas(string) unsigned char storage[sizeof(string)];
        if constexpr (std::is_same_v<std::remove_cvref_t<decltype(row)>, mixed>) render(storage, &row, slot);
        else render(storage, &row.storage(), slot);
        auto* live = std::launder(reinterpret_cast<string*>(storage));
        static_assert(std::is_nothrow_move_constructible_v<string>);
        string result(std::move(*live));
        std::destroy_at(live);
        return result;
    }
};

struct callback_request {
    const void* patterns;
    int64 mode;
    const void* context;
    callback_invoker invoke;
    int64 row_kind;
    int64 expected;
    int64 limit;
    int64* count;
    int64 flags;

    template<int Flags, class Cell, class Patterns>
    callback_status typed(Patterns& rules, const void* slot, callback_values values, int64* changed) const {
        if (row_kind == 1) {
            return capture_callback<Flags, false, Cell, sdk_detail::staged_rows<Cell>, callback_status>(
                rules, slot, invoke, values, limit, changed);
        }
        return capture_callback<Flags, true, Cell, sdk_detail::staged_map<Cell, string>, callback_status>(
            rules, slot, invoke, values, limit, changed);
    }

    bool apply(auto& rules, const void* slot, callback_values values, int64* changed) const {
        if (row_kind == 0) return mixed_callback<callback_status>(rules, slot, invoke, values, limit, changed, flags).success;
        switch (expected) {
            case 0: return typed<0, string>(rules, slot, values, changed).success;
            case capture_offsets: return typed<capture_offsets, regex_offset_capture>(rules, slot, values, changed).success;
            case unmatched_as_null: return typed<unmatched_as_null, nullable_string>(rules, slot, values, changed).success;
            case capture_modifiers: return typed<capture_modifiers, regex_nullable_offset_capture>(rules, slot, values, changed).success;
            default: throw ValueError("capture flags do not match callback row");
        }
    }

    bool run(std::vector<string>& working) const {
        if (row_kind < 0 || row_kind > 2 || !invoke.render || !patterns) scpp_ir::buffer_failure(3);
        if (row_kind == 0 ? (mode == 2 && (flags & ~capture_modifiers)) : flags != expected)
            throw ValueError("capture flags do not match callback row");
        if (mode == 0) return apply(input_text(patterns), context, {working}, count);
        sdk_detail::string_list names(patterns);
        if (mode == 1) {
            auto rules = snapshot_callback_patterns(names);
            return apply(rules, context, {working}, count);
        }
        if (mode != 2 || !context) scpp_ir::buffer_failure(3);
        validate_limit(limit);
        // The compiler owns a stable snapshot of both buffers. Pass the
        // address of each pointer-sized callable slot without dereferencing it.
        const auto& callbacks = *static_cast<const scpp_ir::buffer_header*>(context);
        if (callbacks.live != names.size() || callbacks.live > callbacks.limit ||
            (callbacks.live && !callbacks.data)) scpp_ir::buffer_failure(1);
        int64 total = 0;
        for (uint32_t i = 0; i < callbacks.live; ++i) {
            int64 changed = 0;
            if (!apply(names.at(i), callbacks.data + sizeof(void*) * i, {working}, &changed)) return false;
            total += changed;
        }
        if (count) *count = total;
        return true;
    }
};

template<class Key>
void callback_map(void* present, void* k, void* v, void* h, void* b, const void* keys, const void* subject,
                  const callback_request& request) {
    const sdk_detail::list_view<Key> names(keys);
    const sdk_detail::string_list values(subject);
    if (names.size() != values.size()) scpp_ir::buffer_failure(1);
    // A callback can change the caller's map. Retain the original key order.
    std::vector<Key> order;
    std::vector<string> working;
    order.reserve(names.size());
    working.reserve(names.size());
    for (int64 i = 0; i < names.size(); ++i) {
        order.push_back(names.at(i));
        working.push_back(values.at(i));
    }
    const bool success = request.run(working);
    if (success) {
        sdk_detail::staged_map<string, Key> output;
        for (size_t i = 0; i < working.size(); ++i) output.put(order[i], working[i]);
        output.replace(k, v, h, b);
    }
    *static_cast<int64*>(present) = success;
}
}

extern "C" void scpp_callback_scalar(void* out,
    const void* patterns, int64 mode, const void* context, render_slot render, int64 kind, int64 expected,
    const void*, const void* subject, int64 limit, void* count, int64 flags) {
    callback_request request{patterns, mode, context, {render}, kind, expected, limit, static_cast<int64*>(count), flags};
    std::vector<string> working{input_text(subject)};
    *static_cast<result_or_false_string*>(out) = request.run(working)
        ? result_or_false_string{std::move(working.front())} : result_or_false_string::from_false();
}

extern "C" void scpp_callback_list(void* present, void* values, void*,
    const void* patterns, int64 mode, const void* context, render_slot render, int64 kind, int64 expected,
    const void*, const void* subject, int64 limit, void* count, int64 flags) {
    callback_request request{patterns, mode, context, {render}, kind, expected, limit, static_cast<int64*>(count), flags};
    const sdk_detail::string_list input(subject);
    std::vector<string> working;
    working.reserve(input.size());
    for (int64 i = 0; i < input.size(); ++i) working.push_back(input.at(i));
    const bool success = request.run(working);
    sdk_detail::string_rows output;
    if (success) {
        output.reserve(working.size());
        for (auto& value : working) output.append(std::move(value));
    }
    output.finish(present, values, success);
}

extern "C" void scpp_callback_word(void* present, void* k, void* v, void* h, void* b,
    const void* patterns, int64 mode, const void* context, render_slot render, int64 kind, int64 expected,
    const void* keys, const void* subject, int64 limit, void* count, int64 flags) {
    callback_map<int64>(present, k, v, h, b, keys, subject,
        {patterns, mode, context, {render}, kind, expected, limit, static_cast<int64*>(count), flags});
}

extern "C" void scpp_callback_text(void* present, void* k, void* v, void* h, void* b,
    const void* patterns, int64 mode, const void* context, render_slot render, int64 kind, int64 expected,
    const void* keys, const void* subject, int64 limit, void* count, int64 flags) {
    callback_map<string>(present, k, v, h, b, keys, subject,
        {patterns, mode, context, {render}, kind, expected, limit, static_cast<int64*>(count), flags});
}
}
