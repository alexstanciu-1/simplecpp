#include "model.cpp"
#include "picked.hpp"
#include <cassert>
#include <cstdio>

namespace codec = scpp_ir::selectors::catalog_picked;
using scpp_scalar::decode_json_r_Customer;
using scpp_scalar::encode_json_r_Customer;
using scpp_scalar::r_Customer;

// The selector borrows the nominal record for the duration of a call.
template<class Model>
const Model* borrow(const r_Customer& record) {
    return static_cast<const Model*>(static_cast<const void*>(&record));
}

static bool counting = false;
static std::size_t allocations = 0;
extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __wrap__Znwm(std::size_t size) {
    if (counting) ++allocations;
    return __real__Znwm(size);
}
static scpp::string text(std::string_view s) {
    return scpp::string{s.data(),static_cast<scpp::int64>(s.size())};
}
static std::string_view bytes(const scpp::string& s) {
    return {s.data(),static_cast<std::size_t>(s.size())};
}
template<class T> concept has_orders = requires(T v) { v.Orders; };

int main() {
    auto customer = decode_json_r_Customer(text(R"({"Id":7,"Address":{"City":{"Name":"Paris","Population":10}},"Active":true,"Codes":[3],"Orders":[99],"Towns":[{"Name":"Paris","Population":11}]})")).value();
    auto full = encode_json_r_Customer(customer.value).value();
    assert(bytes(full)==R"({"Id":7,"Address":{"City":{"Name":"Paris","Population":10}},"Active":true,"Codes":[3],"Orders":[99],"Towns":[{"Name":"Paris","Population":11}]})");
    auto nominal = decode_json_r_Customer(full);
    assert(nominal.has_value() && nominal->value.f_Orders.at(0)==99);
    assert(nominal->value.f_Address.f_City.f_Population==10);
    auto& town = scpp_ir::sequence_slot<scpp_scalar::r_Town>(nominal->value.f_Towns, 0);
    assert(bytes(town.f_Name)=="Paris" && town.f_Population==11);
    auto malformed = decode_json_r_Customer(text(R"({"Id":7,"Towns":[{"Name":"Paris"},{"Population":false}]})"));
    assert(!malformed && bytes(malformed.error().get_message()).find("Population")!=std::string_view::npos);
    assert(!decode_json_r_Customer(text("{}")));
    auto encoded = codec::encode_selected(borrow<codec::model>(customer.value)).value();
    assert(bytes(encoded)==R"({"Id":7,"Address":{"City":{"Name":"Paris"}},"Active":true,"Codes":[3],"Towns":[{"Name":"Paris"}]})");
    auto result = codec::decode_selected(text(R"({"Orders":[{"unused":[null,false,2.5]}],"Address":{"City":{"Population":10,"Name":"Montr\u00e9al"}},"Towns":[{"Population":100,"Name":"Oslo"}],"Codes":[4,9],"Active":true,"Id":0})"));
    static_assert(!has_orders<typename decltype(result)::value_type>);
    assert(result && result->Id==0 && result->Active==true && bytes(*result->Address->City->Name)=="Montréal");
    assert((*result->Codes==std::vector<scpp::int64>{4,9}) && bytes(*result->Towns->at(0).Name)=="Oslo");
    assert(!codec::decode_selected(text(R"({"Id":3})"))->Codes);
    auto rejects=[](std::string_view input,std::string_view path) {
        auto error=codec::decode_selected(text(input));
        assert(!error);
        auto message=error.error().get_message();
        assert(bytes(message).find(path)!=std::string_view::npos);
    };
    rejects(R"({"Codes":[false]})",R"($["Codes"][0])");
    rejects(R"({"Orders":[1,]})",R"($["Orders"][1])");
    rejects(R"({"Orders":{"a":1,"a":2}})",R"($["Orders"]["a"])");
    rejects(R"({"Id":1,"Id":2})",R"($["Id"])");
    rejects(R"({"Id":3} false)","trailing non-whitespace");
    rejects("{}","missing required field: Id");
    std::string wire = R"({"Id":7,"Codes":[0)";
    for (int i=1;i<4096;++i) wire+=",0";
    wire+="]}";
    auto count=[](const scpp::string& input,bool materialized) {
        allocations=0;
        counting=true;
        auto output=codec::decode_selected(input);
        counting=false;
        assert(output && (materialized ? output->Codes->size()==4096 : !output->Codes));
        return allocations;
    };
    auto kept=count(text(wire),true);
    wire.replace(wire.find("Codes"),5,"Orders");
    auto skipped=count(text(wire),false);
    assert(skipped<kept);
    std::printf("4096 integers, allocations: selected=%zu skipped=%zu\n",kept,skipped);
}
