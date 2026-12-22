#include "parallel.hpp"
#include "sequence.hpp"
#include "application_hash.hpp"
#include <scpp/mt_segments.hpp>
#include <scpp/hashes.hpp>
#include <vector>
#include <stdexcept>
#include <cstddef>

// A runtime publication can omit the numeric vector.
namespace scpp { class vector_float64; class vector_bool_t; }

template<class Vector>
static scpp::mt::segment vector_view(const scpp_segment_grant& grant) {
    if constexpr (requires { sizeof(Vector); }) {
        auto& vector = *static_cast<const Vector*>(grant.vector);
        return grant.readonly ? scpp::mt::job::borrow_read(vector, grant.offset, grant.length)
                              : scpp::mt::job::borrow(const_cast<Vector&>(vector), grant.offset, grant.length);
    } else {
        throw std::logic_error("Vector grant unavailable in this runtime publication");
    }
}
template<class Hash>
static scpp::mt::segment hash_view(const scpp_segment_grant& grant) {
    auto& table = *static_cast<const Hash*>(grant.vector);
    return grant.readonly ? scpp::mt::job::borrow_hash_read(table, grant.offset, grant.length)
                          : scpp::mt::job::borrow_hash(const_cast<Hash&>(table), grant.offset, grant.length);
}

namespace {
struct segment_storage {
    scpp::mt::segment borrow(const scpp_segment_grant& r) {
        if (r.container_kind == 7) return hash_view<scpp::hash_uint8_int64>(r);
        else if (r.container_kind == 6) return vector_view<scpp::vector_bool_t>(r);
        else if (r.container_kind == 5) return vector_view<scpp::vector_float64>(r);
        else if (r.container_kind == 4) return hash_view<scpp_ir::string_record_hash>(r);
        else if (r.container_kind == 3) return hash_view<scpp_ir::record_hash>(r);
        else if (r.container_kind == 2) return hash_view<scpp::hash_int64_string>(r);
        else if (r.container_kind == 1) return hash_view<scpp::hash_int64_int64>(r);
        else if (r.record_width) {
            auto& v = *static_cast<const scpp_ir::sequence*>(r.vector);
            return scpp::mt::job::borrow_storage(v.data(), r.record_width, v.size(), r.offset, r.length, r.readonly);
        } else return vector_view<scpp::vector_int64>(r);
    }
    void publish(void* output, const std::vector<scpp::mt::job>& jobs) {
        auto& values = *static_cast<scpp::vector_int64*>(output);
        for (const auto& job : jobs) values.append(job.result);
    }
};
}
#include "parallel_jobs.hpp"
