#include "packet.cpp"
#include <cassert>
#include <optional>
#include <stdexcept>
#include <string_view>

using namespace scpp_scalar;

template<class Box>
void decode(const Box& box, std::optional<decoded_r_Packet>& out) {
    box.with_decoder(&out, [](void* slot, scpp::Decoder& reader) {
        static_cast<std::optional<decoded_r_Packet>*>(slot)->emplace(decode_r_Packet(reader));
    });
}

template<class Box>
void check(Box (*export_packet)(r_Packet&)) {
    using scpp::int64;
    const scpp::string data{"data"}, id{"id"};
    scpp::vector_int64 values;
    for (int64 n : {2, 4, 6}) values.append(n);
    auto source = decoded_r_Packet(r_Packet{std::move(values), 3, 9});
    auto snapshot = decoded_r_Packet(r_Packet{source.value});
    auto boxed = export_packet(snapshot.value);
    std::optional<decoded_r_Packet> full;
    decode(boxed, full);
    assert(full->value.f_version == 9 && full->value.f_id == 3 && full->value.f_data.size() == 3 && full->value.f_data.at(1) == 4);

    auto envelope = Box::container();
    envelope.set(scpp::string{"packet"}, boxed);
    const auto nested_before = g_Q_6_Packet_member_5_drops;
    envelope.with_decoder(nullptr, [](void*, scpp::Decoder& reader) {
        const auto nested = decode_r_Envelope(reader);
        assert(nested.value.f_packet.f_version == 9 && nested.value.f_packet.f_data.at(1) == 4);
    });
    assert(g_Q_6_Packet_member_5_drops == nested_before + 1);

    envelope.set(scpp::string{"unknown"}, Box::from_integer(int64{1}));
    try {
        envelope.with_decoder(nullptr, [](void*, scpp::Decoder& reader) {
            (void)decode_r_Envelope(reader);
        });
        assert(false);
    } catch (const std::invalid_argument& error) {
        assert(std::string_view(error.what()).find("unknown field") != std::string_view::npos);
    }
    assert(g_Q_6_Packet_member_5_drops == nested_before + 2);

    auto reversed = Box::container();
    reversed.set(id, boxed.read(id));
    reversed.set(data, boxed.read(data));
    std::optional<decoded_r_Packet> restored;
    decode(reversed, restored);
    assert(restored->value.f_id == 3 && restored->value.f_version == 7);
    auto list = reversed.read(data);
    list.set(int64{1}, Box::from_integer(int64{99}));
    reversed.set(data, list);
    source.value.f_data.clear();
    assert(reversed.read(data).read(int64{1}).get_integer() == 99);
    assert(restored->value.f_data.size() == 3 && restored->value.f_data.at(0) == 2 && restored->value.f_data.at(1) == 4 && restored->value.f_data.at(2) == 6);
    restored->value.f_data.set(int64{0}, 8);
    assert(reversed.read(data).read(int64{0}).get_integer() == 2);

    list.set(int64{1}, Box::from_string(scpp::string{"bad"}));
    reversed.set(data, list);
    const auto drops = g_Q_6_Packet_member_5_drops;
    std::optional<decoded_r_Packet> failed;
    try {
        decode(reversed, failed);
        assert(false);
    } catch (const std::invalid_argument& error) {
        assert(std::string_view(error.what()) == "$.data[1]: expected integer");
    }
    assert(!failed && g_Q_6_Packet_member_5_drops == drops);
    restored.reset();
    assert(g_Q_6_Packet_member_5_drops == drops + 1);
}

int main() {
    check(fn_exportMixed);
    check(fn_exportDynamic);
}
