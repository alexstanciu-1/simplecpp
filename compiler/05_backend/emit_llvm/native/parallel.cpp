#include "../../native/parallel.hpp"
#include "../../native/sequence.hpp"
#include "../../native/application_hash.hpp"
#include <scpp/mt_segments.hpp>
#include <scpp/hashes.hpp>
#include <vector>
#include <stdexcept>
#include <cstddef>

static_assert(sizeof(scpp_segment_job) == 24 && alignof(scpp_segment_job) == 8);
static_assert(offsetof(scpp_segment_job, worker) == 8);

static_assert(sizeof(scpp_segment_grant) == 48 && alignof(scpp_segment_grant) == 8);

extern "C" scpp::int64 scpp_worker_limit(scpp::int64 workers) {
    if (workers <= 0) throw std::invalid_argument("Group workers must be positive");
    return workers;
}
extern "C" const void* scpp_segment_nth(const void* views, scpp::int64 index) noexcept {
    return static_cast<const scpp::mt::segment*>(views) + index;
}
extern "C" scpp::int64 scpp_segment_count(const void* segment) noexcept {
    return static_cast<const scpp::mt::segment*>(segment)->count();
}
extern "C" const void* scpp_segment_record_read(const void* segment, scpp::int64 index) {
    return static_cast<const scpp::mt::segment*>(segment)->read_at(index);
}
extern "C" void* scpp_segment_record_write(const void* segment, scpp::int64 index) {
    return static_cast<const scpp::mt::segment*>(segment)->at(index);
}
extern "C" scpp::int64 scpp_segment_next(const void* s, scpp::int64* position) noexcept {
    return static_cast<const scpp::mt::segment*>(s)->next(*position);
}
extern "C" void scpp_segment_string_key(scpp::string* out, const void* s, scpp::int64 position) {
    *out = *static_cast<const scpp::string*>(static_cast<const scpp::mt::segment*>(s)->key(position));
}
extern "C" scpp::int64 scpp_segment_key(const void* s, scpp::int64 position) {
    return *static_cast<const scpp::int64*>(static_cast<const scpp::mt::segment*>(s)->key(position));
}
extern "C" scpp::int64 scpp_segment_value(const void* s, scpp::int64 position) {
    return *static_cast<const scpp::int64*>(static_cast<const scpp::mt::segment*>(s)->value(position));
}
extern "C" const void* scpp_segment_const_value_slot(const void* s, scpp::int64 position) {
    return static_cast<const scpp::mt::segment*>(s)->value(position);
}
extern "C" void* scpp_segment_value_slot(const void* s, scpp::int64 position) {
    return static_cast<const scpp::mt::segment*>(s)->writable_value(position);
}
extern "C" scpp::int64 scpp_segment_read(const void* segment, scpp::int64 index) {
    return *static_cast<const scpp::int64*>(static_cast<const scpp::mt::segment*>(segment)->read_at(index));
}
extern "C" void scpp_segment_write(const void* segment, scpp::int64 index, scpp::int64 value) {
    *static_cast<scpp::int64*>(static_cast<const scpp::mt::segment*>(segment)->at(index)) = value;
}
// A runtime publication can omit the numeric vector.
namespace scpp { class vector_float64; class vector_bool_t; }

template<class Vector>
static scpp::mt::segment vector_view(const scpp_segment_grant& grant) {
    if constexpr (requires { sizeof(Vector); }) {
        auto& vector = *static_cast<Vector*>(grant.vector);
        return grant.readonly ? scpp::mt::job::borrow_read(vector, grant.offset, grant.length)
                              : scpp::mt::job::borrow(vector, grant.offset, grant.length);
    } else {
        throw std::logic_error("Vector grant unavailable in this runtime publication");
    }
}
template<class Hash>
static scpp::mt::segment hash_view(const scpp_segment_grant& grant) {
    auto& table = *static_cast<Hash*>(grant.vector);
    return grant.readonly ? scpp::mt::job::borrow_hash_read(table, grant.offset, grant.length)
                          : scpp::mt::job::borrow_hash(table, grant.offset, grant.length);
}
static void join_segments(scpp::vector_int64* output, const scpp_segment_job* requests, scpp::int64 count, const scpp_segment_grant* ranges, scpp::int64 workers, const scpp::mt::job_entry* entries, size_t entry_count) {
    std::vector<scpp::mt::segment> views;
    std::vector<scpp::mt::job> jobs;
    size_t total = 0;
    for (scpp::int64 i = 0; i < count; ++i) total += requests[i].grant_count;
    views.reserve(total);
    jobs.reserve(count);
    for (scpp::int64 i = 0; i < count; ++i) {
        const auto start = views.size();
        for (scpp::int64 g = 0; g < requests[i].grant_count; ++g) {
            const auto& r = *ranges++;
            if (r.container_kind == 7) views.push_back(hash_view<scpp::hash_uint8_int64>(r));
            else if (r.container_kind == 6) views.push_back(vector_view<scpp::vector_bool_t>(r));
            else if (r.container_kind == 5) views.push_back(vector_view<scpp::vector_float64>(r));
            else if (r.container_kind == 4) views.push_back(hash_view<scpp_ir::string_record_hash>(r));
            else if (r.container_kind == 3) views.push_back(hash_view<scpp_ir::record_hash>(r));
            else if (r.container_kind == 2) views.push_back(hash_view<scpp::hash_int64_string>(r));
            else if (r.container_kind == 1) views.push_back(hash_view<scpp::hash_int64_int64>(r));
            else if (r.record_width) {
                auto& v = *static_cast<scpp_ir::sequence*>(r.vector);
                views.push_back(scpp::mt::job::borrow_storage(v.data(), r.record_width, v.size(), r.offset, r.length, r.readonly));
            } else views.push_back(vector_view<scpp::vector_int64>(r));
        }
        jobs.emplace_back(requests[i].grant_count ? views.data() + start : nullptr, requests[i].grant_count, requests[i], [](const scpp::mt::segment* view, const void* context) {
            const auto& job = *static_cast<const scpp_segment_job*>(context);
            return job.worker(view, job.values);
        });
    }
    scpp::mt::join(jobs.data(), jobs.size(), workers ? workers : INT64_MAX, entries, entry_count);
    for (const auto& job : jobs) output->append(job.result);
}

extern "C" void scpp_segments_join(scpp::vector_int64* output, const scpp_segment_job* requests, scpp::int64 count, const scpp_segment_grant* ranges, scpp::int64 workers) {
    join_segments(output, requests, count, ranges, workers, nullptr, 0);
}

struct scpp_job_batch {
    std::vector<scpp::mt::job_entry> entries;
    std::vector<scpp_segment_job> jobs;
    std::vector<scpp_segment_grant> grants;
    std::vector<scpp::int64> values;
    std::vector<size_t> value_offsets;
};

extern "C" scpp_job_batch* scpp_job_batch_create() { return new scpp_job_batch; }
extern "C" void scpp_job_batch_drop(scpp_job_batch* batch) noexcept { delete batch; }

extern "C" scpp::int64 scpp_each_bound(scpp::int64 count) {
    if (count < 0) throw std::invalid_argument("each bound must be nonnegative");
    return count;
}

extern "C" void scpp_job_batch_entry(scpp_job_batch* batch, scpp::int64 count, scpp::int64 workers) {
    if (workers <= 0) throw std::invalid_argument("Job workers must be positive");
    batch->entries.push_back({static_cast<size_t>(count), workers});
}

extern "C" void scpp_job_batch_push(scpp_job_batch* batch, const scpp_segment_job* job, const scpp_segment_grant* grants, scpp::int64 value_count) {
    batch->value_offsets.push_back(batch->values.size());
    if (value_count) batch->values.insert(batch->values.end(), job->values, job->values + value_count);
    if (job->grant_count) batch->grants.insert(batch->grants.end(), grants, grants + job->grant_count);
    batch->jobs.push_back({job->grant_count, job->worker, nullptr});
}

extern "C" void scpp_job_batch_join(scpp_job_batch* batch, scpp::vector_int64* output, scpp::int64 workers, scpp::int64 capped) {
    // All snapshots are complete. Their addresses stay stable until every worker returns.
    for (size_t i = 0; i < batch->jobs.size(); ++i)
        batch->jobs[i].values = batch->values.empty() ? nullptr : batch->values.data() + batch->value_offsets[i];
    join_segments(output, batch->jobs.data(), batch->jobs.size(), batch->grants.data(), workers, capped ? batch->entries.data() : nullptr, batch->entries.size());
}
