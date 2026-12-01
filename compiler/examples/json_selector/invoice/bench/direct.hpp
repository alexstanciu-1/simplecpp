#include <scpp/json/encode_fields.hpp>
static auto encode(const Invoice& invoice, Selection selection) {
    struct Input { const Invoice& invoice; Selection selection; } input{invoice, selection};
    return scpp::json::encode_fields(&input, [](const void* data, scpp::Encoder& out) {
        const auto& [v, s] = *static_cast<const Input*>(data);
        out.begin_object();
        out.field("Id"); out.write(v.Id);
        if (s != Selection::id) {
            out.field("Number"); out.write(v.Number);
            out.field("CustomerName"); out.write(v.CustomerName);
            out.field("Currency"); out.write(v.Currency);
            out.field("BillingEmail"); out.write(v.BillingEmail);
            out.field("PaymentTerms"); out.write(v.PaymentTerms);
            out.field("Paid"); out.write(v.Paid);
            if (s == Selection::recursive) {
                out.field("RecipientIds"); out.sequence(v.RecipientIds.size());
                for (scpp::int64 i=0; i<v.RecipientIds.size(); ++i)
                    out.write(v.RecipientIds.at(i));
                out.end_array();
            }
            out.field("DeliveryNote");
            if (v.DeliveryNote) {
                out.begin_object();
                if (s == Selection::recursive) {
                    out.field("Text"); out.write(v.DeliveryNote->Text);
                    out.field("Carrier"); out.write(v.DeliveryNote->Carrier);
                }
                out.end_object();
            } else out.write_null();
            if (s == Selection::recursive) {
                out.field("Items"); out.sequence(v.Items.size());
                for (scpp::int64 i=0; i<v.Items.size(); ++i) {
                    const auto& item=v.Items.scpp_escape_read_slot(i);
                    out.begin_object();
                    out.field("Description"); out.write(item->Description);
                    out.field("Quantity"); out.write(item->Quantity);
                    out.field("UnitPrice"); out.write(item->UnitPrice);
                    out.field("SKU"); out.write(item->SKU);
                    out.field("Warehouse"); out.write(item->Warehouse);
                    out.end_object();
                }
                out.end_array();
            }
        }
        out.end_object();
    });
}
