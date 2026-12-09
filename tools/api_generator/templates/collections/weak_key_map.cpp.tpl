struct @n@_handles {
    static auto identity(const @observer@& key) noexcept { return key.ptr; }
    static bool live(const @observer@& key) noexcept { return key.ptr && key.ptr->count; }
    static bool present(const @key@& owner) noexcept { return static_cast<bool>(owner); }
    static @observer@ observe(const @key@& owner) noexcept { return @observer@{owner}; }
    static @key@ lock(const @observer@& key) noexcept { return key.lock(); }
};
class @n@ final : public ::scpp::detail::weak_identity_table<@key@, @observer@, @value@, @n@_handles> {};
