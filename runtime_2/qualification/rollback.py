"""Inject one acquisition failure across all units of a staged success fixture."""
import argparse
import os
from pathlib import Path
import re
import struct
import subprocess
import tempfile


# Count only requests made by the emitted IR, independent of the test process,
# sanitizers and libc. Keep every unit separate. Preserve the subject's argc.
PROBE = r'''
@acquired = private global i64 0
@outstanding = private global i64 0
@fail = private global i64 0
declare ptr @malloc(i64)
declare void @free(ptr)
declare i64 @write(i32, ptr, i64)
declare i32 @subject(i32, ptr)
define ptr @checked_malloc(i64 %bytes) {
  %before = load i64, ptr @acquired
  %after = add i64 %before, 1
  store i64 %after, ptr @acquired
  %limit = load i64, ptr @fail
  %deny = icmp eq i64 %limit, %after
  br i1 %deny, label %error, label %allocate
allocate:
  %p = call ptr @malloc(i64 %bytes)
  %null = icmp eq ptr %p, null
  br i1 %null, label %error, label %publish
publish:
  %n = load i64, ptr @outstanding
  %live = add i64 %n, 1
  store i64 %live, ptr @outstanding
  ret ptr %p
error:
  ret ptr null
}
define void @checked_free(ptr %p) {
  %null = icmp eq ptr %p, null
  br i1 %null, label %done, label %drop
drop:
  %n = load i64, ptr @outstanding
  %live = sub i64 %n, 1
  store i64 %live, ptr @outstanding
  call void @free(ptr %p)
  br label %done
done:
  ret void
}
define i32 @main(i32 %argc, ptr %argv) {
  %args = zext i32 %argc to i64
  %nth = sub i64 %args, 1
  store i64 %nth, ptr @fail
  %status = call i32 @subject(i32 1, ptr %argv)
  call void @report_heap()
  ret i32 %status
}
define internal void @report_heap() {
  %n = call i64 @write(i32 2, ptr @acquired, i64 8)
  %live = call i64 @write(i32 2, ptr @outstanding, i64 8)
  ret void
}
'''


def compile_probe(path, dest, sanitize, provider_units=(), subject_argument=None, *, after_globals=False, link_inputs=()):
    units = []
    entries = 0
    application_units = sorted((path/'gen').glob('llvm-*.ll'))
    for original in [*application_units, *provider_units]:
        text = original.read_text()
        entries += text.count('define i32 @main(')
        text = text.replace('define i32 @main(', 'define i32 @subject(')
        text = text.replace('@malloc(', '@checked_malloc(').replace('@free(', '@checked_free(')
        if sanitize:
            text, n = re.subn(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', r'\1 sanitize_address {', text, flags=re.M)
            assert n == len(re.findall(r'^define ',text,re.M)), original
        unit = dest/original.name
        unit.write_text(text)
        units.append(unit)
    assert entries == 1, path
    wrapper = dest/'probe.ll'
    driver = PROBE
    if subject_argument is not None:
        argument = subject_argument.encode() + b'\0'
        literal = ''.join(f'\\{byte:02X}' for byte in argument)
        driver = f'@argument = private constant [{len(argument)} x i8] c"{literal}"\n' + driver
        driver = driver.replace('  %status = call i32 @subject(i32 1, ptr %argv)', """  %subject.argv = alloca [3 x ptr]
  %program = load ptr, ptr %argv
  %subject.option = getelementptr [3 x ptr], ptr %subject.argv, i32 0, i32 1
  %subject.end = getelementptr [3 x ptr], ptr %subject.argv, i32 0, i32 2
  store ptr %program, ptr %subject.argv
  store ptr @argument, ptr %subject.option
  store ptr null, ptr %subject.end
  %status = call i32 @subject(i32 2, ptr %subject.argv)""")
    if after_globals:
        # A lower destructor priority runs after the source unit's global cleanup.
        driver = driver.replace('  call void @report_heap()\n', '')
        driver += ('@llvm.global_dtors = appending global [1 x {i32, ptr, ptr}] '
                   '[{i32, ptr, ptr} {i32 1, ptr @report_heap, ptr null}]\n')
    wrapper.write_text(driver)
    exe = dest/'test'
    flags = ['-fsanitize=address,undefined','-fno-omit-frame-pointer'] if sanitize else []
    subprocess.run(['clang','-Wno-override-module','-O1',*flags,*units,wrapper,*link_inputs,'-o',exe],check=True)
    return exe


def run(exe, nth, environment=None, *, status=0, diagnostic=b''):
    env = dict(os.environ if environment is None else environment)
    env.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=1')
    result = subprocess.run([exe]+['x']*nth, capture_output=True, timeout=10, env=env)
    log = result.stderr
    if len(log)<16 or log[:-16] != (b'allocation_failed\n' if nth else diagnostic):
        raise AssertionError((nth,result.returncode,result.stdout[:80],log[:500]))
    calls, live = struct.unpack('<qq',log[-16:])
    assert live == 0 and result.returncode == (1 if nth else status) and calls >= nth, (nth,calls,live,result.returncode)
    return calls, result.stdout


def verify(path, smoke=False, sanitize=False):
    with tempfile.TemporaryDirectory() as temp:
        exe = compile_probe(path, Path(temp), sanitize)
        total, answer = run(exe,0)
        expected = subprocess.run([path/'bin/program'],capture_output=True,check=True,timeout=10)
        assert not expected.stderr and answer == expected.stdout and total>0, path
        if path.name in ('unique_private_one','unique_private_moves','unique_boundary_return'):
            assert total == 1, (path,total)
        if path.name == 'text_return_loop_copy':
            assert total == 2, (path,total)
        if path.name == 'owner_descriptor_dispatch':
            assert total == 2, (path,total)
        if path.name in ('nested_shared_destruction', 'text_builder_take_rollback'):
            assert total == 3, (path,total)
        trials = sorted({1,total}) if smoke else range(1,total+1)
        nullable_replace_failed = False
        for nth in trials:
            _, output = run(exe,nth)
            # A staged replacement can retire the incoming owner first. Once
            # published, final strong release must happen exactly once.
            if path.name == 'keyed_release':
                assert output in (b'',b'N1',b'NN21'), (nth,output)
            elif path.name == 'filled_release':
                assert output == (b'' if nth==1 else b'1'), (nth,output)
            elif path.name == 'filled_map_delivery':
                assert output == b'BEGIN', (nth,output)
            elif path.name == 'text_return_loop_copy':
                assert output == b'old', (nth,output)
            elif path.name == 'nested_shared_destruction':
                assert output == (b'BA', b'SAFBA', b'SABAFBA')[nth-1], (nth,output)
            elif path.name == 'text_builder_take_rollback':
                assert output == (b'old|26|true' if nth == 3 else b''), (nth,output)
            elif path.name == 'owner_descriptor_dispatch':
                assert output == (b'D5' if nth == 2 else b''), (nth,output)
            elif path.name == 'unique_private_replace':
                # Both constructors allocate the same fields. Only the second runs in the try.
                assert total % 2 == 0, total
                old = b'1F8abcdefghijklmnopqrstuvwxyzD8'
                assert output == (b'' if nth <= total//2 else old), (nth,output)
            elif path.name == 'nullable_text_map_replace' and output.startswith(b'start|') and not output.startswith(b'start|copied|'):
                assert output == b'start|1|previous text longer than inline storage|replacement text longer than inline storage', (nth,output)
                nullable_replace_failed = True
        if path.name == 'nullable_text_map_replace' and not smoke:
            assert nullable_replace_failed, path
        print(path.name,total,'acquisitions,',len(trials),'injected, no outstanding blocks',flush=True)
        return len(trials)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('fixtures',nargs='*')
    parser.add_argument('--smoke',action='store_true')
    parser.add_argument('--sanitize',action='store_true')
    args=parser.parse_args()
    fixtures = args.fixtures or ['owner_delivery','owner_order_0','owner_field','owner_policy_failure','owner_descriptor_dispatch',
                                 'nested_record_replace','nested_shared_destruction','enum_replace','text_counted_rollback','text_return_loop_copy',
                                 'text_builder_take_rollback','authored_root_catch',
                                 'field_rollback','csv_rollback','filled_owned','keyed_release',
                                 'filled_release','filled_map_delivery','projected_discard','independent_slots',
                                 'unique_private_one','unique_private_moves','unique_private_replace','unique_boundary_return','nullable_text_map_replace']
    print('Total injections',sum(verify(args.work/name,args.smoke,args.sanitize) for name in fixtures))
