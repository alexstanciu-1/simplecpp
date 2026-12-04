struct @n@_key_policy {
    static std::uint64_t hash_key(const @k@& key) noexcept { return @hash@; }
    static bool equal_key(const @k@& left, const @k@& right) noexcept { return static_cast<bool>(@equal@); }
};
struct @storage_name@ : ::scpp::detail::hash_table<@k@, @v@, @n@_key_policy> {
    @type_contracts@
@append@
};
