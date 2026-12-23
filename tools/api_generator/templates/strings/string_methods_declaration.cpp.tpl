    static constexpr unsigned inline_capacity = @inline_capacity@;
    bool is_inline() const noexcept;
    @count@ size() const;
    bool_t empty() const noexcept;
    const char* data() const noexcept;
    void append(const @n@&);
    void clear() noexcept;
private:
    @n@(const char*, __SIZE_TYPE__, const char*, __SIZE_TYPE__);
    alignas(@alignment@) unsigned char slot_[@size@];
    friend struct detail::string_access;
};
static_assert(sizeof(@n@) == @size@ && alignof(@n@) == @alignment@);
namespace detail {
void append_literal(@n@&, const char*, @count@);
@n@ join_bytes(const char*, @count@, const char*, @count@);
}
