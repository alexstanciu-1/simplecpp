@n@ @n@::@factory@(@qualifier@@e@* values, @count@ count) {
    if (count < 0) ::scpp::detail::collection_length("negative_initializer_count");
    @n@ result;
    result.storage_.reserve(static_cast<unsigned long long>(count));
    for (@count@ i = 0; i < count; ++i) {
        ::new (::scpp::detail::collection_slot{result.storage_.fresh_slot(sizeof(@e@))}) @e@(@transfer@);
        result.storage_.finish_append();
    }
    return result;
}
