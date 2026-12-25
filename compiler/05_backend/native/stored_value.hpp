#ifndef SCPP_IR_STORED_VALUE_HPP
#define SCPP_IR_STORED_VALUE_HPP

#if __has_include(<scpp/detail/buffer_boot.hpp>)
#include <scpp/detail/buffer_boot.hpp>
#else
#include <scpp/detail/vector_application_storage.hpp>
#endif

namespace scpp_ir {
// An authored destructor runs while the native members are still alive.
// The storage policy uses the same member-wise moves for values and relocation.
template<class Record, void (*Drop)(const void*) noexcept>
struct stored_value {
    static_assert(__is_nothrow_constructible(Record, Record&&));
    static_assert(__is_nothrow_assignable(Record&, Record&&));
    static_assert(__is_nothrow_destructible(Record));

    struct argument {
        Record value;
        explicit argument(const Record& source) : value(source) {}
        ~argument() { Drop(&value); }
    };

    static void destroy(const scpp::detail::element_layout*, unsigned char* data, size_t count) noexcept {
        auto* records = reinterpret_cast<Record*>(data);
        while (count) {
            auto* record = records + --count;
            Drop(record);
            record->~Record();
        }
    }

    static void copy(const scpp::detail::element_layout* self, unsigned char* dest, const unsigned char* src, size_t count) {
        size_t live = 0;
        auto* source = reinterpret_cast<const Record*>(src);
        try {
            for (; live < count; ++live)
                ::new (scpp::detail::collection_slot{dest + live * sizeof(Record)}) Record(source[live]);
        } catch (...) {
            self->discard(dest, live);
            throw;
        }
    }

    static constexpr scpp::detail::element_layout layout = [] {
        auto result = scpp::detail::vector_element_layout<Record>;
        result.copy = copy;
        result.destroy = destroy;
        result.release = [](const scpp::detail::element_layout*, unsigned char* data, size_t count, bool) noexcept {
            while (count) reinterpret_cast<Record*>(data)[--count].~Record();
        };
        return result;
    }();

    template<class Storage>
    static void append(Storage& storage, const Record& source) {
        argument input(source);
        auto* slot = storage.fresh_slot(sizeof(Record));
        ::new (scpp::detail::collection_slot{slot}) Record(static_cast<Record&&>(input.value));
        storage.finish_append();
    }

    template<class Storage>
    static void set(Storage& storage, int64_t index, const Record& source) {
        argument input(source);
        auto* slot = reinterpret_cast<Record*>(storage.slot(index, sizeof(Record)));
        *slot = static_cast<Record&&>(input.value);
    }
};
}

#endif
