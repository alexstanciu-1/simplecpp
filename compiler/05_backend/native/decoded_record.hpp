#ifndef SCPP_IR_DECODED_RECORD_HPP
#define SCPP_IR_DECODED_RECORD_HPP
#include <optional>
#include <span>
#include <stdexcept>
#include <string_view>
#include <utility>
#include <scpp/decoder.hpp>
#include <scpp/owner_access.hpp>

namespace scpp_ir {
using json_owner_factory = scpp::application_control* (*)(void*);

struct json_owner_binding {
    std::string_view schema;
    json_owner_factory construct;
};
using json_owner_factories = std::span<const json_owner_binding>;

inline scpp::application_control* construct_json_owner(json_owner_factories factories, std::string_view schema, void* inputs) {
    for (const auto& factory : factories) {
        if (factory.schema == schema) return factory.construct(inputs);
    }
    throw std::logic_error("missing JSON owner factory");
}

inline void release_json_owner(scpp::application_control*& owner) noexcept {
    if (auto* prior = std::exchange(owner, nullptr)) prior->release_strong();
}

// Hold the child across the remaining fields and hand the reference to the completed record.
struct json_owner_input {
    scpp::application_control* owner = nullptr;

    json_owner_input() = default;
    json_owner_input(const json_owner_input&) = delete;
    json_owner_input& operator=(const json_owner_input&) = delete;
    ~json_owner_input() { release_json_owner(owner); }

    scpp::application_control* take() noexcept { return std::exchange(owner, nullptr); }
};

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
