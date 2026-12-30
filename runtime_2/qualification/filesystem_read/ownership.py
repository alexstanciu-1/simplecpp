"""Use emitted provider and launcher IR to count allocation and stream rollback."""

from pathlib import Path
import os
import re
import struct
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import rollback

stage = Path.cwd()
root = Path(sys.argv[1]).resolve()
fixture = sys.argv[2] if len(sys.argv) > 2 else 'observe'
folder = root/('instrumented-' + fixture)
folder.mkdir(exist_ok=True)
flags = ['-O1', '-fsanitize=address,undefined', '-fno-omit-frame-pointer']
replacements = dict(malloc='checked_malloc', free='checked_free',
                    fopen='checked_fopen', fclose='checked_fclose',
                    fread='checked_fread', fwrite='checked_fwrite', ferror='checked_ferror', fstatat='checked_fstatat')

def run(*arguments):
    subprocess.run(arguments, check=True, timeout=30)

def transform(path, name):
    text = path.read_text()
    text, definitions = re.subn(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', r'\1 sanitize_address {', text, flags=re.M)
    assert definitions == len(re.findall(r'^define ', text, re.M)), path
    for native, test in replacements.items():
        text = text.replace(f'@{native}(', f'@{test}(')
    text = text.replace('define i32 @main(', 'define i32 @subject(')
    output = folder/f'{name}.ll'
    output.write_text(text)
    return output

sources = sorted((stage/'filesystem-build/library-llvm').glob('*.ll'))
assert sources
provider_objects = []
for number, file in enumerate(sources):
    ir = transform(file, f'provider-{number}')
    obj = ir.with_suffix('.o')
    run('clang', *flags, '-c', ir, '-o', obj)
    provider_objects.append(obj)
archive = folder/'instrumented-filesystem.a'
run('ar', 'rcs', archive, *provider_objects)

app = root/fixture/'.scpp/debug/compiler/generated'
units = [transform(file, f'app-{number}') for number,file in enumerate(sorted(app.glob('llvm-*.ll')))]
assert sum('define i32 @subject(' in unit.read_text() for unit in units) == 1

wrapper = folder/'counter.ll'
wrapper.write_text(rollback.PROBE.partition('define i32 @main(')[0] + r'''
declare ptr @fopen(ptr, ptr)
declare i32 @fclose(ptr)
declare i64 @fread(ptr, i64, i64, ptr)
declare i64 @fwrite(ptr, i64, i64, ptr)
declare i32 @ferror(ptr)
declare i32 @fstatat(i32, ptr, ptr, i32)
declare ptr @__errno_location()
declare ptr @getenv(ptr)
declare i32 @atoi(ptr)
@fail.name = private constant [11 x i8] c"R2_FAIL_AT\00"
@read.name = private constant [11 x i8] c"R2_READ_AT\00"
@write.name = private constant [15 x i8] c"R2_WRITE_FAULT\00"
@write.fault = private global i32 0
@stat.name = private constant [14 x i8] c"R2_STAT_FAULT\00"
@stat.fault = private global i32 0
@read.limit = private global i64 0
@read.forced = private global i1 false
@opened = private global i64 0
@closed = private global i64 0
@io.calls = private global i64 0

define ptr @checked_fopen(ptr %path, ptr %mode) {
  %file = call ptr @fopen(ptr %path, ptr %mode)
  %ok = icmp ne ptr %file, null
  %prior = load i64, ptr @opened
  %delta = zext i1 %ok to i64
  %count = add i64 %prior, %delta
  store i64 %count, ptr @opened
  ret ptr %file
}
define i32 @checked_fclose(ptr %file) {
  %prior = load i64, ptr @closed
  %count = add i64 %prior, 1
  store i64 %count, ptr @closed
  %status = call i32 @fclose(ptr %file)
  %mode = load i32, ptr @write.fault
  %fail = icmp eq i32 %mode, 2
  %reported = select i1 %fail, i32 -1, i32 %status
  ret i32 %reported
}
define i64 @checked_fwrite(ptr %data, i64 %size, i64 %count, ptr %file) {
  %prior = load i64, ptr @io.calls
  %calls = add i64 %prior, 1
  store i64 %calls, ptr @io.calls
  %mode = load i32, ptr @write.fault
  %short = icmp eq i32 %mode, 1
  %half = lshr i64 %count, 1
  %limit = select i1 %short, i64 %half, i64 %count
  %n = call i64 @fwrite(ptr %data, i64 %size, i64 %limit, ptr %file)
  ret i64 %n
}
define i64 @checked_fread(ptr %data, i64 %size, i64 %count, ptr %file) {
  %prior = load i64, ptr @io.calls
  %calls = add i64 %prior, 1
  store i64 %calls, ptr @io.calls
  %limit = load i64, ptr @read.limit
  %fail = icmp eq i64 %calls, %limit
  br i1 %fail, label %simulate, label %real
simulate:
  store i1 true, ptr @read.forced
  ret i64 0
real:
  %n = call i64 @fread(ptr %data, i64 %size, i64 %count, ptr %file)
  ret i64 %n
}
define i32 @checked_ferror(ptr %file) {
  %forced = load i1, ptr @read.forced
  br i1 %forced, label %simulate, label %real
simulate:
  ret i32 1
real:
  %value = call i32 @ferror(ptr %file)
  ret i32 %value
}
define i32 @checked_fstatat(i32 %directory, ptr %path, ptr %status, i32 %flags) {
  %prior = load i64, ptr @io.calls
  %calls = add i64 %prior, 1
  store i64 %calls, ptr @io.calls
  %fault = load i32, ptr @stat.fault
  %native = icmp eq i32 %fault, 0
  br i1 %native, label %real, label %inject
real:
  %result = call i32 @fstatat(i32 %directory, ptr %path, ptr %status, i32 %flags)
  ret i32 %result
inject:
  %mode = getelementptr inbounds i8, ptr %status, i64 24
  store i32 32768, ptr %mode, align 4
  %size = getelementptr inbounds i8, ptr %status, i64 48
  %negative = icmp eq i32 %fault, 2
  %bytes = select i1 %negative, i64 -1, i64 9223372036854775807
  store i64 %bytes, ptr %size, align 8
  %time = getelementptr inbounds i8, ptr %status, i64 88
  store i64 -9223372036854775808, ptr %time, align 8
  %fail = icmp eq i32 %fault, 1
  br i1 %fail, label %failed, label %supplied
failed:
  %errno = call ptr @__errno_location()
  store i32 5, ptr %errno, align 4
  ret i32 -1
supplied:
  ret i32 0
}
define i32 @main(i32 %argc, ptr %argv) {
  %f = call ptr @getenv(ptr @fail.name)
  %fp = call i32 @atoi(ptr %f)
  %i = zext i32 %fp to i64
  store i64 %i, ptr @fail
  %x = call ptr @getenv(ptr @read.name)
  %xp = call i32 @atoi(ptr %x)
  %j = zext i32 %xp to i64
  store i64 %j, ptr @read.limit
  %w = call ptr @getenv(ptr @write.name)
  %mode = call i32 @atoi(ptr %w)
  store i32 %mode, ptr @write.fault
  %s = call ptr @getenv(ptr @stat.name)
  %stat.mode = call i32 @atoi(ptr %s)
  store i32 %stat.mode, ptr @stat.fault
  %status = call i32 @subject(i32 %argc, ptr %argv)
  call i64 @write(i32 2, ptr @acquired, i64 8)
  call i64 @write(i32 2, ptr @outstanding, i64 8)
  call i64 @write(i32 2, ptr @opened, i64 8)
  call i64 @write(i32 2, ptr @closed, i64 8)
  call i64 @write(i32 2, ptr @io.calls, i64 8)
  ret i32 %status
}
''')
executable = folder/'probe'
run('clang', '-Wno-override-module', *flags, *units, wrapper, archive, '-o', executable)

env = dict(os.environ, ASAN_OPTIONS='halt_on_error=1:detect_leaks=1', UBSAN_OPTIONS='halt_on_error=1')
def observe(args, allocate_at, read_at, write_fault, stat_fault):
    result = subprocess.run([executable,*args], capture_output=True, timeout=10,
                            env=dict(env, R2_FAIL_AT=str(allocate_at), R2_READ_AT=str(read_at),
                                     R2_WRITE_FAULT=str(write_fault), R2_STAT_FAULT=str(stat_fault)))
    expect_error = b'allocation_failed\n' if allocate_at else b''
    raw = result.stderr
    assert len(raw) >= 40 and raw[:-40] == expect_error, (args, allocate_at, read_at, result.returncode, result.stdout[:80], raw[:600])
    calls, live, opened, closed, io_calls = struct.unpack('<qqqqq', raw[-40:])
    assert live == 0 and opened == closed and calls >= allocate_at and result.returncode == int(allocate_at!=0), (
        args, allocate_at, read_at, calls, live, opened, closed, io_calls, result.returncode, result.stdout[:80])
    return calls, opened, io_calls, result.stdout

inputs = root/'input'
binary = inputs/'data'
data = binary.read_bytes()
cases = [
    ('empty', [inputs/'empty'], 0, 1, 1, b'ok:0:|done|delivered'),
    ('binary', [binary], 0, 1, 3, f'ok:{len(data)}:'.encode()+data+b'|done|delivered'),
    ('nul-path', [binary, 'nul'], 0, 0, 0, b'error:keep:fs_get: path contains a NUL byte|done|keep'),
    ('open-error', [inputs/'absent'], 0, 0, 0, b'error:keep:fs_get: cannot open file|done|keep'),
    ('directory-read-error', [inputs], 0, 1, 1, b'error:keep:fs_get: cannot read file|done|keep'),
    ('injected-late-read-error', [binary], 2, 1, 2, b'error:keep:fs_get: cannot read file|done|keep'),
]
writing = fixture in ('put', 'put-alias')
if writing:
    target = folder/'output'
    failure = b'fs_put: cannot write complete file|done|-37'
    cases = [
        ('empty', [target, 'empty'], 0, 1, 1, b'ok:0|done|0'),
        ('binary', [target, 'binary'], 0, 1, 1, b'ok:16000|done|16000'),
        ('nul-path', [target, 'nul'], 0, 0, 0, b'fs_put: path contains a NUL byte|done|-37'),
        ('open-error', [folder/'absent-parent/child', 'binary'], 0, 0, 0, b'fs_put: cannot open file|done|-37'),
        ('short-write', [target, 'binary'], 1, 1, 1, failure),
        ('close-error', [target, 'binary'], 2, 1, 1, failure),
    ]
    content = {'empty': b'', 'binary': b'A\0B\xff'*4000,
               'short-write': b'A\0B\xff'*2000, 'close-error': b'A\0B\xff'*4000}

metadata = fixture in ('metadata_checked', 'metadata_alias')
if metadata:
    regular = inputs/'predicates/file'
    failure_size = b'fs_size: cannot determine file size[]:0|done|-37'
    failure_mtime = b'fs_mtime: cannot stat path[]:0|done|-37'
    cases = [
        ('zero-size', [inputs/'empty', 'size'], 0, 0, 1, b'ok:0|done|0'),
        ('negative-mtime', [regular, 'mtime'], 0, 0, 1, b'ok:-1|done|-1'),
        ('nul-path', [regular, 'size', 'nul'], 0, 0, 0, failure_size),
        ('eio-size', [regular, 'size'], 1, 0, 1, failure_size),
        ('eio-mtime', [regular, 'mtime'], 1, 0, 1, failure_mtime),
        ('negative-host-size', [regular, 'size'], 2, 0, 1, failure_size),
        ('minimum-host-mtime', [regular, 'mtime'], 3, 0, 1, b'ok:-9223372036854775808|done|-9223372036854775808'),
        ('maximum-host-size', [regular, 'size'], 3, 0, 1, b'ok:9223372036854775807|done|9223372036854775807'),
    ]

injections = 0
protected = 0
failed_with_open = 0
for name, args, fault, expected_opens, expected_calls, expected in cases:
    read_at = fault if not writing and not metadata else 0
    write_fault = fault if writing else 0
    stat_fault = fault if metadata else 0
    if fixture == 'php-alias' and expected.startswith(b'error:'):
        expected = b'false|done|keep'
    if fixture == 'put-alias' and expected.startswith(b'fs_put:'):
        expected = b'false|done|-37'
    if fixture == 'metadata_alias' and expected.startswith((b'fs_size:', b'fs_mtime:')):
        expected = b'false|done|-37'
    attempts, opened, io_calls, output = observe(args, 0, read_at, write_fault, stat_fault)
    assert (opened, io_calls, output) == (expected_opens, expected_calls, expected), (name, opened, io_calls, output[:100])
    if writing and name in content:
        assert target.read_bytes() == content[name], name
    for fail_at in range(1, attempts+1):
        _, opened, _, output = observe(args, fail_at, read_at, write_fault, stat_fault)
        kept = b'|done|-37' if writing or metadata else b'|done|keep'
        allowed = (b'', kept)
        if expected.startswith(b'error:'):
            # Reading an owned error message may fail after the preceding echo operands.
            allowed += (b'error:keep:|done|keep',)
        assert output in allowed, (name, fail_at, opened, output[:100])
        protected += output.endswith(kept)
        failed_with_open += opened
    injections += attempts
    print(fixture, name, attempts, 'allocation failures, each closed once if opened and left zero live blocks', flush=True)
print(injections, 'counted allocation failures;', protected, 'preserved the destination through finally;',
      failed_with_open, 'required balanced stream cleanup; all cases ASan/UBSan/LSan clean', flush=True)
