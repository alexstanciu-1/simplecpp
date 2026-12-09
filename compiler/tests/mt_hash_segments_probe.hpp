#pragma once
#include <scpp/hashes.hpp>
#include <scpp/vectors.hpp>
#include <cassert>
#include <stdexcept>
#include <string_view>

using Int = scpp::int64;
namespace scpp_scalar {
Int fn_record_hash();
scpp::vector_int64 fn_ordered_results(scpp::vector_int64&, scpp::hash_int64_int64&);
scpp::vector_int64 fn_repeated_results(scpp::vector_int64&, Int);
scpp::vector_int64 fn_hash_write_pair(scpp::hash_int64_int64&, scpp::hash_int64_int64&, Int);
scpp::vector_int64 fn_hash_write_read(scpp::hash_int64_int64&, scpp::hash_int64_int64&);
scpp::vector_int64 fn_vector_write_pair(scpp::vector_int64&);
scpp::vector_int64 fn_vector_read_pair(scpp::vector_int64&);
scpp::vector_int64 fn_hole_read_pair(scpp::hash_int64_int64&);
scpp::vector_int64 fn_read_pair(scpp::hash_int64_int64&, Int, Int);
scpp::vector_int64 fn_hash_batch(scpp::hash_int64_int64&, scpp::hash_int64_int64&, scpp::vector_int64&, Int);
}

static void check_hash_segments() {
    scpp::hash_int64_int64 table;
    scpp::vector_int64 entered;
    entered.append(0);
    entered.append(0);
    for (Int key = 1; key <= 5; ++key) table.set(key, key);
    assert(table.remove(Int{2}));
    table.set(Int{3}, Int{30});
    auto crossing = scpp_scalar::fn_hole_read_pair(table);
    assert(crossing.at(0) == 101330 && crossing.at(1) == 101330);
    scpp::vector_int64 values;
    for (Int value : {9, 4, 7, 2}) values.append(value);
    auto ordered = scpp_scalar::fn_ordered_results(values, table);
    assert(ordered.size() == 3 && ordered.at(0) == 94 && ordered.at(1) == 101330 && ordered.at(2) == 72);
    auto empty_results = scpp_scalar::fn_repeated_results(values, 0);
    assert(empty_results.size() == 0);
    auto repeated = scpp_scalar::fn_repeated_results(values, 2);
    assert(repeated.size() == 2 && repeated.at(0) == 9 && repeated.at(1) == 4);
    auto middle = scpp_scalar::fn_vector_read_pair(values);
    assert(middle.at(0) == 47 && middle.at(1) == 47);
    auto writes = scpp_scalar::fn_vector_write_pair(values);
    assert(writes.at(0) == 14 && writes.at(1) == 17);
    assert(values.at(0) == 9 && values.at(1) == 14 && values.at(2) == 17 && values.at(3) == 2);
    try {
        scpp_scalar::fn_hash_write_read(table, table);
        assert(false);
    } catch (const std::invalid_argument& error) {
        assert(std::string_view(error.what()) == "Overlapping read and write segments");
    }
    try {
        scpp_scalar::fn_hash_write_pair(table, table, 1);
        assert(false);
    } catch (const std::invalid_argument& error) {
        assert(std::string_view(error.what()) == "Overlapping exclusive segments");
    }
    assert(table.at(Int{3}) == 30);
    auto adjacent = scpp_scalar::fn_hash_write_pair(table, table, 2);
    assert(adjacent.at(0) == 3 && adjacent.at(1) == 4);
    assert(table.at(Int{3}) == 40 && table.at(Int{4}) == 14);
    assert(table.at(Int{1}) == 1 && table.at(Int{5}) == 5 && table.size() == 4);
    auto deleted = scpp_scalar::fn_read_pair(table, 0, 4);
    assert(deleted.at(0) == 1345 && deleted.at(1) == 4);
    table.set(Int{2}, Int{20});
    auto reinserted = scpp_scalar::fn_read_pair(table, 0, 5);
    assert(reinserted.at(0) == 13452 && reinserted.at(1) == 5);
    auto empty = scpp_scalar::fn_read_pair(table, 5, 0);
    assert(empty.at(0) == 0 && empty.at(1) == 0);
    assert(scpp_scalar::fn_record_hash() == 8);
    try {
        scpp_scalar::fn_hash_batch(table, table, entered, 2);
        assert(false);
    } catch (const std::invalid_argument& error) {
        assert(std::string_view(error.what()) == "Overlapping read and write segments");
    }
    assert(entered.at(0) == 0 && entered.at(1) == 0);
    assert(table.at(Int{3}) == 40 && table.at(Int{4}) == 14);
    auto results = scpp_scalar::fn_hash_batch(table, table, entered, 4);
    assert(results.at(0) == 34 && results.at(1) == 2);
    assert(entered.at(0) == 1 && entered.at(1) == 1);
    assert(table.at(Int{3}) == 50 && table.at(Int{4}) == 24);
    assert(table.at(Int{1}) == 1 && table.at(Int{5}) == 5 && table.at(Int{2}) == 20);
}
