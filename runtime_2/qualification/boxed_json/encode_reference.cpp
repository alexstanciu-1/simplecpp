#include <scpp/json.hpp>
#include <limits>
#include <iostream>
#include <string_view>

static void print(const scpp::string& value) {
    std::cout.write(value.data(),value.size());
}
template<class Box>
static void encode(const Box& box) {
    const auto encoded=scpp::json::encode(box);
    if (encoded.has_value()) print(encoded.value());
    else {
        const auto error=encoded.error();
        print(error.get_message());
        std::cout << '|';
        print(error.get_file());
        std::cout << '|' << error.get_line() << "|prior-owned output";
    }
}
template<class Box>
static int run(std::string_view mode, const char* text) {
    if (mode=="float") {
        encode(Box::from_floating(std::numeric_limits<double>::infinity()));
        return 0;
    }
    if (mode=="tuple") {
        Box values[1]{Box::from_integer(scpp::int64{0LL})};
        encode(Box::from_tuple(values, scpp::int64{1LL}));
        return 0;
    }
    if (mode=="ordinary-alias" || mode=="keyed-history-alias") {
        auto box=Box::container();
        box.set(scpp::int64{0LL},Box::from_integer(scpp::int64{90LL}));
        auto alias=box;
        alias.set(scpp::int64{2LL},Box::from_integer(scpp::int64{10LL}));
        if (mode=="keyed-history-alias") alias.remove(scpp::int64{2LL});
        encode(box);
        std::cout << '|';
        encode(alias);
        return 0;
    }
    if (mode=="sparse" || mode=="keyed-history" || mode=="dense" || mode=="ordinary-clear") {
        auto box=Box::container();
        box.set(scpp::int64{0LL},Box::from_integer(scpp::int64{90LL}));
        if (mode!="dense") box.set(scpp::int64{2LL},Box::from_integer(scpp::int64{10LL}));
        if (mode=="keyed-history") box.remove(scpp::int64{2LL});
        if (mode=="ordinary-clear") box.clear();
        encode(box);
        return 0;
    }
    Box box;
    if constexpr (std::is_same_v<Box,scpp::mixed>) box=scpp::json::decode_mixed(scpp::string{text}).value();
    else box=scpp::json::decode(scpp::string{text}).value();
    if (mode=="cycle") {
        box.set(scpp::string{"self"},box);
        encode(box);
        box.set(scpp::string{"self"},Box{});
    } else if (mode=="alias") {
        auto child=Box::container();
        child.append(Box::from_string(scpp::string{"owned shared nested item long enough"}));
        box.set(scpp::string{"a"},child);
        box.set(scpp::string{"b"},child);
        encode(box);
    } else if (mode=="clear") {
        box.clear();
        encode(box);
    } else if (mode=="selfalias") {
        auto alias=box;
        alias.set(scpp::string{"changed"}, Box::from_integer(scpp::int64{17LL}));
        encode(box);
        std::cout << '|';
        encode(alias);
    } else if (mode=="raw") {
        char bytes[]={char(255),char(0),char(31),'/'};
        encode(Box::from_string(scpp::string{bytes,scpp::int64{4LL}}));
    } else encode(box);
    return 0;
}
int main(int argc, char** argv) {
    if (argc != 4) return 2;
    if (std::string_view(argv[1])=="mixed") return run<scpp::mixed>(argv[2],argv[3]);
    return run<scpp::dynamic>(argv[2],argv[3]);
}
