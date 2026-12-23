static_assert(static_cast<unsigned>(boxed_kind::null) == static_cast<unsigned>(@native@::kind::null));
static_assert(static_cast<unsigned>(boxed_kind::boolean) == static_cast<unsigned>(@native@::kind::boolean));
static_assert(static_cast<unsigned>(boxed_kind::integer) == static_cast<unsigned>(@native@::kind::integer));
static_assert(static_cast<unsigned>(boxed_kind::floating) == static_cast<unsigned>(@native@::kind::floating));
static_assert(static_cast<unsigned>(boxed_kind::string) == static_cast<unsigned>(@native@::kind::string));
static_assert(static_cast<unsigned>(boxed_kind::container) == static_cast<unsigned>(@native@::kind::container));
static_assert(static_cast<unsigned>(boxed_kind::tuple) == static_cast<unsigned>(@native@::kind::tuple));
static_assert(sizeof(@n@) == sizeof(@native@) && alignof(@n@) == alignof(@native@));
static_assert(sizeof(@native@) == @size@ && alignof(@native@) == @alignment@);
// A complete slot can be acquired, transferred, replaced and released without inspecting its tag.
static_assert(std::is_nothrow_default_constructible_v<@native@> && std::is_nothrow_default_constructible_v<@n@>);
static_assert(std::is_nothrow_copy_constructible_v<@native@> && std::is_nothrow_copy_constructible_v<@n@>);
static_assert(std::is_nothrow_move_constructible_v<@native@> && std::is_nothrow_move_constructible_v<@n@>);
static_assert(std::is_nothrow_copy_assignable_v<@native@> && std::is_nothrow_copy_assignable_v<@n@>);
static_assert(std::is_nothrow_move_assignable_v<@native@> && std::is_nothrow_move_assignable_v<@n@>);
static_assert(std::is_nothrow_destructible_v<@native@> && std::is_nothrow_destructible_v<@n@>);
@n@::@n@() noexcept { detail::ownership_access::construct<@native@>(*this); }
@n@::~@n@() noexcept { detail::ownership_access::destroy<@native@>(*this); }
@n@::@n@(const @n@& other) noexcept { detail::ownership_access::construct<@native@>(*this, @other@); }
@n@::@n@(@n@&& other) noexcept { detail::ownership_access::construct<@native@>(*this, std::move(@other@)); }
@n@& @n@::operator=(const @n@& other) noexcept { @self@ = @other@; return *this; }
@n@& @n@::operator=(@n@&& other) noexcept { @self@ = std::move(@other@); return *this; }
@n@ @n@::from_boolean(bool_t value) noexcept { @n@ result; @result@ = @native@::boolean(value); return result; }
@n@ @n@::from_integer(int64 value) noexcept { @n@ result; @result@ = @native@::integer(value); return result; }
@n@ @n@::from_floating(float64 value) noexcept { @n@ result; @result@ = @native@::floating(value); return result; }
@n@ @n@::from_string(const string& value) { @n@ result; @result@ = @native@::string({value.data(), static_cast<std::size_t>(value.size())}); return result; }
@n@ @n@::container() { @n@ result; @result@ = @native@::container(); return result; }
@n@ @n@::python_list() { @n@ result; @result@ = @native@::python_list(); return result; }
@n@ @n@::from_tuple(@n@* values, int64 count) {
    if (count < 0) throw std::length_error("negative_initializer_count");
    std::vector<@native@> slots;
    slots.reserve(static_cast<std::size_t>(count));
    for (int64 i = 0; i < count; ++i) slots.push_back(std::move(detail::ownership_access::get<@native@>(values[i])));
    @n@ result;
    @result@ = @native@::tuple(std::move(slots));
    return result;
}
bool_t @n@::python_equal(const @n@& other) const { return @self@.python_equal(@other@); }
bool_t @n@::python_next(int64& position, int64 limit, @n@& value) const { return @self@.python_next(position, limit, @value@); }
bool_t @n@::python_contains(const @n@& needle) const { return @self@.python_contains(detail::ownership_access::get<@native@>(needle)); }
boxed_kind @n@::kind() const noexcept { return static_cast<boxed_kind>(@self@.type()); }
bool_t @n@::get_boolean() const { return bool_t{@self@.get_boolean()}; }
int64 @n@::get_integer() const { return int64{static_cast<long long>(@self@.get_integer())}; }
float64 @n@::get_floating() const { return float64{@self@.get_floating()}; }
string @n@::get_string() const { const auto bytes = @self@.get_string(); return string{bytes.data(), detail::checked_integer_cast<@count@>(bytes.size())}; }
int64 @n@::append(@n@ value) { return int64{static_cast<long long>(@self@.append(std::move(@value@)))}; }
bool_t @n@::empty() const { return @self@.empty(); }
int64 @n@::container_size() const { return int64{detail::checked_integer_cast<long long>(@self@.container_size())}; }
bool_t @n@::is_packed_container() const { return bool_t{@self@.is_packed_container()}; }
bool_t @n@::is_json_array() const noexcept { return bool_t{@self@.is_json_array()}; }
bool_t @n@::is_json_object() const noexcept { return bool_t{@self@.is_json_object()}; }
void @n@::clean() noexcept { @self@.clean(); }
void @n@::clear() { @self@.clear(); }
