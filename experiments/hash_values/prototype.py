"""Factor the emitted string-key table at its entry lifecycle boundary."""
import re
from pathlib import Path

HERE = Path(__file__).parent
STORAGE = re.compile(r'struct (scpp_hash_[a-f0-9]+)::storage \{(.*?)\n\};', re.S)


def change(source, old, new):
    assert old in source, old
    return source.replace(old, new)


def transform(source, count, range_relocation=False):
    matches = list(STORAGE.finditer(source))
    assert len(matches) == count
    body = matches[0][2]
    common = body[body.index('    unsigned char* data'):body.index('    static value_type& iteration_reference')]
    common = change(common, 'static unsigned char* allocate', 'unsigned char* allocate')
    common = change(common, 'static void deallocate', 'void deallocate')
    common = change(common, 'sizeof(entry)', 'ops.stride')
    common = change(common, 'alignof(entry)', 'ops.alignment')
    start = common.index('    entry& at_slot')
    end = common.index('        try {', start)
    common = common[:start] + '''
    unsigned char* slot(std::size_t i) const noexcept { return data + i * ops.stride; }
    const key_type& key_at(std::size_t i) const noexcept {
        return *reinterpret_cast<const key_type*>(slot(i));
    }
    explicit storage(const layout& ops) noexcept : ops(ops) {}
    storage(const storage& other) : ops(other.ops) {
''' + common[end:]
    common = change(common, '::new (data + i * ops.stride) entry{other.at_slot(i).key, other.at_slot(i).value};',
                    'ops.copy(slot(i), other.slot(i));')
    start = common.index('    storage(storage&&')
    end = common.index('    ~storage', start)
    common = common[:start] + '    storage& operator=(const storage&) = delete;\n' + common[end:]
    common = change(common, 'storage empty;', 'storage empty(ops);')
    common = change(common, 'at_slot(i).~entry()', 'ops.destroy(slot(i))')
    start = common.index('            auto& old')
    end = common.index('            old.~entry();', start) + len('            old.~entry();')
    common = common[:start] + '''            ops.relocate(next + i * ops.stride, slot(i));
            next_live[i] = 1;''' + common[end:]
    common = re.sub(r'at_slot\((\w+(?:\.position)?)\)\.key', r'key_at(\1)', common)
    start = common.index('    const value_type* find')
    end = common.index('        if (used >=', start)
    common = common[:start] + '    void insert(key_type&& key, void* value) {\n' + common[end:]
    common = change(common, '::new (data + used * ops.stride) entry{static_cast<key_type&&>(key), static_cast<value_type&&>(value)};',
                    'ops.construct(slot(used), static_cast<key_type&&>(key), value);')
    common = change(common, 'at_slot(found.position).~entry()', 'ops.destroy(slot(found.position))')
    shared = '''
namespace hash_trial {
using key_type = ::scpp::string;
struct layout {
    std::size_t stride, alignment;
    void (*copy)(void*, const void*);
    void (*relocate)(void*, void*) noexcept;
    void (*destroy)(void*) noexcept;
    void (*construct)(void*, key_type&&, void*) noexcept;
};
struct storage {
    const layout& ops;
''' + common + '\n};\n' + (HERE/'typed.inc').read_text() + '\n}\n'
    if range_relocation:
        shared = change(shared, 'void (*relocate)(void*, void*) noexcept;',
                        'void (*relocate)(unsigned char*, unsigned char*, const unsigned char*, '
                        'unsigned char*, std::size_t) noexcept;')
        loop = """        for (std::size_t i = 0; i < used; ++i) {
            if (!live[i]) continue;
            ops.relocate(next + i * ops.stride, slot(i));
            next_live[i] = 1;
        }"""
        shared = change(shared, loop, '        ops.relocate(next, data, live, next_live, used);')
        single = """        [](void* dst, void* src) noexcept {
            auto* old = static_cast<entry*>(src);
            ::new(dst) entry(static_cast<entry&&>(*old));
            old->~entry();
        }"""
        shared = change(shared, single, (HERE/'relocate_range.inc').read_text().rstrip())
    def replace(m):
        assert 'using key_type = ::scpp::string;' in m[2]
        value = re.search(r'using value_type = ([^;]+);', m[2])[1]
        return f'struct {m[1]}::storage : hash_trial::typed<{value}> {{}};'
    result = STORAGE.sub(replace, source)
    anchor = 'namespace App {\nusing ::scpp::bool_t;'
    return result.replace(anchor, '#include <type_traits>\n'+shared+anchor, 1)
