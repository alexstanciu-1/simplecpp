    static @n@ own(std::string bytes) {
        return @n@{bytes.data(), detail::checked_integer_cast<@count@>(bytes.size())};
    }
