@inline@void @n@::reserve(@count@ count) {
    if (count < 0) ::scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<unsigned long long>(count) > @buffer@::vector_capacity_limit(sizeof(@e@)))
        ::scpp::detail::collection_length("vector_capacity_out_of_range");
    storage_.reserve(static_cast<unsigned long long>(count));
}
