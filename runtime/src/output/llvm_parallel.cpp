#include "string_frame.hpp"
#include <scpp/mt_segments.hpp>
#include <algorithm>
#include <deque>
#include <stdexcept>

namespace {
using scpp::mt::segment;
using worker = int64_t (*)(llvm_string_frame*, void*, void**);
using borrow = void (*)(std::vector<segment>*, void*, int64_t, int64_t);
struct grant {
    size_t slot;
    void* source;
    int64_t offset, length;
    borrow resolve;
};
struct launch {
    worker run;
    void* target;
    std::vector<void*> args;
    std::vector<grant> requested;
    std::vector<segment> granted;
};
struct batch {
    int64_t workers;
    std::deque<launch> launches;
    std::vector<scpp::mt::job_entry> groups;
};
int64_t execute(const segment* inputs, const void* context) {
    auto& call = *static_cast<const launch*>(context);
    auto args = call.args;
    for (size_t i = 0; i < call.requested.size(); ++i)
        args[call.requested[i].slot] = const_cast<segment*>(inputs + i);
    llvm_string_frame frame;
    return call.run(&frame, call.target, args.data());
}
}
extern "C" void* scpp_llvm_join_results(llvm_string_frame*, const scpp::mt::job*, size_t);
extern "C" void* scpp_llvm_parallel_new(llvm_string_frame* frame, int64_t workers) {
    if (workers <= 0) throw std::invalid_argument("Group workers must be positive");
    return frame->own(batch{workers, {}, {}});
}
extern "C" void* scpp_llvm_parallel_job(batch* work, worker run, void* target, int64_t count) {
    return &work->launches.emplace_back(launch{run, target, std::vector<void*>(count), {}, {}});
}
extern "C" void scpp_llvm_parallel_grant(launch* call, int64_t slot, void* source, int64_t offset, int64_t length, borrow resolve) {
    call->requested.push_back({static_cast<size_t>(slot), source, offset, length, resolve});
}
extern "C" void* scpp_llvm_parallel_join(llvm_string_frame* frame, batch* work) {
    std::vector<scpp::mt::job> jobs;
    jobs.reserve(work->launches.size());
    for (auto& call : work->launches) {
        // Range expressions can be captured before a direct-bound argument in an earlier slot.
        std::sort(call.requested.begin(), call.requested.end(), [](const grant& a, const grant& b) { return a.slot < b.slot; });
        call.granted.reserve(call.requested.size());
        for (auto& g : call.requested) g.resolve(&call.granted, g.source, g.offset, g.length);
        jobs.emplace_back(call.granted.data(), call.granted.size(), &call, execute);
    }
    scpp::mt::join(jobs.data(), jobs.size(), work->workers, work->groups.empty() ? nullptr : work->groups.data(), work->groups.size());
    return scpp_llvm_join_results(frame, jobs.data(), jobs.size());
}
extern "C" const void* scpp_llvm_segment_read(const segment* view, int64_t key) { return view->read_at(key); }
extern "C" void* scpp_llvm_segment_write(const segment* view, int64_t key) { return view->at(key); }
extern "C" int64_t scpp_llvm_segment_count(const segment* view) { return view->count(); }

extern "C" void scpp_llvm_parallel_input(launch* call, int64_t slot, void* value) { call->args[slot] = value; }
extern "C" void scpp_llvm_parallel_bound(int64_t count) {
    if (count < 0) throw std::invalid_argument("each bound must be nonnegative");
}
extern "C" void scpp_llvm_parallel_group(batch* work, int64_t count, int64_t workers) {
    if (workers <= 0) throw std::invalid_argument("Job workers must be positive");
    work->groups.push_back({static_cast<size_t>(count), workers});
}
extern "C" int64_t* scpp_llvm_range_offset(scpp::mt::segment_range* range) { return &range->offset; }
extern "C" int64_t* scpp_llvm_range_length(scpp::mt::segment_range* range) { return &range->length; }
extern "C" int32_t scpp_llvm_segment_next(const segment* view, int64_t* cursor) { return view->next(*cursor); }
extern "C" const void* scpp_llvm_segment_key(const segment* view, int64_t cursor) { return view->key(cursor); }
extern "C" const void* scpp_llvm_segment_value(const segment* view, int64_t cursor) { return view->value(cursor); }
extern "C" void* scpp_llvm_segment_writable_value(const segment* view, int64_t cursor) { return view->writable_value(cursor); }
