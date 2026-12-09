#include "writer.hpp"
#include "writer.hpp"
#include <cassert>
namespace invoice = sales::orm::selectors::catalog_invoice;
using namespace App::selected;

int main() {
    auto owner = sales::orm::sample_invoice_();
    auto& value = *owner.operator->();
    auto choice = invoice::selection::use_full;
    row_batch batch;
    auto item = value.Items.at(0);
    assert(item.operator->() == value.Items.at(1).operator->());
    struct identities { const void* invoice; const void* note; const void* item; };
    identities addresses{&value, value.DeliveryNote.operator->(), item.operator->()};
    identity_reader identity{&addresses, [](void* context, std::string_view model, const void* object) -> std::optional<scpp::int64> {
        const auto& expected = *static_cast<const identities*>(context);
        if (model == "InvoiceData") { assert(object == expected.invoice); return 71; }
        if (model == "DeliveryNoteData") { assert(object == expected.note); return 72; }
        assert(model == "InvoiceItemData" && object == expected.item);
        return 73;
    }};
    invoice::bind_rows(value,choice,317,batch,identity);
    assert(batch.rows.size()==4 && batch.rows[3].relationship=="Items" && batch.rows[3].index==1);
    assert(batch.rows[3].root_id==317 && batch.rows[3].parent==0);
    assert(batch.rows[0].source_id==71 && batch.rows[1].source_id==72 &&
           batch.rows[2].source_id==73 && batch.rows[3].source_id==73);
    assert(batch.sequences.size()==1 && batch.sequences[0].size==2);
    auto encoded=invoice::encode_selected(value,choice).value();
    assert((std::string_view{encoded.data(),static_cast<size_t>(encoded.size())}==
        R"({"Number":"N1","CustomerName":"Ada","DeliveryNote":{"Text":"Reception"},"Items":[{"Description":"Paper"},{"Description":"Paper"}]})"));
    auto shallow=invoice::encode_selected(value,invoice::selection::use_shallow).value();
    std::string_view shallow_text{shallow.data(),static_cast<size_t>(shallow.size())};
    assert(shallow_text.find(R"("DeliveryNote":{})")!=shallow_text.npos && shallow_text.find("Items")==shallow_text.npos);
    auto recursive=invoice::encode_selected(value,invoice::selection::use_recursive).value();
    std::string_view recursive_text{recursive.data(),static_cast<size_t>(recursive.size())};
    assert(recursive_text.find(R"("DeliveryNote":{"Text":"Reception"})")!=recursive_text.npos);
    assert(recursive_text.find(R"("RecipientIds":[])")!=recursive_text.npos);
    auto document=invoice::encode_selected<invoice::selection::use_recursive>(value).value();
    auto projected=invoice::decode_selected<invoice::selection::use_full>(document);
    assert(projected && projected->Number && projected->Items && projected->Items->size()==2);
    assert(projected->Items->at(1).Description->size()==5);
    auto read=[](std::string_view input) {
        return invoice::decode_selected<invoice::selection::use_shallow>(
            scpp::string{input.data(),static_cast<scpp::int64>(input.size())});
    };
    assert(!read(R"({"Items":[1,]})"));
    assert(!read(R"({"Items":[],"Items":[]})"));
    assert(!read(R"({"Typo":0})"));
    assert(!read(R"({"Number":"a"} false)"));
    auto partial=read(R"({"DeliveryNote":null,"Number":"N2","Items":[]})");
    assert(partial && !partial->Id && partial->DeliveryNote && !*partial->DeliveryNote);
    auto present=read(R"({"Id":0,"DeliveryNote":{"CarrierUnknown":true}})");
    assert(!present);
    present=read(R"({"Id":0,"DeliveryNote":{"Text":"Front"}})");
    assert(present && present->Id && present->Id->value()==0 && present->DeliveryNote->has_value());
    value.Number=scpp::string{"changed",7};
    const auto& saved=std::get<scpp::string>(batch.cells[0].value);
    assert((std::string_view{saved.data(),static_cast<size_t>(saved.size())}=="N1"));
    invoice::bind_rows(value,invoice::selection::use_narrow,83,batch);
    assert(batch.rows.size()==5 && batch.cells.size()==6 && batch.rows.back().root_id==83);

    identity_reader fail{{},[](void*,std::string_view model,const void*)->std::optional<scpp::int64>{
        if(model=="InvoiceItemData") throw std::runtime_error("identity unavailable");
        return 7;
    }};
    try { invoice::bind_rows(value,choice,901,batch,fail); return 1; }
    catch(const std::runtime_error&) {}
    assert(batch.rows.size()==5 && batch.cells.size()==6 && batch.sequences.size()==1);
}
