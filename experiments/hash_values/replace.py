"""Replacement and index experiments with the accepted string-key table."""
import re
from pathlib import Path
from lookup import string_equal
from prototype import change, transform
from spare import reuse_hash

ROOT = Path(__file__).resolve().parents[2]


def stable_key(base):
    # A separate entry point so general lowering can keep its owning argument.
    decl = r'    void set\(::scpp::string key, ([\w:]+) value\);'
    base, n = re.subn(decl, r'\g<0>\n    void set_stable(const ::scpp::string& key, \1 value);',base)
    assert n
    pat = r'inline void (\w+)::set\(::scpp::string key, ([\w:]+) value\) \{[^\n]+'
    def add(m):
        h,v=m.groups()
        return m[0] + f'\ninline void {h}::set_stable(const ::scpp::string& key, {v} value) {{ if (!storage_) storage_ = new storage; storage_->set_stable(key, static_cast<{v}&&>(value)); }}'
    base, wrappers = re.subn(pat,add,base)
    assert wrappers == n
    return change(base, '    void set(key_type key, V value) {', '''    void set_stable(const key_type& key, V&& value) {
        const auto hash = hash_key(key);
        auto hit = locate(key, hash);
        if (hit.position != UINT32_MAX) { at_slot(hit.position).value = static_cast<V&&>(value); return; }
        key_type owned(key);
        insert(static_cast<key_type&&>(owned), &value, hash);
    }
    void set(key_type key, V value) {''')


def index_methods():
    # All index uses in this emitted string table (including rehash and remove)
    # must agree on the fingerprint. No modification of the linked runtime.
    implementation = (ROOT/'runtime/src/hash/concrete_index_impl.hpp').read_text()
    start = implementation.index('hash_candidate concrete_hash_index::next(')
    end = implementation.index('void concrete_hash_index::erase',start)
    methods = implementation[start:end]
    methods = change(methods, 'concrete_hash_index::next', 'fast_next')
    methods = change(methods, 'concrete_hash_index::add', 'fast_add')
    methods = change(methods, 'static_cast<std::uint32_t>((hash % capacity_ + offset) % capacity_)',
                     'home(hash) + std::uint64_t(offset);\n    if (bucket >= capacity_) bucket -= capacity_')
    methods = change(methods, 'static_cast<std::uint32_t>(hash % capacity_)', 'home(hash)')
    methods = change(methods, 'return {position, bucket}', 'return {position, static_cast<std::uint32_t>(bucket)}')
    methods = change(methods, '(hash & 0x7F)', '(hash >> 57)')
    # Use the runtime's actual enumerator values.
    enums = (ROOT/'runtime/src/hash/hash_index.hpp').read_text()
    for name in ['empty','deleted']:
        val = re.search(r'\b'+name+r'\s*=\s*(0[bB][01]+|0x[0-9A-Fa-f]+|[0-9]+)',enums)[1]
        methods = change(methods, f'static_cast<unsigned char>(hash_detail::ctrl_state_t::{name})',val)
    home = '''    std::uint32_t home(std::uint64_t hash) const noexcept {
        if ((capacity_ & (capacity_ - 1)) == 0) return static_cast<std::uint32_t>(hash) & (capacity_ - 1);
        return static_cast<std::uint32_t>(hash % capacity_);
    }
'''
    return home+methods


def index_header(base):
    return change(base, '    void erase(std::uint32_t bucket) noexcept;',
                  index_methods()+'    void erase(std::uint32_t bucket) noexcept;')


def fast_index(base):
    base=index_header(base)
    return change(change(change(base,'index.next(', 'index.fast_next('),'index.add(', 'index.fast_add('),'next.add(', 'next.fast_add(')


def replacement_variants(current,count):
    base = string_equal(reuse_hash(transform(current,count,True)))
    borrow = stable_key(base)
    return [('current',current),('equal',base),('stable',borrow),('index',fast_index(borrow))]
