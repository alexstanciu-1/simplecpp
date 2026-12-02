template<class V> struct typed : storage {
    using key_type = ::scpp::string;
    using value_type = V;
    struct entry { key_type key; V value; };
    // key_at reads the first member of a live, pointer-interconvertible entry.
    static_assert(std::is_standard_layout_v<entry> && offsetof(entry, key) == 0);
    static_assert(std::is_nothrow_move_constructible_v<entry> &&
                  std::is_nothrow_move_assignable_v<V> && std::is_nothrow_destructible_v<entry>);
    inline static constexpr layout descriptor{
        sizeof(entry), alignof(entry),
        [](void* dst, const void* src) { ::new(dst) entry(*static_cast<const entry*>(src)); },
        [](void* dst, void* src) noexcept {
            auto* old = static_cast<entry*>(src);
            ::new(dst) entry(static_cast<entry&&>(*old));
            old->~entry();
        },
        [](void* ptr) noexcept { static_cast<entry*>(ptr)->~entry(); },
        [](void* dst, key_type&& key, void* value) noexcept {
            ::new(dst) entry{static_cast<key_type&&>(key), static_cast<V&&>(*static_cast<V*>(value))};
        }
    };
    typed() noexcept : storage(descriptor) {}
    entry& at_slot(std::size_t i) noexcept { return *reinterpret_cast<entry*>(slot(i)); }
    const entry& at_slot(std::size_t i) const noexcept { return *reinterpret_cast<const entry*>(slot(i)); }
    const V* find(const key_type& key) const noexcept {
        auto hit = locate(key);
        return hit.position == UINT32_MAX ? nullptr : &at_slot(hit.position).value;
    }
    void insert_new(key_type&& key, V&& value) { insert(static_cast<key_type&&>(key), &value); }
    void set(key_type key, V value) {
        auto hit = locate(key);
        if (hit.position != UINT32_MAX) { at_slot(hit.position).value = static_cast<V&&>(value); return; }
        insert_new(static_cast<key_type&&>(key), static_cast<V&&>(value));
    }
    static V& iteration_reference(typed* table, std::int64_t pos) {
        if (!table || pos <= 0 || static_cast<std::uint64_t>(pos) > table->used || !table->live[pos-1])
            throw std::out_of_range("iteration_bounds");
        return table->at_slot(pos-1).value;
    }
    const entry* iteration_select(std::int64_t& pos, std::int64_t limit) const noexcept {
        auto end = static_cast<std::uint64_t>(limit) < used ? static_cast<std::uint64_t>(limit) : used;
        while (static_cast<std::uint64_t>(pos) < end && !live[pos]) ++pos;
        return static_cast<std::uint64_t>(pos) < end ? &at_slot(pos) : nullptr;
    }
};
