#ifndef SCPP_IR_DECODED_RECORD_HPP
#define SCPP_IR_DECODED_RECORD_HPP
#include <optional>
#include <utility>
#include <scpp/decoder.hpp>

namespace scpp_ir {
// A completed decoded value owns authored cleanup until its fields are transferred.
template<class Record, void (*Drop)(Record&) noexcept>
class decoded_record {
    bool active = true;
public:
    Record value;

    explicit decoded_record(Record&& input) noexcept : value(std::move(input)) {}
    decoded_record(const decoded_record&) = delete;
    decoded_record(decoded_record&& other) noexcept
        : active(std::exchange(other.active, false)), value(std::move(other.value)) {}
    ~decoded_record() { if (active) Drop(value); }

    Record take() noexcept {
        active = false;
        return std::move(value);
    }
};
}
#endif
