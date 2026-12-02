"""Standalone synthetic model build. Run with CXX=clang++ python3 compare.py."""
import os
from pathlib import Path
import statistics
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parent
cxx = os.environ.get("CXX", "clang++")
flags = [cxx, "-std=c++20", "-O2", "-g0", "-ffunction-sections", "-fdata-sections", "-I", str(root)]


def timed(command, cwd):
    start = time.perf_counter()
    subprocess.run(command, cwd=cwd, check=True)
    return (time.perf_counter() - start) * 1000


def source(count, erased):
    lines = ['#include <cstdlib>', '#include <cstdio>', '#include <cstdint>',
             '#include "vector_storage.hpp"' if erased else '#include <vector>',
             'using word = std::uint64_t;']
    for i in range(count):
        name = f"Model{i}"
        lines.append(f"struct {name} {{ word id, amount; }};")
        if erased:
            lines.append(f'static constexpr scpp::experiment::element_layout layout{i}'
                         f'{{sizeof({name}), alignof({name}), nullptr, nullptr, nullptr, nullptr}};')
            decl = f'scpp::experiment::vector_storage rows(layout{i});'
            append = 'rows.append_trivial(&row, sizeof(row));'
            read = f'reinterpret_cast<const {name}*>(rows.slot(k, sizeof({name})))->amount'
        else:
            decl = f'std::vector<{name}> rows;'
            append = 'rows.push_back(row);'
            read = 'rows.at(k).amount'
        lines.append(f'''[[gnu::noinline]] word subtotal{i}(word n) {{
    {decl}
    for (word k = 0; k < n; ++k) {{
        {name} row{{k, k + {i}}};
        {append}
    }}
    word result = 0;
    for (word k = 0; k < rows.size(); ++k) result += {read};
    return result;
}}''')
    calls = ' + '.join(f'subtotal{i}(n)' for i in range(count))
    lines.append(f'''int main(int argc, char** argv) {{
    word n = argc > 1 ? std::strtoull(argv[1], nullptr, 10) : 10;
    std::printf("%llu", static_cast<unsigned long long>({calls}));
}}''')
    return '\n'.join(lines)


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as temp:
        work = Path(temp)
        runtime_ms = [timed(flags + ["-c", str(root / "vector_storage.cpp"), "-o", "storage.o"], work)
                      for _ in range(3)]
        print(f"shared runtime compile median {statistics.median(runtime_ms):.0f} ms")
        print("models implementation app_compile_ms link_ms stripped_exe_bytes")
        for count in (1, 16, 64):
            for erased in (False, True):
                (work / "app.cpp").write_text(source(count, erased))
                compile_times, link_times = [], []
                for _ in range(3):
                    compile_times.append(timed(flags + ["-c", "app.cpp", "-o", "app.o"], work))
                    objects = ["app.o", "storage.o"] if erased else ["app.o"]
                    link_times.append(timed([cxx, *objects, "-Wl,--gc-sections", "-s", "-o", "app"], work))
                n = 2048
                result = subprocess.check_output([work / "app", str(n)], text=True)
                expected = count * n * (n - 1) // 2 + n * count * (count - 1) // 2
                assert int(result) == expected
                print(count, "storage" if erased else "std::vector", round(statistics.median(compile_times)),
                      round(statistics.median(link_times)), (work / "app").stat().st_size)
