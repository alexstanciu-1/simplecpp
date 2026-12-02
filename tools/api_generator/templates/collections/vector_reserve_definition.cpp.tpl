@inline@void @n@::reserve(@count@ count) {
    if (count < 0) throw ::scpp::ValueError("negative_vector_capacity");
    if (static_cast<unsigned long long>(count) > @buffer@::vector_capacity_limit(sizeof(@e@)))
        throw std::length_error("vector_capacity_out_of_range");
    storage_.reserve(static_cast<unsigned long long>(count));
}
