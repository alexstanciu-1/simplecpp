"""Run from a pinned CPU on Linux with clang++ on PATH."""
from pathlib import Path
import tempfile
import subprocess
import statistics
import random

from compare import source

root = Path(__file__).resolve().parent
header = (root / "vector_storage.hpp").read_text()
body = (root / "vector_storage.cpp").read_text()
driver = (root / "throughput.cpp").read_text()
snapshot = header.replace("if (size_ == capacity_)", "const auto used = size_;\n        if (used == capacity_)").replace(
    "data_ + size_ * width, source, width);\n        ++size_;",
    "data_ + used * width, source, width);\n        size_ = used + 1;")
# A counted initialization of a fresh vector, for a pure, nonthrowing producer.
# The shared runtime still owns allocation and cleanup. Publish size at the end.
batch = snapshot.replace("    bool remove", """    std::byte* fresh_buffer() noexcept { return data_; }
    void publish_count(std::size_t n) noexcept { size_ = n; }
    bool remove""")
fill = """auto* data = rows.fresh_buffer();
                for (word i = 0; i < count; ++i) std::memcpy(data + sizeof(i)*i, &i, sizeof(i));
                rows.publish_count(count);"""
loop = "for (word i = 0; i < count; ++i) append(rows, i);"
batch_driver = driver.replace(loop, "if (mode == 1) { " + fill + " } else { " + loop + " }")

def cursor_loop(value_type, iterations, value, vector, fresh=False):
    if fresh:
        # The bounded fixture permits doubling. Reuse shared reserve for relocation.
        step = f"""
        if (used == limit) {{
            {vector}.publish_count(used);
            {vector}.reserve(used ? used * 2 : 1);
            data = {vector}.fresh_buffer();
            limit = {vector}.capacity();
        }}
        {value_type} row{value};
        std::memcpy(data + used * sizeof(row), &row, sizeof(row));
        """
    else:
        step = f"""
        {value_type} row{value};
        if (used == limit) {{
            {vector}.publish_count(used);
            {vector}.append_copy(&row);
            data = {vector}.fresh_buffer();
            limit = {vector}.capacity();
        }} else {{
            std::memcpy(data + used * sizeof(row), &row, sizeof(row));
        }}
        """
    return f"""
    auto used = {vector}.size();
    auto limit = {vector}.capacity();
    auto* data = {vector}.fresh_buffer();
    for (word k = 0; k < {iterations}; ++k) {{
        {step}
        ++used;
    }}
    {vector}.publish_count(used);
    """


ordinary_alloc = body.replace("    return static_cast<std::byte*>(::operator new", """
    if (layout_->alignment <= __STDCPP_DEFAULT_NEW_ALIGNMENT__)
        return static_cast<std::byte*>(::operator new(count * layout_->width));
    return static_cast<std::byte*>(::operator new""").replace(
    "    ::operator delete(buffer,", """    if (layout_->alignment <= __STDCPP_DEFAULT_NEW_ALIGNMENT__) {
        ::operator delete(buffer);
        return;
    }
    ::operator delete(buffer,""")


def run(args, cwd):
    return subprocess.check_output(args, cwd=cwd, text=True)


def measure(paths, repeats):
    samples = {key: [] for key in paths}
    rng = random.Random(93)
    for rep in range(repeats + 1):
        order = list(paths)
        rng.shuffle(order)
        for key in order:
            values = list(map(float, run([str(paths[key])], paths[key].parent).split()))
            if rep:
                samples[key].append(values)
    for key, rows in samples.items():
        print(key, *[round(statistics.median(col), 3) for col in zip(*rows)], flush=True)


with tempfile.TemporaryDirectory() as temp:
    work = Path(temp)
    micro, large = {}, {}
    for key, h, d in [('std', header, driver), ('shared', header, driver),
                      ('snapshot', snapshot, driver), ('batch', batch, batch_driver),
                      ('cursor', batch, driver.replace(loop, cursor_loop('word', 'count', '{k}', 'rows'))),
                      ('allocator', header, driver),
                      ('fresh', batch, driver.replace(loop, cursor_loop('word', 'count', '{k}', 'rows', True)))]:
        path = work / key
        path.mkdir()
        (path / 'vector_storage.hpp').write_text(h)
        (path / 'vector_storage.cpp').write_text(ordinary_alloc if key == 'allocator' else body)
        (path / 'throughput.cpp').write_text(d)
        cmd = ['clang++', '-std=c++20', '-O2']
        native = [] if key == 'std' else ['-DUSE_STORAGE', 'vector_storage.cpp']
        run(cmd + ['throughput.cpp', *native, '-o', 'micro'], path)
        micro[key] = path / 'micro'
        if key == 'batch':
            continue
        fixture = source(320, key != 'std').split('int main(')[0]
        calls = ' + '.join(f'subtotal{i}(n)' for i in range(320))
        if key in ('cursor', 'fresh'):
            for i in range(320):
                name = f"Model{i}"
                original = f'''for (word k = 0; k < n; ++k) {{
        {name} row{{k, k + {i}}};
        rows.append_trivial(&row, sizeof(row));
    }}'''
                assert original in fixture
                fixture = fixture.replace(original, cursor_loop(name, 'n', f'{{k, k + {i}}}', 'rows', key == 'fresh'))
        fixture += '''
#include <chrono>
int main() {
    for (word n : {word(16), word(2048)}) {
        auto start = std::chrono::steady_clock::now();
        word sum = 0;
        word reps = n == 16 ? 2048 : 32;
        for (word i = 0; i < reps; ++i) {
            asm volatile("" : "+r"(n) : : "memory");
            sum += CALLS;
        }
        auto elapsed = std::chrono::steady_clock::now() - start;
        if (sum != reps * (320 * n * (n - 1) / 2 + n * 320 * 319 / 2)) return 1;
        std::printf("%.4f ", std::chrono::duration<double, std::nano>(elapsed).count() / (reps * 320 * n));
    }
}
'''.replace('CALLS', calls)
        (path / 'large.cpp').write_text(fixture)
        run(cmd + ['large.cpp', *native, '-o', 'large'], path)
        large[key] = path / 'large'
    print('micro: scan, reserved+scan, growing+scan, copy+scan; ns/element')
    measure(micro, 11)
    print('320 models: growing+scan, 16 and 2048 records/model; ns/record')
    measure(large, 7)
