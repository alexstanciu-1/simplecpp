#include "model.cpp"
#include "invoice_catalog.hpp"
#include "reflection.hpp"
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

namespace metadata = App::metadata::module_billing;

struct ItemMapping final : metadata_visitor {
    const property* items = nullptr;
    const ORM_table* table = nullptr;
    const ORM_has_many* relation = nullptr;
    bool in_item = false;
    std::array<int, reflection<Item>::properties.size()> parameters{};
    std::string columns, values;
    int next = 2;

    void begin_model(const model_descriptor& model, attribute_set attrs) override {
        in_item = &model == &metadata::model_of<Item>;
        if (in_item) table = attrs.get<ORM_table>();
    }
    void member(const schema_property& member, attribute_set attrs) override {
        if (member.field == &reflect<Invoice>().property_Items) {
            items = member.field;
            relation = attrs.get<ORM_has_many>();
            target = member.target;
        } else if (const auto* column = attrs.get<ORM_column>()) {
            if (!in_item)
                return;
            columns += "," + quoted(column->name);
            values += ",?";
            parameters.at(member.field->slot) = next++;
        }
    }
    void end_model() override {}
    const model_descriptor* target = nullptr;
};

class DbSaveConsumer final : public visitor {
    sqlite3* db;
    sqlite3_stmt* insert = nullptr;
    ItemMapping mapping;
    scpp::int64 parent_id = 0;
    bool item_open = false;

    int parameter(location l) const {
        if (!item_open || !l.field) throw std::logic_error("unexpected item field");
        return mapping.parameters.at(l.field->slot);
    }

public:
    explicit DbSaveConsumer(sqlite3* db) : db(db) {
        metadata::group_orm::visit(mapping);
        if (!mapping.items || mapping.items != other_items() || !mapping.table || !mapping.relation ||
            mapping.target != &metadata::model_of<Item> || mapping.next != 4)
            throw std::logic_error("incomplete reflected item mapping");
        auto sql = "INSERT INTO " + quoted(mapping.table->name) + "(" + quoted(mapping.relation->foreign_key)
            + mapping.columns + ") VALUES(?" + mapping.values + ")";
        check_sql(sqlite3_prepare_v2(db, sql.c_str(), -1, &insert, nullptr), db);
    }
    DbSaveConsumer(const DbSaveConsumer&) = delete;
    ~DbSaveConsumer() { sqlite3_finalize(insert); }

    void save(const Invoice& invoice) {
        parent_id = invoice.Id;
        catalog::visit(invoice, catalog::selection::use_items, *this);
    }
    void begin_sequence(location l,scpp::int64) override {
        if (l.field != mapping.items) throw std::logic_error("unexpected relation");
    }
    void end_sequence() override {}
    void begin_object(location l,std::string_view,const void*) override {
        if (!l.field) return;
        if (l.field != mapping.items || l.index < 0 || item_open)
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
