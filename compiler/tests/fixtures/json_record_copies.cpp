// Compile the entry unit here so the native observer can call its inline schema visitors.
#include SCPP_PACKET_UNIT
#include <scpp/json/encode_fields.hpp>
#include <scpp/json/decode_record.hpp>
#include <cstdlib>
#include <string>
#include <string_view>
#include <type_traits>

namespace scpp_scalar {
int64_t fn_forwardedPacketLine(scpp::exception&, int64_t);
int64_t fn_forwardedTextLine(scpp::exception&, int64_t);
int64_t fn_snapshot(scpp::string&);
void fn_growNullable(scpp::nullable_vector_string&);
// Only the native API accepts result references. Exercise all three live
// payloads, the error and both sentinel states independently of source take.
template<class Carrier>
void growChecked(Carrier& slot) { slot.checked_ref().resize(scpp::int64{2}, scpp::string{"x"}); }

}

static unsigned copies;
extern "C" void __real__ZN4scpp12vector_int64C1ERKS0_(void*, const void*);
extern "C" void* __real__ZN4scpp12vector_int64aSERKS0_(void*, const void*);
extern "C" void __wrap__ZN4scpp12vector_int64C1ERKS0_(void* dest, const void* src) {
    ++copies;
    __real__ZN4scpp12vector_int64C1ERKS0_(dest, src);
}
extern "C" void* __wrap__ZN4scpp12vector_int64aSERKS0_(void* dest, const void* src) {
    ++copies;
    return __real__ZN4scpp12vector_int64aSERKS0_(dest, src);
}

// A second provider proves that the generated method only uses the Decoder contract.
class VersionReader final : public scpp::Decoder {
    int field = 0;
    int element = 0;
public:
    void begin_object() override {}
    bool next_field() override { return ++field <= 2; }
    std::string_view field_name() override { return field == 1 ? "version" : "data"; }
    scpp::int64 read_integer() override { return field == 1 ? 6 : element; }
    void begin_array() override { element = 0; }
    bool next_element() override { return ++element <= 2; }
    bool read_boolean() override { reject("bool"); }
    scpp::string read_string() override { return scpp::string(element == 1 ? "first" : "second"); }
    [[noreturn]] void reject(const char* why) override { throw std::runtime_error(why); }
};

// Capture the generated traversal independently of JSON punctuation and escaping.
class PacketEvents final : public scpp::Encoder {
public:
    std::string events;
    void begin_object() override { events += "object "; }
    void end_object() override { events += "end "; }
    void field(std::string_view name) override { events += name; events += ' '; }
    void begin_array() override { events += "array "; }
    void end_array() override { events += "end "; }
    void write(scpp::int64 value) override { events += std::to_string(value) + ' '; }
    void write_null() override { std::abort(); }
    void write(scpp::bool_t) override { std::abort(); }
    void write(const scpp::dynamic&) override { std::abort(); }
    void write(scpp::float64) override { std::abort(); }
    void write(const scpp::mixed&) override { std::abort(); }
    void write(const scpp::nullable_bool_t&) override { std::abort(); }
    void write(const scpp::nullable_float64&) override { std::abort(); }
    void write(const scpp::nullable_int64&) override { std::abort(); }
    void write(const scpp::nullable_string&) override { std::abort(); }
    void write(const scpp::string&) override { std::abort(); }
};

// Count allocations only from the last emitted value until encode_fields returns.
static bool counting;
static std::size_t allocations;
extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __wrap__Znwm(std::size_t size) {
    if (counting) ++allocations;
    return __real__Znwm(size);
}

static bool check_publication(std::size_t bytes) {
    std::string expected(bytes - 2, 'x');
    scpp::string input(expected.data(), static_cast<scpp::int64>(expected.size()));
    expected = '"' + expected + '"';
    allocations = 0;
    auto encoded = scpp::json::encode_fields(&input, [](const void* value, scpp::Encoder& out) {
        out.write(*static_cast<const scpp::string*>(value));
        counting = true;
    });
    counting = false;
    const bool small = bytes <= scpp::string::inline_capacity;
    // One result carrier, plus the runtime string storage object for long output.
    if (allocations != (small ? 1u : 2u) || !encoded.has_value()) return false;
    auto value = encoded.value();
    return value.is_inline() == small && std::string_view(value.data(), value.size()) == expected;
}

static_assert(!std::is_copy_assignable_v<scpp::result_vector_string::writable_borrow>);

template<class Carrier>
static bool checked_growth(Carrier& slot, void (*grow)(Carrier&), bool present) {
    try {
        grow(slot);
        return present && slot.checked_ref().size() == 2;
    } catch (const std::runtime_error& error) {
        return !present && std::string_view(error.what()) == "carrier_no_value";
    }
}

int main() {
    for (auto forward : {scpp_scalar::fn_forwardedPacketLine, scpp_scalar::fn_forwardedTextLine}) {
        scpp::exception problem{scpp::string{"expected"}, scpp::int64{37}};
        if (forward(problem, 1) != 37) return 61;
        try { (void)forward(problem, 0); return 62; }
        catch (const std::invalid_argument& e) {
            if (std::string_view(e.what()) != "result_requires_real_error") return 63;
        }
    }
    scpp::nullable_vector_string empty;
    scpp::nullable_vector_string present{scpp::vector_string{}};
    scpp::result_vector_string success;
    scpp::result_or_false_vector_string falseable{scpp::vector_string{}};
    scpp::result_or_bool_vector_string boolean{scpp::vector_string{}};
    auto failed = scpp_scalar::decode_json_r_Packet(scpp::string{"{"});
    scpp::result_vector_string error(failed.error());
    auto no = scpp::result_or_false_vector_string::from_false();
    auto yes = scpp::result_or_bool_vector_string::from_true();
    if (!checked_growth(empty, scpp_scalar::fn_growNullable, false) || !checked_growth(present, scpp_scalar::fn_growNullable, true)
        || !checked_growth(success, scpp_scalar::growChecked, true) || !checked_growth(error, scpp_scalar::growChecked, false)
        || !checked_growth(falseable, scpp_scalar::growChecked, true) || !checked_growth(no, scpp_scalar::growChecked, false)
        || !checked_growth(boolean, scpp_scalar::growChecked, true) || !checked_growth(yes, scpp_scalar::growChecked, false)) return 58;
    for (auto check : {scpp_scalar::fn_failedLeft, scpp_scalar::fn_failedRight, scpp_scalar::fn_failedInverse}) {
        try { (void)check(); return 60; }
        catch (const std::runtime_error& e) {
            if (std::string_view(e.what()) != "carrier_no_value") return 67;
        }
    }
    if (const auto status = scpp_scalar::entry()) return status;
    for (auto bytes : {21u, 22u, 23u, 65536u})
        if (!check_publication(bytes)) return 47;
    scpp::string input(R"({"version":9,"data":[1,2,3,4]})");
    auto snapshot_error = scpp::json::read_record(input, &input, [](void* alias, scpp::Decoder& decoder) {
        static_cast<scpp::string*>(alias)->clear();
        auto packet = scpp_scalar::decode_r_Packet(decoder);
        if (packet.value.f_version != 9 || packet.value.f_data.size() != 4 || packet.value.f_data.at(3) != 4) std::abort();
    });
    if (snapshot_error.has_error()) return 55;
    // The owning callback may replace the source before decoding a full prefix and its escape.
    const std::string prefix(4095, 'x');
    const std::string document = R"({"text":")" + prefix + R"(\u0000"})";
    scpp::string wire(document.c_str());
    struct StringRead { scpp::string& wire; scpp::string decoded; } string_read{wire, {}};
    auto string_error = scpp::json::read_record(wire, &string_read, [](void* context, scpp::Decoder& decoder) {
        auto& state = *static_cast<StringRead*>(context);
        state.wire.clear();
        decoder.begin_object();
        if (!decoder.next_field() || decoder.field_name() != "text") std::abort();
        state.decoded = decoder.read_string();
        if (decoder.next_field()) std::abort();
    });
    if (string_error.has_error() || string_read.decoded.size() != 4096
        || std::string_view(string_read.decoded.data(), 4095) != prefix || string_read.decoded.data()[4095] != 0) return 56;
    VersionReader reader;
    auto decoded = scpp_scalar::decode_r_Packet(reader);
    if (decoded.value.f_version != 6 || decoded.value.f_data.size() != 2 || decoded.value.f_data.at(1) != 2) return 38;
    scpp::vector_string words;
    reader.read_strings(words);
    if (words.size() != 2 || words.at(0) != scpp::string("first") || words.at(1) != scpp::string("second")) return 54;
    auto bad = scpp_scalar::decode_json_r_Packet(scpp::string{R"({"data":[10,false,30]})"});
    if (bad.has_value()) return 30;
    auto message = bad.error().get_message();
    if (std::string_view(message.data(), message.size()).find(R"($["data"][1])") == std::string_view::npos) return 31;
    // A duplicate is diagnosed at the second opening quote, even before a missing colon.
    auto duplicate = scpp_scalar::decode_json_r_Packet(scpp::string{R"({"data":[],"\u0064ata" 42})"});
    if (duplicate.has_value()) return 50;
    auto diagnostic = duplicate.error().get_message();
    if (std::string_view(diagnostic.data(), diagnostic.size()) !=
        R"(: byte 11 at $["\u0064ata"]: duplicate object key "\u0064ata")") return 51;
    auto saved = scpp_scalar::decode_json_r_Packet(scpp::string{R"({"data":[3,4]})"});
    PacketEvents encoder;
    scpp_scalar::scpp_export_result_string_r_Packet_abi::visit_r_Packet(saved->value, encoder);
    if (encoder.events != "object data array 3 4 end version 1 end ") return 44;
    auto failure = scpp_scalar::fn_encodeLate();
    if (failure.has_value() || !failure.has_error()) return 45;
    auto detail = failure.error().get_message();
    if (std::string_view(detail.data(), detail.size()) != "json_encode: non-finite float is not supported") return 46;
    if (copies != 0) return 32;
    scpp::string snapshot_input{R"({"data":[3,4]})"};
    if (scpp_scalar::fn_snapshot(snapshot_input) != 3 || copies != 1) return 33;
    auto copy = saved->value;
    copy.f_data.append(5);
    if (copies != 2 || saved->value.f_data.size() != 2 || copy.f_data.size() != 3) return 34;
    return 0;
}
