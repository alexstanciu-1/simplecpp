class @n@ final {
    struct policy {
        static ::uint64_t hash_key(const @observer@& key) noexcept { return ::scpp::detail::hash_pointer(key.ptr); }
        static bool equal_key(const @observer@& a, const @observer@& b) noexcept { return a.ptr == b.ptr; }
    };
    using table = ::scpp::detail::hash_table<@observer@, @value@, policy>;
    struct storage : table { ::size_t sweep{}; };
    ::std::unique_ptr<storage> data;

    // Release the value only after its entry is unlinked, including when its destructor re-enters.
    bool erase(const @observer@& key) {
        if (!data) return false;
        const auto hit = data->locate(key);
        if (hit.position == UINT32_MAX) return false;
        [[maybe_unused]] auto released = static_cast<@value@&&>(data->at_slot(hit.position).value);
        data->erase(hit);
        return true;
    }
    void sweep_step() {
        for (int i = 0; i < 2 && data && data->used; ++i) {
            if (data->sweep >= data->used) data->sweep = 0;
            const auto pos = data->sweep++;
            if (data->live[pos] && !data->at_slot(pos).key.ptr->count) erase(data->at_slot(pos).key);
        }
    }
public:
    @n@() = default;
    @n@(const @n@& other) : data(other.data ? ::std::make_unique<storage>(*other.data) : nullptr) {}
    @n@(@n@&&) noexcept = default;
    @n@& operator=(@n@ other) noexcept { data.swap(other.data); return *this; }

    void put(@key@ key, @value@ value) {
        sweep_step();
        if (!data) data = ::std::make_unique<storage>();
        if (data->used >= 64 && data->used / 2 >= data->size()) {
            auto compact = ::std::make_unique<storage>();
            for (::size_t i = 0; i < data->used; ++i) if (data->live[i]) {
                const auto& item = data->at_slot(i);
                compact->set(item.key, item.value);
            }
            data.swap(compact);
        }
        data->set(@observer@{key}, static_cast<@value@&&>(value));
    }
    @value@ get(@key@ key) {
        sweep_step();
        const auto* found = data ? data->find(@observer@{key}) : nullptr;
        return found ? *found : @value@{};
    }
    bool has(@key@ key) {
        sweep_step();
        return data && data->find(@observer@{key});
    }
    bool remove(@key@ key) { return erase(@observer@{key}); }
    ::scpp::int64 prune_expired() {
        ::scpp::int64 removed = 0;
        for (::size_t i = 0; data && i < data->used; ++i) {
            if (data->live[i] && !data->at_slot(i).key.ptr->count) removed += erase(data->at_slot(i).key);
        }
        return removed;
    }

    // Snapshot weak keys in insertion order. Mutation cannot invalidate traversal storage.
    struct cursor { ::std::vector<@observer@> keys; ::size_t pos{}; };
    cursor begin_live() const {
        cursor result;
        if (data) {
            result.keys.reserve(data->size());
            for (::size_t i = 0; i < data->used; ++i)
                if (data->live[i]) result.keys.emplace_back(data->at_slot(i).key);
        }
        return result;
    }
    bool next(cursor& iter, @value@& value, @key@* key) const {
        while (iter.pos < iter.keys.size()) {
            const auto& weak = iter.keys[iter.pos++];
            auto owner = weak.lock();
            const auto* found = owner && data ? data->find(weak) : nullptr;
            if (!found) continue;
            auto selected = *found;
            if (key) *key = static_cast<@key@&&>(owner);
            value = static_cast<@value@&&>(selected);
            return true;
        }
        return false;
    }
};
