using ::scpp::bool_t;
class @n@ final : public ::scpp::detail::application_vector<@e@, @count@, bool_t> {
public:
@section_output_declaration@
@section_declaration@
private:
@section_private_declaration@
    friend struct ::scpp::detail::vector_cursor_access;
@destination_friend@
};
@section_storage@
@section_definition@
@section_output_definition@
