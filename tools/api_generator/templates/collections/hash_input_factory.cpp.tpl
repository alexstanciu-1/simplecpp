@inline@@n@ @n@::@factory@(@qualifier@@e@* values, @count@ count) {
    if (count < 0 || static_cast<::uint64_t>(count) > UINT32_MAX / 2
        || static_cast<::uint64_t>(count) > static_cast<::size_t>(PTRDIFF_MAX) / sizeof(storage::entry))
        ::scpp::detail::collection_length("hash_initializer_size_limit");
    @n@ result;
    if (count == 0) return result;
    result.storage_ = new storage;
    auto& target = *result.storage_;
    target.reserve(static_cast<::size_t>(count));
    const auto buckets = count < 2 ? 4 : static_cast<::uint32_t>(count) * 2;
    target.rehash(buckets, static_cast<::size_t>(count));
    for (@count@ i = 0; i < count; ++i) {
        const auto hash = @n@_key_policy::hash_key(values[i].key);
        if (target.locate(values[i].key, hash).position != UINT32_MAX) ::scpp::detail::collection_invalid("duplicate_initializer_key");
        target.insert_new(@key_transfer@, @value_transfer@, hash);
    }
    return result;
}
