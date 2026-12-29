#include "model.cpp"
#include "picked.hpp"
#include <cstdio>
#include <stdexcept>
#include <utility>
#include <vector>

namespace codec = scpp_ir::selectors::catalog_picked;
namespace selected = App::selected;

static void text(std::string_view value) {
    if (!value.empty()) std::fwrite(value.data(), 1, value.size(), stdout);
}
static void counted(const scpp::string& value) {
    std::printf("%lld:", static_cast<long long>(value.size()));
    if (value.size()) std::fwrite(value.data(), 1, value.size(), stdout);
}
static void word(scpp::int64 value) { std::printf("%lld", static_cast<long long>(value)); }
static void flag(bool value) { text(value ? "true" : "false"); }

class Trace final : public selected::visitor {
    static void event(std::string_view kind, selected::location location) {
        text(kind); text(":");
        if (location.field) text(location.field->name);
        text(":"); word(location.index); text(":");
    }
public:
    void begin_object(selected::location location, std::string_view name, const void*) override {
        event("O", location); text(name); text("\n");
    }
    void end_object() override { text("o\n"); }
    void begin_sequence(selected::location location, scpp::int64 length) override {
        event("Q", location); word(length); text("\n");
    }
    void end_sequence() override { text("q\n"); }
    void absent(selected::location) override { throw std::logic_error("Unexpected absent Customer field"); }
    void scalar(selected::location location, bool value) override {
        event("B", location); flag(value); text("\n");
    }
    void scalar(selected::location location, scpp::int64 value) override {
        event("I", location); word(value); text("\n");
    }
    void scalar(selected::location, std::uint64_t) override { throw std::logic_error("Unexpected unsigned Customer field"); }
    void scalar(selected::location, double) override { throw std::logic_error("Unexpected floating Customer field"); }
    void scalar(selected::location location, const scpp::string& value) override {
        event("S", location); counted(value); text("\n");
    }
};

struct Identities {
    std::vector<std::pair<std::string_view, const void*>> occurrences;
    std::size_t fail_at{};
    std::size_t calls{};

    static std::optional<scpp::int64> read(void* input, std::string_view model, const void* value) {
        auto& self = *static_cast<Identities*>(input);
        if (++self.calls == self.fail_at) throw std::runtime_error("row rejected");
        self.occurrences.emplace_back(model, value);
        return std::nullopt;
    }
};

static void dump(const selected::row_batch& batch) {
    for (const auto& row : batch.rows) {
        text("R:"); word(row.root_id); text(":"); word(row.parent); text(":"); word(row.index);
        text(":"); text(row.relationship); text(":"); text(row.model);
        if (row.source_id) throw std::logic_error("Unexpected source ID");
        text(":absent\n");
    }
    for (const auto& cell : batch.cells) {
        text("C:"); word(cell.row); text(":"); word(cell.index); text(":"); text(cell.field); text(":");
        if (const auto* v = std::get_if<scpp::int64>(&cell.value)) { text("I:"); word(*v); }
        else if (const auto* v = std::get_if<bool>(&cell.value)) { text("B:"); flag(*v); }
        else if (const auto* v = std::get_if<scpp::string>(&cell.value)) { text("S:"); counted(*v); }
        else throw std::logic_error("Unexpected Customer cell type");
        text("\n");
    }
    for (const auto& sequence : batch.sequences) {
        text("L:"); word(sequence.row); text(":"); text(sequence.field); text(":");
        word(sequence.size); text("\n");
    }
}

int main(int argc, char** argv) {
    if (argc != 3) return 2;
    auto mode = std::string_view(argv[1]);
    selected::row_batch batch;
    {
        auto wire = std::string_view(argv[2]);
        auto input = scpp_scalar::decode_json_r_Customer(scpp::string{wire.data(), static_cast<scpp::int64>(wire.size())});
        if (!input.has_value()) return 3;
        const auto* model = static_cast<const codec::model*>(static_cast<const void*>(&input->value));
        if (mode == "trace") {
            Trace visitor;
            codec::visit(model, visitor);
            return 0;
        }
        Identities observed;
        codec::bind_rows(model, 17, batch, {&observed, Identities::read});
        const auto first = observed.occurrences;
        if (first.size() < 3 || (first.size() >= 5 && first[3].second == first[4].second)) return 4;
        if (mode == "prior") {
            // The batch alone retains its contents past the model's scope.
        } else if (mode == "fail") {
            observed.calls = 0;
            observed.fail_at = 4;
            try {
                codec::bind_rows(model, 29, batch, {&observed, Identities::read});
                return 5;
            } catch (const std::runtime_error& error) {
                if (std::string_view(error.what()) != "row rejected") return 6;
                text("row rejected\n");
            }
        } else {
            observed.occurrences.clear();
            codec::bind_rows(model, 29, batch, {&observed, Identities::read});
            if (first != observed.occurrences) return 7;
        }
    }
    dump(batch);
}
