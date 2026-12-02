"""Independent insert experiments on top of the typed-range table."""
from prototype import change, transform


def direct_construct(source):
    start = source.index('    void insert(key_type&& key, void* value) {')
    construct = source.index('        ops.construct(', start)
    end = source.index('\n    }', construct)
    tail = source[construct:end]
    tail = change(tail, 'ops.construct(slot(used), static_cast<key_type&&>(key), value);',
                  'auto* added = ::new (data + used * sizeof(entry)) '
                  'entry{static_cast<key_type&&>(key), static_cast<V&&>(value)};')
    tail = change(tail, 'hash_key(key_at(used))', 'hash_key(added->key)')
    source = source[:start] + source[start:construct].replace('void insert(key_type&& key, void* value)', 'void prepare_insert()') + source[end:]
    source = change(source, 'insert(static_cast<key_type&&>(key), &value);',
                    'prepare_insert();\n' + tail)
    return change(change(source, '    void (*construct)(void*, key_type&&, void*) noexcept;\n', ''),
                  ',\n        [](void* dst, key_type&& key, void* value) noexcept {\n'
                  '            ::new(dst) entry{static_cast<key_type&&>(key), static_cast<V&&>(*static_cast<V*>(value))};\n        }', '')


def prepared_probe(source):
    source = change(source, '        const auto hash = hash_key(key);\n        std::uint32_t offset',
                    '        return locate(key, hash_key(key));\n    }\n'
                    '    ::scpp::detail::hash_candidate locate(const key_type& key, std::uint64_t hash) const noexcept {\n'
                    '        std::uint32_t offset')
    return source


def reuse_hash(source):
    source = prepared_probe(source)
    source = change(source, 'void insert(key_type&& key, void* value)', 'void insert(key_type&& key, void* value, std::uint64_t hash)')
    source = change(source, 'index.add(hash_key(key_at(used)),', 'index.add(hash,')
    source = change(source, 'insert(static_cast<key_type&&>(key), &value);',
                    'insert(static_cast<key_type&&>(key), &value, hash_key(key));')
    source = change(source, 'void set(key_type key, V value) {\n        auto hit = locate(key);',
                    'void set(key_type key, V value) {\n        const auto hash = hash_key(key);\n        auto hit = locate(key, hash);')
    return change(source, 'insert_new(static_cast<key_type&&>(key), static_cast<V&&>(value));',
                  'insert(static_cast<key_type&&>(key), &value, hash);')


def spare_variants(current, count):
    base = transform(current, count, True)
    return [('current',current), ('range',base), ('direct',direct_construct(base)), ('reuse',reuse_hash(base))]

def current_reuse(source):
    source = prepared_probe(source)
    source = change(source, 'void set(key_type key, value_type value) {\n        const auto found = locate(key);',
                    'void set(key_type key, value_type value) {\n        const auto hash = hash_key(key);\n'
                    '        const auto found = locate(key, hash);')
    forward = 'static_cast<key_type&&>(key), static_cast<value_type&&>(value)'
    source = change(source, f'insert_new({forward});', f'insert_hashed({forward}, hash);')
    signature = 'void insert_new(key_type&& key, value_type&& value) {'
    source = change(source, signature, signature + f'\n        insert_hashed({forward}, hash_key(key));\n'
                    '    }\n    void insert_hashed(key_type&& key, value_type&& value, std::uint64_t hash) {')
    return change(source, 'index.add(hash_key(at_slot(used).key),', 'index.add(hash,')
