@inline@@count@ @n@::capacity() const noexcept { return static_cast<@count@>(storage_.capacity()); }
@inline@void @n@::resize(@count@ count, @qual@@e@@ref@ fill) {
    storage_.checked_resize(count, &fill);
}
@inline@void @n@::compact() { storage_.compact(storage_.size()); }
@inline@void @n@::compact(@count@ count) {
    if (count < 0) ::scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<unsigned long long>(count) > @buffer@::vector_capacity_limit(sizeof(@e@)))
        ::scpp::detail::collection_length("vector_capacity_out_of_range");
    storage_.compact(static_cast<unsigned long long>(count));
}
