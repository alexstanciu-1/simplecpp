// Inserted inside App, once per scope. A weak source pins the control block
// against address reuse without keeping the declaration alive.
using Decl = owner_ast_declaration_interface;
using Weak = weak_ast_declaration_interface;
struct Links {
#if SPARSE
    struct Edge { Weak source, target; };
    std::unordered_map<const void*, Edge> edges;
    Decl next(const Decl& node) const {
        if (edges.empty()) return {};
        auto it = edges.find(node.ptr);
        return it == edges.end() ? Decl{} : it->second.target.lock();
    }
    void clear(const Decl& node) { edges.erase(node.ptr); }
    void link(const Decl& node, const Decl& target) {
        edges.insert_or_assign(node.ptr, Edge{Weak(node), Weak(target)});
    }
#else
    Decl next(const Decl& node) const {
        auto receiver = node;
        return receiver->NEXT_SLOT();
    }
    void clear(const Decl& node) { node->scpp_virtual_clear_duplicate(); }
    void link(const Decl& node, const Decl& target) { node->LINK_SLOT(target); }
#endif
};
