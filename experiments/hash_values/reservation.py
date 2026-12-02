"""Experimental empty-table factory for the entry/index reservation controls."""
import re
from prototype import change

MODES = ('none','entries','buckets','both')


def reserve_factory(body, mode):
    if mode=='none':
        return body
    if mode not in (*MODES,'index_first'):
        raise ValueError(mode)
    start='    const layout& ops;'
    operations=[]
    if mode in ('entries','both','index_first'):
        operations.append('reserve(count);')
    if mode in ('buckets','both','index_first'):
        operations.append('rehash(count < 2 ? 4 : checked_capacity(std::uint64_t(count)*2), count);')
    if mode=='index_first':
        operations.reverse()
    body=change(body,start,start+'''
    void reserve_empty(std::size_t count) {
        '''+'\n        '.join(operations)+'''
    }''')
    pattern=r'    static (\w+) from_owned_entries\('
    body,n=re.subn(pattern,r'    static \1 reserved_empty(::scpp::int64 count);\n\g<0>',body)
    assert n
    def add(m):
        h=m[1]
        return f"""inline {h} {h}::reserved_empty(::scpp::int64 count) {{
    if (count < 0 || static_cast<std::uint64_t>(count) > UINT32_MAX / 2
        || static_cast<std::uint64_t>(count) > static_cast<std::size_t>(PTRDIFF_MAX) / sizeof(storage::entry))
        throw std::length_error("hash_initializer_size_limit");
    {h} result;
    if (count) {{
        result.storage_ = new storage;
        result.storage_->reserve_empty(static_cast<std::size_t>(count));
    }}
    return result;
}}
"""+m[0]
    body,count=re.subn(r'inline (\w+) \1::from_owned_entries\(',add,body)
    assert count==n
    return body
