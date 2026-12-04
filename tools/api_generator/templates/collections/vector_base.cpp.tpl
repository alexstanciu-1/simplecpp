template<@params@>
class application_vector {
protected:
    vector_storage storage_{vector_element_layout<Slot>};
    using iteration_output = ::scpp::detail::iteration_output<Slot>;
@shared_declarations@
public:
    const Slot& scpp_escape_read_slot(Count index) const & {
        return *reinterpret_cast<const Slot*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(Slot)));
    }
    const Slot& scpp_escape_read_slot(Count) const && = delete;
    application_vector() noexcept = default;
    application_vector(const application_vector&) = default;
    application_vector(application_vector&&) noexcept = default;
    application_vector& operator=(const application_vector&) = default;
    application_vector& operator=(application_vector&&) noexcept = default;
@declarations@
};
@definitions@
