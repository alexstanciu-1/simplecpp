#include "model.cpp"
#include "selected.hpp"
#include <cassert>
#include <cstdio>

namespace codec = App::selectors::catalog_customer;
constexpr auto picked = codec::selection::use_picked;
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
    auto customer = App::scpp_records::Customer::scpp_escape_from_data(7, {}, false, {}, {}, {});
    customer.Active = true;
    customer.Address.City.Name = text("Paris");
    customer.Codes.append(3);
    customer.Towns.append(customer.Address.City);
    customer.Orders.append(99);
    auto full = codec::encode(customer).value();
    auto nominal = codec::decode(full);
    assert(nominal.has_value() && nominal.value().Orders.at(0)==99);
    auto encoded = codec::encode<picked>(customer).value();
    assert(bytes(encoded)==R"({"Id":7,"Address":{"City":{"Name":"Paris"}},"Active":true,"Codes":[3],"Towns":[{"Name":"Paris"}]})");
    auto result = codec::decode<picked>(text(R"({"Orders":[{"unused":[null,false,2.5]}],"Address":{"City":{"Population":10,"Name":"Montr\u00e9al"}},"Towns":[{"Population":100,"Name":"Oslo"}],"Codes":[4,9],"Active":true,"Id":0})"));
    static_assert(!has_orders<typename decltype(result)::value_type>);
    assert(result && result->Id==0 && result->Active==true && bytes(*result->Address->City->Name)=="Montréal");
    assert((*result->Codes==std::vector<scpp::int64>{4,9}) && bytes(*result->Towns->at(0).Name)=="Oslo");
    assert(!codec::decode<picked>(text(R"({"Id":3})"))->Codes);
    auto rejects=[](std::string_view input,std::string_view path) {
        auto error=codec::decode<picked>(text(input));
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
        auto output=codec::decode<picked>(input);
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
