#include "string_list.hpp"
#include "parallel.hpp"
#include <scpp/mt_segments.hpp>
#include <cstddef>
#include <cstring>
#include <stdexcept>
#include <unordered_map>
#include <vector>

// The scheduler borrows only after the last argument effect. A queued grant
// retains the record address, never an address into its growable storage.
namespace {
using header = scpp_ir::buffer_header;
static_assert(std::is_trivially_copyable_v<header> && sizeof(header) == 16);

struct dense_map {
    header keys, values;
    size_t key_width, value_width;
    // The existing hash cursor consumes a live byte per physical row. Reuse
    // this identity for every grant over the same dense storage through join.
    std::vector<unsigned char> live;

    const unsigned char* mt_live() const noexcept { return live.data(); }
    int64_t size() const noexcept { return values.live; }
    const void* mt_field(int64_t index, bool key) const noexcept {
        return key ? keys.data + index * key_width : values.data + index * value_width;
    }
};

struct segment_storage {
    std::unordered_map<const void*, dense_map> maps;

    scpp::mt::segment borrow(const scpp_segment_grant& r) {
        if (r.record_width <= 0) throw std::logic_error("Missing compact segment stride");
        const auto width = static_cast<size_t>(r.record_width);
        if (!r.container_kind) {
            const auto& list = *static_cast<const header*>(r.vector);
            return scpp::mt::job::borrow_storage(list.data, width, list.live, r.offset, r.length, r.readonly);
        }
        // Both emitters supply the validated keys, values, hashes, buckets
        // record. Read the first two headers without assuming a C++ record type.
        header columns[2];
        std::memcpy(columns, r.vector, sizeof(columns));
        if (columns[0].live != columns[1].live) throw std::logic_error("Inconsistent map segment");
        auto [it, fresh] = maps.try_emplace(columns[1].data);
        auto& table = it->second;
        if (fresh) {
            table.keys = columns[0];
            table.values = columns[1];
            table.key_width = r.container_kind == 1 ? sizeof(scpp::int64) : sizeof(scpp::string);
            table.value_width = width;
            table.live.assign(table.values.live, 1);
        }
        return r.readonly ? scpp::mt::job::borrow_hash_read(table, r.offset, r.length)
                          : scpp::mt::job::borrow_hash(table, r.offset, r.length);
    }

    void publish(void* output, const std::vector<scpp::mt::job>& jobs) {
        scpp::sdk_detail::staged_rows<scpp::int64> values;
        values.reserve(jobs.size());
        for (const auto& job : jobs) values.append(job.result);
        values.replace(output);
    }
};
}
#include "parallel_jobs.hpp"
