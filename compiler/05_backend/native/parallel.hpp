#ifndef SCPP_IR_NATIVE_PARALLEL_HPP
#define SCPP_IR_NATIVE_PARALLEL_HPP
#include <scpp/vectors.hpp>

struct scpp_segment_grant {
    void* vector;
    scpp::int64 offset, length, readonly, record_width, container_kind;
};
struct scpp_segment_job {
    scpp::int64 grant_count;
    scpp::int64 (*worker)(const void*, const scpp::int64*);
    const scpp::int64* values;
};
struct scpp_job_batch;
extern "C" scpp::int64 scpp_each_bound(scpp::int64);
extern "C" scpp_job_batch* scpp_job_batch_create();
extern "C" void scpp_job_batch_drop(scpp_job_batch*) noexcept;
extern "C" void scpp_job_batch_entry(scpp_job_batch*, scpp::int64 count, scpp::int64 workers);
extern "C" void scpp_job_batch_push(scpp_job_batch*, const scpp_segment_job*, const scpp_segment_grant*, scpp::int64 value_count);
extern "C" void scpp_job_batch_join(scpp_job_batch*, scpp::vector_int64*, scpp::int64 workers, scpp::int64 capped);
extern "C" void scpp_segments_join(scpp::vector_int64*, const scpp_segment_job*, scpp::int64 count, const scpp_segment_grant*, scpp::int64 workers);
extern "C" scpp::int64 scpp_worker_limit(scpp::int64);
extern "C" const void* scpp_segment_nth(const void*, scpp::int64) noexcept;
extern "C" scpp::int64 scpp_segment_count(const void*) noexcept;
extern "C" const void* scpp_segment_record_read(const void*, scpp::int64);
extern "C" void* scpp_segment_record_write(const void*, scpp::int64);
extern "C" scpp::int64 scpp_segment_next(const void*, scpp::int64*) noexcept;
extern "C" void scpp_segment_string_key(scpp::string*, const void*, scpp::int64);
extern "C" scpp::int64 scpp_segment_key(const void*, scpp::int64);
extern "C" scpp::int64 scpp_segment_value(const void*, scpp::int64);
extern "C" const void* scpp_segment_const_value_slot(const void*, scpp::int64);
extern "C" void* scpp_segment_value_slot(const void*, scpp::int64);
extern "C" scpp::int64 scpp_segment_read(const void*, scpp::int64);
extern "C" void scpp_segment_write(const void*, scpp::int64, scpp::int64);

#endif
