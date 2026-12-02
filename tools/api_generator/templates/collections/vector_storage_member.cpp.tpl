    friend struct ::scpp::detail::vector_cursor_access;
    static const ::scpp::detail::element_layout& element_descriptor() noexcept;
    ::scpp::detail::vector_storage storage_{element_descriptor()};
