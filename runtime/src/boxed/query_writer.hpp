#pragma once
#include "scpp/exception.hpp"
#include "query_fields.hpp"
#include <vector>

namespace scpp::php {
namespace {
class query_writer : public query_fields {
    [[noreturn]] static void unexpected_kind() {
        throw_exception(exception{string{"http_build_query(): expected a mixed table with scalar or table entries"}});
    }

public:
    using query_fields::query_fields;
    template<class Key, class Value, class Collection>
    void typed(const Collection& data) {
        Key index{};
        Value value{};
        int64 position = 0;
        const auto limit = data.iteration_limit();
        while (data.iteration_next(position, limit, index, value)) {
            path_.clear();
            key(index, true);
            leaf(value);
        }
    }

    void table(const mixed& data) {
        if (data.kind() != boxed_kind::container) unexpected_kind();
        struct frame { mixed table; int64 position, limit; std::size_t path_length; };
        std::vector<frame> frames{{data, 0, data.iteration_limit(), 0}};
        while (!frames.empty()) {
            auto& current = frames.back();
            mixed value;
            string text;
            int64 index;
            if (!current.table.iteration_next(current.position, current.limit, index, text, value)) {
                frames.pop_back();
                continue;
            }
            if (value.kind() == boxed_kind::null) continue;
            path_.resize(current.path_length);
            const bool root = frames.size() == 1;
            if (!root) path_ += "%5B";
            if (index < 0) key(text, root);
            else key(index, root);
            if (!root) path_ += "%5D";
            switch (value.kind()) {
            case boxed_kind::container:
                frames.push_back({value, 0, value.iteration_limit(), path_.size()});
                break;
            case boxed_kind::string: leaf(value.get_string()); break;
            case boxed_kind::boolean: leaf(value.get_boolean()); break;
            case boxed_kind::integer: leaf(value.get_integer()); break;
            case boxed_kind::floating: leaf(value.get_floating()); break;
            default: unexpected_kind();
            }
        }
    }

};
}
}
