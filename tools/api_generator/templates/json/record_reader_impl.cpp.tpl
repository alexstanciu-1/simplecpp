class record_reader final : public projection_decoder {
    detail::json::pull_reader& cursor;
    static string copy_string(std::string_view bytes) {
        return string{bytes.data(), detail::checked_integer_cast<@count@>(bytes.size())};
    }
    static string take_string(std::string&& bytes) {
        if (bytes.size() <= string::inline_capacity) return copy_string(bytes);
        return detail::own_string(std::move(bytes));
    }
public:
    explicit record_reader(detail::json::pull_reader& source) : cursor(source) {}
    bool take_null() override {
        if (cursor.kind() != "null") return false;
        cursor.read_null();
        return true;
    }
    void skip_value() override { cursor.skip_value(); }
    std::uint64_t read_unsigned() override { return cursor.read_unsigned(); }
    double read_floating() override { return cursor.read_floating(); }
    void begin_object() override { cursor.begin_object(); }
    bool next_field() override {
        if (cursor.next_property()) return true;
        if (cursor.at_root()) cursor.finish_document();
        return false;
    }
    int next_record_field(field_lookup lookup, std::span<std::uint64_t> seen) override {
        return advance_field(lookup, seen);
    }
    template<class Lookup>
    int advance_field(Lookup lookup, std::span<std::uint64_t> seen) {
        int field = unknown_field;
        const bool more = cursor.next_record_property([&](std::string_view key) {
            field = lookup(key);
            if (field == unknown_field) return true; // The generated decoder rejects it after the colon.
            const auto word = static_cast<std::size_t>(field) / 64;
            if (word >= seen.size()) throw std::logic_error("record field outside duplicate mask");
            const auto bit = std::uint64_t{1} << (field % 64);
            const bool fresh = (seen[word] & bit) == 0;
            seen[word] |= bit;
            return fresh;
        });
        if (more) return field;
        if (cursor.at_root()) cursor.finish_document();
        return end_fields;
    }
    std::string_view field_name() override { return cursor.property_view(); }
    void begin_array() override { cursor.begin_array(); }
    bool next_element() override { return cursor.next_element(); }
    void reject(const char* message) override { cursor.reject(message); }
@definitions@};
int next_indexed_field(Decoder& d, const void* context, int (*lookup)(const void*, std::string_view),
                       std::span<std::uint64_t> seen) {
    // Both synchronous document entries below construct this concrete reader.
    return static_cast<record_reader&>(d).advance_field(
        [&](std::string_view name) { return lookup(context, name); }, seen);
}
template<class Consume, class MakeCursor>
static exception consume_record(void* out, Consume consume, MakeCursor make_cursor) {
    try {
        auto cursor = make_cursor();
        record_reader reader{cursor};
        consume(out, reader);
        return {};
    } catch (const detail::json::read_error& error) {
        const std::string_view message{error.what()};
        return exception{string{message.data(), detail::checked_integer_cast<@count@>(message.size())}};
    }
}
exception read_record(const string& text, void* out, void (*consume)(void*, Decoder&)) {
    return consume_record(out, consume, [&] {
        return detail::json::pull_reader{std::string(text.data(), text.size()), "", 128};
    });
}
exception read_leaf_record(const string& text, void* out, void (*consume)(void*, Decoder&)) {
    return consume_record(out, consume, [&] {
        return detail::json::pull_reader{detail::json::pull_reader::borrow_input{},
            std::string_view(text.data(), static_cast<std::size_t>(text.size())), "", 128};
    });
}
exception read_projected_record(const string& text, void* out, void (*consume)(void*, projection_decoder&)) {
    // Generated projections build only owned values; they never invoke user constructors.
    return consume_record(out, consume, [&] {
        return detail::json::pull_reader{detail::json::pull_reader::borrow_input{},
            std::string_view(text.data(), static_cast<std::size_t>(text.size())), "", 128};
    });
}
