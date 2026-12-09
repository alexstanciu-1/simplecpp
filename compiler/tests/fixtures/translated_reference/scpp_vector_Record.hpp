// Concrete application collection; include after complete element declarations.
#ifndef SCPP_CONCRETE_Fixture_scpp_vector_Record
#define SCPP_CONCRETE_Fixture_scpp_vector_Record
#include <scpp/core/scalars.hpp>
namespace scpp::mt { struct job; }
#include "support_vector.hpp"
namespace Fixture {
using ::scpp::bool_t;
class scpp_vector_Record final : public ::scpp::detail::application_vector<scpp_records::Record, scpp::int64, bool_t> {
public:
using iteration_output = ::scpp::detail::iteration_output<scpp_records::Record>;

    using application_vector::iteration_limit;
    using application_vector::iteration_next;
    using application_vector::capacity;
    using application_vector::resize;
    using application_vector::compact;
    static scpp_vector_Record filled(scpp::int64 count, const scpp_records::Record& fill);
    using application_vector::reserve;

private:
    friend struct ::scpp::mt::job;
    scpp_records::Record* mt_data() noexcept;
    const scpp_records::Record* mt_data() const noexcept;

    friend struct ::scpp::detail::vector_cursor_access;
friend struct destination_scpp_vector_Record;
};

inline scpp_records::Record* scpp_vector_Record::mt_data() noexcept { return reinterpret_cast<scpp_records::Record*>(const_cast<unsigned char*>(storage_.data())); }
inline const scpp_records::Record* scpp_vector_Record::mt_data() const noexcept { return reinterpret_cast<const scpp_records::Record*>(storage_.data()); }
inline scpp_vector_Record scpp_vector_Record::filled(scpp::int64 count, const scpp_records::Record& fill) {
    scpp_vector_Record result;
    result.resize(count, fill);
    return result;
}


}

#endif
