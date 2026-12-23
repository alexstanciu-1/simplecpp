#include <scpp/json/decode_record.hpp>
#if __has_include(<scpp/json/pull_reader.hpp>)
#include <scpp/json/pull_reader.hpp>
#endif
#include "record_lookup.hpp"
#include <algorithm>
#include <cstddef>
#include <cstdint>
#include <memory>
#include <span>
#include <string_view>
#include <utility>

namespace {
using cursor = scpp::Decoder;
using read_value = void (*)(cursor*, void*);
using release_value = void (*)(void*) noexcept;
using append_value = void (*)(void*, void*, std::uint64_t);
using make_owner = void* (*)(void*);

// Private synchronous input plan. Offsets and all callbacks belong to the IR unit.
struct input_field {
    const char* key;
    std::uint64_t offset;
    const char* missing;
    read_value read;
    read_value initialize;
    release_value release;
};
static_assert(sizeof(input_field) == 48 && alignof(input_field) == 8);

struct value_guard {
    void* slot;
    release_value release;
    ~value_guard() { if (release) release(slot); }
};

// Each record activation borrows its own immutable lookup table.
struct field_index {
    const input_field* fields;
    std::span<const std::uint32_t> order;

    static int lookup(const void* context, std::string_view key) {
        const auto& index = *static_cast<const field_index*>(context);
        const auto found = std::lower_bound(index.order.begin(), index.order.end(), key,
            [&](std::uint32_t i, std::string_view name) { return index.fields[i].key < name; });
        if (found == index.order.end() || index.fields[*found].key != key) return cursor::unknown_field;
        return static_cast<int>(*found);
    }

    int next(cursor& d, std::uint64_t* seen) const {
        return scpp::json::next_indexed_field(d, this, lookup, {seen, (order.size() + 63) / 64});
    }
};

template<auto Read>
void document(const scpp::string* text, void* out, std::int64_t* present,
              scpp::exception* error, read_value consume) {
    struct request { void* out; read_value consume; } state{out, consume};
    auto failure = Read(*text, &state, [](void* p, cursor& d) {
        auto& work = *static_cast<request*>(p);
        work.consume(&d, work.out);
    });
    if (failure.has_error()) *error = std::move(failure);
    else *present = 1;
}
}

#if __has_include(<scpp/json/pull_reader.hpp>)
extern "C" void scpp_input_cursor(const scpp::json_pull_reader* reader, void* out, std::int64_t* present,
                                  scpp::exception*, read_value consume) {
    struct request { void* out; read_value consume; } state{out, consume};
    reader->with_decoder(&state, [](void* p, cursor& d) {
        auto& work = *static_cast<request*>(p);
        work.consume(&d, work.out);
    });
    *present = 1;
}

#endif

extern "C" void scpp_input_document(const scpp::string* text, void* out, std::int64_t* present,
                                     scpp::exception* error, read_value consume) {
    document<scpp::json::read_record>(text, out, present, error, consume);
}

extern "C" void scpp_input_leaf_document(const scpp::string* text, void* out, std::int64_t* present,
                                          scpp::exception* error, read_value consume) {
    document<scpp::json::read_leaf_record>(text, out, present, error, consume);
}

// A null cursor requests a default-constructible embedded value. The JSON
// cursor owns duplicate checks and final document validation on closing root.
extern "C" void scpp_input_indexed_object(cursor* d, std::byte* out, const input_field* fields,
                                          std::uint64_t count, std::uint8_t* live,
                                          const std::uint32_t* order, std::uint64_t* seen) {
    try {
        if (d) {
            const field_index index{fields, {order, count}};
            d->begin_object();
            for (int i; (i = index.next(*d, seen)) != cursor::end_fields;) {
                if (i == cursor::unknown_field) d->reject("unknown field");
                fields[i].read(d, out + fields[i].offset);
                live[i] = 1;
            }
            for (std::uint64_t i = 0; i != count; ++i)
                if (!live[i] && fields[i].missing) d->reject(fields[i].missing);
        }
        for (std::uint64_t i = 0; i != count; ++i) {
            if (live[i]) continue;
            const auto& field = fields[i];
            if (field.initialize) field.initialize(nullptr, out + field.offset);
            live[i] = 1;
        }
    } catch (...) {
        while (count) {
            const auto& field = fields[--count];
            if (live[count] && field.release) field.release(out + field.offset);
        }
        throw;
    }
}

extern "C" void scpp_input_read_integer(cursor* d, void* slot) { *static_cast<std::int64_t*>(slot) = d->read_integer(); }
extern "C" void scpp_input_read_boolean(cursor* d, void* slot) { *static_cast<std::int64_t*>(slot) = d->read_boolean(); }
extern "C" void scpp_input_read_string(cursor* d, void* out) {
    auto* slot = static_cast<scpp::string*>(out);
    if (d) std::construct_at(slot, d->read_string());
    else std::construct_at(slot);
}

extern "C" void scpp_input_owner(cursor* d, void** out, void* inputs, read_value read,
                                 release_value release, make_owner factory, std::int64_t nullable) {
    if (nullable && d->take_null()) {
        *out = nullptr;
        return;
    }
    read(d, inputs);
    value_guard guard{inputs, release};
    *out = factory(inputs);
}

extern "C" void scpp_input_array(cursor* d, void* out, void* item, read_value read,
                                 release_value release, append_value append, release_value rollback) {
    value_guard array{out, rollback};
    std::uint64_t count = 0, capacity = 0;
    d->begin_array();
    while (d->next_element()) {
        read(d, item);
        value_guard element{item, release};
        if (count == capacity) capacity = 2 * capacity + 1;
        append(out, item, capacity);
        ++count;
    }
    array.release = nullptr;
}

extern "C" void scpp_input_drop_string(void* slot) noexcept {
    std::destroy_at(static_cast<scpp::string*>(slot));
}
