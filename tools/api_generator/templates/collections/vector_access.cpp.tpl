    struct view_@n@ {
        const ::scpp::detail::vector_storage& storage;
        std::size_t size() const noexcept { return storage.size(); }
        bool empty() const noexcept { return size() == 0; }
        const @e@& operator[](std::size_t i) const noexcept {
            return *reinterpret_cast<const @e@*>(storage.data() + i * sizeof(@e@));
        }
        const @e@& front() const noexcept { return (*this)[0]; }
    };
    static view_@n@ read(const @n@& value) noexcept { return {value.storage_}; }
