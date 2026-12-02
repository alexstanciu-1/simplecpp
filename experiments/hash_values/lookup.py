"""Specialize the read path independently of mutating lookup and index maintenance."""
from prototype import change, transform
from spare import reuse_hash


def read_probe(base, fixed_stride):
    start = base.index('    ::scpp::detail::hash_candidate locate(const key_type& key, std::uint64_t')
    end = base.index('\n    }',start) + len('\n    }')
    probe = base[start:end]
    probe = change(probe,'::scpp::detail::hash_candidate locate(', '[[gnu::always_inline]] ::scpp::detail::hash_candidate read_probe(')
    call = 'read_probe(key, hash_key(key))'
    if fixed_stride:
        probe = '    template<std::size_t Stride>\n' + change(probe, 'key_at(found.position)',
                '*reinterpret_cast<const key_type*>(data + std::size_t(found.position) * Stride)')
        call = 'read_probe<sizeof(entry)>(key, hash_key(key))'
    base = base[:end] + '\n' + probe + base[end:]
    return change(base, 'const V* find(const key_type& key) const noexcept {\n        auto hit = locate(key);',
                  'const V* find(const key_type& key) const noexcept {\n        auto hit = '+call+';')


def lookup_variants(current,count):
    base = reuse_hash(transform(current,count,True))
    return [('current',current),('reuse',base),('inline',read_probe(base,False)),('stride',read_probe(base,True))]


def fused_find(base):
    start = base.index('    const V* find(const key_type& key) const noexcept {')
    end = base.index('\n    }',start) + len('\n    }')
    return base[:start] + """    const V* find(const key_type& key) const noexcept {
        const auto hash = hash_key(key);
        std::uint32_t offset = 0;
        for (;;) {
            auto hit = index.next(hash, offset);
            if (hit.position == UINT32_MAX) return nullptr;
            const auto* candidate = reinterpret_cast<const entry*>(data + std::size_t(hit.position) * sizeof(entry));
            if (equal_key(candidate->key, key)) return &candidate->value;
        }
    }""" + base[end:]


def string_equal(source):
    return change(source, 'return left.size() == right.size() && (left.size() == 0 || ::memcmp(left.data(), right.data(), static_cast<std::size_t>(left.size())) == 0);',
                  'return static_cast<bool>(left == right);')


def equality_variants(current,count):
    base = reuse_hash(transform(current,count,True))
    return [('current',current),('reuse',base),('equal',string_equal(base)),('current_equal',string_equal(current))]
