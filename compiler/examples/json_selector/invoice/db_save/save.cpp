#include "model.cpp"
#include "invoice_catalog.hpp"
#include <cstdlib>

#include <sqlite3.h>
#include <stdexcept>
#include <string>
#include <array>

using Item = App::scpp_records::InvoiceItemData;
using Invoice = App::scpp_records::InvoiceData;
namespace catalog = App::selectors::catalog_invoice;
using namespace App::selected;
using ORM_column = attribute<App::scpp_records::ORM_column>;
using ORM_table = attribute<App::scpp_records::ORM_table>;
using ORM_has_many = attribute<App::scpp_records::ORM_has_many>;

const property* other_items();

// Fixture table and column names come from trusted compile-time declarations.
static std::string quoted(std::string_view name) {
    std::string result = "\"";
    for (char c : name) {
        if (c == '"') result += '"';
        result += c;
    }
    return result + '"';
}

static void check_sql(int rc, sqlite3* db) {
    if (rc != SQLITE_OK) throw std::runtime_error(sqlite3_errmsg(db));
}

class DbSaveConsumer final : public visitor {
    sqlite3* db;
    sqlite3_stmt* insert = nullptr;
    std::array<int, reflection<Item>::properties.size()> parameters{};
    scpp::int64 parent_id = 0;
    bool item_open = false;

    int parameter(location l) const {
        if (!item_open || !l.field) throw std::logic_error("unexpected item field");
        return parameters.at(l.field->slot);
    }

public:
    explicit DbSaveConsumer(sqlite3* db) : db(db) {
        constexpr auto& items = reflect<Invoice>().property_Items;
        static_assert(&items == reflection<Invoice>::properties.back());
        if (&items != other_items()) throw std::logic_error("field identity differs between translation units");
        const auto* relation = items.attributes.get<ORM_has_many>();
        const auto* table = reflect<Item>().attributes.get<ORM_table>();
        if (!relation || !table) throw std::logic_error("missing relationship mapping");
        std::string columns = quoted(relation->foreign_key), values = "?";
        int next = 2;
        for (std::size_t i = 0; i < parameters.size(); ++i) {
            if (const auto* column = reflection<Item>::properties[i]->attributes.get<ORM_column>()) {
                columns += "," + quoted(column->name);
                values += ",?";
                parameters[i] = next++;
            }
        }
        auto sql = "INSERT INTO " + quoted(table->name) + "(" + columns + ") VALUES(" + values + ")";
        check_sql(sqlite3_prepare_v2(db, sql.c_str(), -1, &insert, nullptr), db);
    }
    DbSaveConsumer(const DbSaveConsumer&) = delete;
    ~DbSaveConsumer() { sqlite3_finalize(insert); }

    void save(const Invoice& invoice) {
        parent_id = invoice.Id;
        catalog::visit(invoice, catalog::selection::use_items, *this);
    }
    void begin_sequence(location l,scpp::int64) override {
        if (l.field != &reflect<Invoice>().property_Items) throw std::logic_error("unexpected relation");
    }
    void end_sequence() override {}
    void begin_object(location l,std::string_view,const void*) override {
        if (!l.field) return;
        if (l.field != &reflect<Invoice>().property_Items || l.index < 0 || item_open)
            throw std::logic_error("unexpected item");
        item_open = true;
        check_sql(sqlite3_bind_int64(insert,1,parent_id),db);
    }
    void end_object() override {
        if (!item_open) return;
        if (sqlite3_step(insert) != SQLITE_DONE) throw std::runtime_error(sqlite3_errmsg(db));
        check_sql(sqlite3_reset(insert),db);
        check_sql(sqlite3_clear_bindings(insert),db);
        item_open = false;
    }
    void scalar(location l,const scpp::string& value) override {
        check_sql(sqlite3_bind_text64(insert,parameter(l),value.data(),value.size(),SQLITE_TRANSIENT,SQLITE_UTF8),db);
    }
    void scalar(location l,scpp::int64 value) override {
        check_sql(sqlite3_bind_int64(insert,parameter(l),value),db);
    }
    void absent(location) override { throw std::logic_error("unexpected null"); }
    void scalar(location,std::uint64_t) override { throw std::logic_error("unexpected uint"); }
    void scalar(location,double) override { throw std::logic_error("unexpected float"); }
    void scalar(location,bool) override { throw std::logic_error("unexpected bool"); }
};

int main(int argc,char** argv) {
    if (argc != 2) return 2;
    sqlite3* db = nullptr;
    if (sqlite3_open(argv[1], &db) != SQLITE_OK) return 1;
    {
        DbSaveConsumer writer(db);
        auto first = App::make_invoice_(101,2);
        auto empty = App::make_invoice_(202,0);
        auto last = App::make_invoice_(303,1);
        last->Items.append(first->Items.at(1));
        writer.save(*first.operator->());
        writer.save(*empty.operator->());
        writer.save(*last.operator->());
    }
    return sqlite3_close(db);
}
