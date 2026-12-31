"""Check the direct fstatat and __error ABI independently of compiler dispatch."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile


def stamp(output):
    root = Path(__file__).resolve().parents[3]
    target = 'arm64-apple-macosx15.0.0'
    catalog = json.loads((root / 'platform/apple/filesystem.json').read_text())
    row = catalog['targets'][target]['filesystem_status']
    defines = [f'-D{key.upper()}={value}' for key, value in row.items()]
    # The existing authored lookup owns string projection and NUL rejection.
    ir = f'''target triple = "{target}"
declare i32 @fstatat(i32, ptr, ptr, i32)
declare ptr @__error()
define i32 @stamp(ptr %path, ptr %time, ptr %size) {{
    %status = alloca [{row["stat_bytes"]} x i8], align {row["stat_alignment"]}
    %code = call i32 @fstatat(i32 {row["current_directory"]}, ptr %path, ptr %status, i32 0)
    %ok = icmp eq i32 %code, 0
    br i1 %ok, label %success, label %failure
failure:
    %address = call ptr @__error()
    %error = load i32, ptr %address, align 4
    ret i32 %error
success:
    %t = getelementptr inbounds i8, ptr %status, i64 {row["mtime_seconds_offset"]}
    %s = getelementptr inbounds i8, ptr %status, i64 {row["size_offset"]}
    %seconds = load i64, ptr %t, align {row["word_alignment"]}
    %bytes = load i64, ptr %s, align {row["word_alignment"]}
    store i64 %seconds, ptr %time
    store i64 %bytes, ptr %size
    ret i32 0
}}
'''
    obj = output / 'stamp.o'
    binary = output / 'stamp'
    subprocess.run(['xcrun', '--sdk', 'macosx', 'clang', '-target', target, '-Werror=override-module',
                    '-x', 'ir', '-c', '-', '-o', obj], text=True, input=ir, check=True)
    subprocess.run(['xcrun', '--sdk', 'macosx', 'clang', '-target', target, '-Wall', '-Wextra', '-Werror',
                    *defines, Path(__file__).with_suffix('.c'), obj, '-o', binary], check=True)
    with tempfile.TemporaryDirectory(dir=output) as work:
        subprocess.run([binary], check=True, cwd=work, timeout=15)
    (output / 'stamp.json').write_text(json.dumps(catalog, indent=2) + '\n')


if __name__ == '__main__':
    stamp(Path(sys.argv[1]).resolve())
