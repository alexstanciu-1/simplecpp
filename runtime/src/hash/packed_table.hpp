#pragma once
#include "../sequence/collection_operations.hpp"
#include "hash_storage.hpp"
#include "hash_index.hpp"
#include "packed_key.hpp"
#include <algorithm>
#include <limits>
#include <memory>
#include <vector>

namespace scpp::detail {
struct packed_key_policy {
    static std::uint64_t hash_key(std::uint32_t key) noexcept { return hash_detail::mix64(key); }
    static bool equal_key(std::uint32_t left, std::uint32_t right) noexcept { return left == right; }
};

// A dense sequence has no keys or hash index. On the first associative
// operation materialize the ordinary hash table using interned key codes.
template<class Value> class packed_table final {
    using table_type = hash_table<std::uint32_t, Value, packed_key_policy>;
    std::vector<Value> dense_;
    std::unique_ptr<table_type> table_;

    void materialize() {
        auto next = std::make_unique<table_type>();
        auto count = dense_.size();
        // Allocate everything before moving any values out of the dense sequence.
        auto buckets = checked_capacity(count ? std::uint64_t(count)*2 : 4);
        next->reserve(count);
        next->rehash(buckets < 4 ? 4 : buckets, count);
        for (std::size_t i=0; i<count; ++i)
            next->insert_new(static_cast<std::uint32_t>(i),std::move(dense_[i]));
        std::vector<Value>().swap(dense_);
        table_=std::move(next);
    }
    void insert_or_assign_code(std::uint32_t key, Value value) {
        if (!table_) {
            if (!packed_key::is_string(key) && key < dense_.size()) {
                dense_[key] = std::move(value);
                return;
            }
            if (key == dense_.size() && !packed_key::is_string(key)) {
                dense_.push_back(std::move(value));
                return;
            }
            materialize();
        }
        if (table_->physical_size() == UINT32_MAX && !table_->find(key))
            throw std::length_error("packed_physical_entry_limit");
        table_->set(std::move(key), std::move(value));
    }
    const Value* find_code(std::uint32_t key) const noexcept {
        if (table_) return table_->find(key);
        return !packed_key::is_string(key) && key < dense_.size() ? &dense_[key] : nullptr;
    }
    bool erase_code(std::uint32_t key) {
        if (!table_) {
            if (!find_code(key)) return false;
            materialize();
        }
        return table_->remove(key);
    }
    std::uint32_t next_append_key() const {
        std::uint64_t next=dense_.size();
        if (table_) visit_entries([&](std::uint32_t code,const Value&) {
            if (!packed_key::is_string(code) && code >= next) next=std::uint64_t(code)+1;
        });
        if (next > packed_key::max_integer) throw std::overflow_error("packed_append_key_limit");
        return static_cast<std::uint32_t>(next);
    }
public:
    static std::uint32_t checked_capacity(std::uint64_t count) {
        if (count > UINT32_MAX) throw std::length_error("packed_index_capacity_limit");
        return static_cast<std::uint32_t>(count);
    }
    packed_table() = default;
    packed_table(const packed_table& other) : dense_(other.dense_),
        table_(other.table_ ? std::make_unique<table_type>(*other.table_) : nullptr) {}
    packed_table(packed_table&& other) noexcept { swap(other); }
    packed_table& operator=(const packed_table& other) {
        if (this != &other) { packed_table copy(other); swap(copy); }
        return *this;
    }
    packed_table& operator=(packed_table&& other) noexcept {
        if (this != &other) { packed_table moved(std::move(other)); swap(moved); }
        return *this;
    }
    void swap(packed_table& other) noexcept { dense_.swap(other.dense_); table_.swap(other.table_); }
    bool is_packed() const noexcept { return !table_; }
    std::size_t size() const noexcept { return table_ ? table_->size() : dense_.size(); }
    void clear() noexcept { packed_table empty; swap(empty); }
    void set(std::int64_t key, Value value) { insert_or_assign_code(packed_key::integer(key), std::move(value)); }
    void set(std::string_view key, Value value) {
        insert_or_assign_code(packed_string_pool::instance().intern(key), std::move(value));
    }
    const Value* find(std::int64_t key) const { return find_code(packed_key::integer(key)); }
    const Value* find(std::string_view key) const {
        auto code = packed_string_pool::instance().find(key);
        return code ? find_code(*code) : nullptr;
    }
    bool remove_dense_at(std::size_t index) {
        if (!is_packed() || index >= dense_.size()) return false;
        dense_.erase(dense_.begin() + index);
        return true;
    }
    bool remove(std::int64_t key) { return erase_code(packed_key::integer(key)); }
    bool remove(std::string_view key) {
        auto code = packed_string_pool::instance().find(key);
        return code && erase_code(*code);
    }
    std::int64_t append(Value value) {
        auto key = next_append_key();
        insert_or_assign_code(key, std::move(value));
        return key;
    }
    template<class Visitor> void visit_entries(Visitor&& visitor) const {
        if (!table_) {
            for (std::size_t i=0;i<dense_.size();++i) visitor(static_cast<std::uint32_t>(i),dense_[i]);
            return;
        }
        for (std::size_t i=0;i<table_->used;++i) if (table_->live[i]) {
            const auto& item=table_->at_slot(i);
            visitor(item.key,item.value);
        }
    }
    bool iteration_next(std::int64_t& position,std::int64_t limit,Value& value,std::uint32_t* key=nullptr) const {
        if (position<0 || limit<0) throw std::out_of_range("iteration_bounds");
        if (table_) return table_->iteration_next(position,limit,value,key);
        if (position>=limit || static_cast<std::uint64_t>(position)>=dense_.size()) return false;
        Value selected=dense_[position];
        if (key) *key=static_cast<std::uint32_t>(position);
        value=std::move(selected);
        ++position;
        return true;
    }
    std::size_t physical_size() const noexcept { return table_ ? table_->used : dense_.size(); }
    std::size_t key_capacity() const noexcept { return table_ ? table_->capacity : 0; }
    unsigned index_bytes() const noexcept { return table_ ? table_->index_bytes() : 0; }
    std::size_t estimated_storage_bytes() const noexcept {
        return sizeof(*this)+dense_.capacity()*sizeof(Value)+(table_ ? sizeof(table_type)
            +table_->capacity*(sizeof(typename table_type::entry)+1)
            +std::size_t(table_->index.capacity())*(1+table_->index_bytes()) : 0);
    }
};
} // namespace scpp::detail
