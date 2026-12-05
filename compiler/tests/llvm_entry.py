"""Compile, execute and edit the first LLVM entry through the file CLI."""
import json
from pathlib import Path
import shlex
import subprocess
import sys
import tempfile

php, clang, facts, runtime = sys.argv[1:5]
group = sys.argv[5] if len(sys.argv) > 5 else "all"
compiler = Path(__file__).resolve().parents[1]
literal_source = (compiler / "examples/llvm/echo.phs").read_bytes()
message_source = (compiler / "examples/llvm/message.phs").read_bytes()


def standalone(work):
    source = work / "main.phs"
    ir = work / "entry.ll"
    executable = work / "program"
    command = [php, compiler / "main.php", "llvm", "php", source, facts, ir]
    source.write_bytes((compiler / "examples/llvm/return.phs").read_bytes())

    def build_and_check(status, stdout=b""):
        subprocess.run(command, check=True, capture_output=True)
        subprocess.run([clang, "-stdlib=libc++", ir, runtime, "-o", executable], check=True)
        result = subprocess.run([executable], capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (status, stdout, b"")

    build_and_check(5)
    stamp = ir.stat().st_mtime_ns
    subprocess.run(command, check=True, capture_output=True)
    assert ir.stat().st_mtime_ns == stamp
    source.write_text("for (;;) { break; } return 5;")
    build_and_check(5)
    original = ir.read_bytes()
    for program, diagnostic in [
        ("return 2147483648;", "outside native int"),
    ]:
        source.write_text(program)
        result = subprocess.run(command, text=True, capture_output=True)
        assert result.returncode == 1 and diagnostic in result.stderr, result
        assert ir.read_bytes() == original
    for initializer, status in [('true', 1), ('"17"', 17), ('9', 9)]:
        source.write_text(f'$exit int={initializer};return $exit;')
        build_and_check(status)
        assert f'ret i32 {status}' in ir.read_text() and 'call ' not in ir.read_text(), ir.read_text()
    source.write_text("return 007;")
    build_and_check(7)

    source.write_bytes(literal_source)
    build_and_check(0, b"A\0B")
    source.write_text('echo ""; return 2;')
    build_and_check(2)
    source.write_text(r'echo "é\"\\"; return 0;')
    build_and_check(0, 'é"\\'.encode())

    source.write_bytes(message_source)
    build_and_check(0, b"A\0B")
    assert "call ptr @scpp_llvm_literal_string(" in ir.read_text()
    source.write_bytes(message_source.replace(br"A\0B", b""))
    build_and_check(0)
    # Exercise heap-backed storage as well as the runtime's inline string.
    source.write_bytes(message_source.replace(br"A\0B", b"x" * 64 + br"\0B"))
    build_and_check(0, b"x" * 64 + b"\0B")



def resident_edits(work):
    # Drive real frontend/preparation work queues in one PHP process and let Ninja
    # decide whether the published IR requires an object build and link.
    app = work / "app"
    app.mkdir()
    (app / "module.json").write_text("{}")
    local = app / "main.phs"
    local.write_bytes((compiler / "examples/llvm/price.phs").read_bytes())
    (work / "build.ninja").write_text(
        f"clang = {shlex.quote(clang)}\n"
        "rule compile\n  command = $clang -c $in -o $out\n  description = compile-entry\n"
        "rule link\n  command = $clang -stdlib=libc++ $in -o $out\n  description = link-entry\n"
        "build price.o: compile price.ll\n"
        f"build price: link price.o {runtime.replace('$', '$$').replace(' ', '$ ')}\n"
    )
    driver = compiler / "tests/llvm_entry_resident.php"
    with subprocess.Popen([php, driver, app, facts, work / "price.ll"],
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as resident:
        try:
            def check_edit(prepared, emitted, native, expected, stdout=b""):
                resident.stdin.write("build\n")
                resident.stdin.flush()
                report = json.loads(resident.stdout.readline())
                assert report == {"prepared": prepared, "reused": 1 - prepared, "emitted": emitted}, report
                build = subprocess.run(["ninja", "price"], cwd=work, capture_output=True, text=True, check=True)
                assert build.stdout.count("compile-entry") == native, build.stdout
                assert build.stdout.count("link-entry") == native, build.stdout
                result = subprocess.run([work / "price"], capture_output=True)
                assert (result.returncode, result.stdout, result.stderr) == (expected, stdout, b"")
                print(f"prepared={prepared} emitted={emitted} objects={native} links={native} exit={expected} stdout={result.stdout.hex()}")

            if group in ("all", "resident"):
                check_edit(1, 1, 1, 5)
                check_edit(0, 0, 0, 5)
                local.write_text(local.read_text().replace("= 5;", "= 17;"))
                check_edit(1, 1, 1, 17)
                local.write_text(local.read_text().replace("= 17;", "= 017;"))
                check_edit(1, 1, 0, 17)
                local.write_bytes(literal_source)
                check_edit(1, 1, 1, 0, b"A\0B")
                check_edit(0, 0, 0, 0, b"A\0B")
                edited = literal_source.replace(br"\0", b"+")
                local.write_bytes(edited)
                check_edit(1, 1, 1, 0, b"A+B")
                # The resident frontend compares size and mtime. Add whitespace so this
                # equivalent spelling is observable even within one timestamp tick.
                local.write_bytes(edited.replace(b'"', b"'") + b"\n")
                check_edit(1, 1, 0, 0, b"A+B")
                local.write_bytes(message_source)
                check_edit(1, 1, 1, 0, b"A\0B")
                check_edit(0, 0, 0, 0, b"A\0B")
                edited_message = message_source.replace(br"A\0B", br"A\0BC")
                local.write_bytes(edited_message)
                check_edit(1, 1, 1, 0, b"A\0BC")
                local.write_bytes(edited_message.replace(b" = ", b"  = "))
                check_edit(1, 1, 0, 0, b"A\0BC")
                copy_source = (compiler / "examples/llvm/copy.phs").read_bytes()
                local.write_bytes(copy_source)
                check_edit(1, 1, 1, 0, b"A\0B")
                assert "call ptr @scpp_llvm_copy_string(" in (work / "price.ll").read_text()
                check_edit(0, 0, 0, 0, b"A\0B")
                # Cross the inline capacity so the edited initializer also exercises
                # copy construction and release of a heap-backed string.
                edited_copy = copy_source.replace(br"A\0B", b"A" * 32 + br"\0B")
                local.write_bytes(edited_copy)
                check_edit(1, 1, 1, 0, b"A" * 32 + b"\0B")
                local.write_bytes(edited_copy.replace(b" = ", b"  = ", 1))
                check_edit(1, 1, 0, 0, b"A" * 32 + b"\0B")
            if group in ("all", "strings"):
                assignment = (compiler / "examples/llvm/reassign.phs").read_bytes()
                local.write_bytes(assignment)
                check_edit(1, 1, 1, 0, b"A\0Bnew")
                check_edit(0, 0, 0, 0, b"A\0Bnew")
                edited = assignment.replace(br"A\0B", b"A" * 32 + br"\0B")
                local.write_bytes(edited)
                check_edit(1, 1, 1, 0, b"A" * 32 + b"\0Bnew")
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, b"A" * 32 + b"\0Bnew")
                append = (compiler / "examples/llvm/append.phs").read_bytes()
                local.write_bytes(append)
                # Changing = to .= is an observable source edit and changes the operation.
                check_edit(1, 1, 1, 0, b"A\0BA\0Bnew")
                check_edit(0, 0, 0, 0, b"A\0BA\0Bnew")
                # Start inline; appending "new" grows only the original past 22 bytes.
                initial = b"A" * 19 + b"\0B"
                edited = append.replace(br"A\0B", b"A" * 19 + br"\0B")
                local.write_bytes(edited)
                check_edit(1, 1, 1, 0, initial + initial + b"new")
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, initial + initial + b"new")
                self_append = (compiler / "examples/llvm/self_append.phs").read_bytes()
                local.write_bytes(self_append)
                check_edit(1, 1, 1, 0, b"A\0B" * 3)
                # Original and copy have equal bytes at the append site. Verify the
                # prepared RHS actually supplies the destination's address.
                append_call = next(line for line in (work / "price.ll").read_text().splitlines()
                                   if "call void @scpp_llvm_append_string(" in line)
                lhs, rhs = append_call.split("(")[1].rstrip(")").split(", ")
                assert lhs == rhs, append_call
                check_edit(0, 0, 0, 0, b"A\0B" * 3)
                for prefix_length in (16, 64):
                    initial = b"X" * prefix_length + b"\0B"
                    edited = self_append.replace(br"A\0B", b"X" * prefix_length + br"\0B")
                    local.write_bytes(edited)
                    check_edit(1, 1, 1, 0, initial * 3)
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, initial * 3)
                append_copy = (compiler / "examples/llvm/append_copy.phs").read_bytes()
                local.write_bytes(append_copy)
                check_edit(1, 1, 1, 0, b"A\0BnewA\0B")
                check_edit(0, 0, 0, 0, b"A\0BnewA\0B")
                initial = b"edited\0B"
                edited = append_copy.replace(br"A\0B", br"edited\0B")
                local.write_bytes(edited)
                check_edit(1, 1, 1, 0, initial + b"new" + initial)
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, initial + b"new" + initial)
                append_to_copy = (compiler / "examples/llvm/append_to_copy.phs").read_bytes()
                local.write_bytes(append_to_copy)
                check_edit(1, 1, 1, 0, b"A\0Bnewnew")
                check_edit(0, 0, 0, 0, b"A\0Bnewnew")
                edited = append_to_copy.replace(br"A\0B", br"edited\0B")
                local.write_bytes(edited)
                check_edit(1, 1, 1, 0, b"edited\0Bnewnew")
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, b"edited\0Bnewnew")
                library = (compiler / "examples/llvm/string_library.phs").read_bytes()
                local.write_bytes(library)
                output = b"Ab\0c|204162006320|6\nAB: AB\0c :1\na/b/|2\n11-1| Ab\0c !\n Zb\0c :90\n"
                check_edit(1, 1, 1, 0, output)
                check_edit(0, 0, 0, 0, output)
                # Edit one initializer, keeping the strict-comparison literal unchanged.
                edited = library.replace(br"Ab\0c", br"Ab\0d", 1) + b"\n"
                local.write_bytes(edited)
                output = b"Ab\0d|204162006420|6\nAB: AB\0d :1\na/b/|2\n1-1| Ab\0d !\n Zb\0d :90\n"
                check_edit(1, 1, 1, 0, output)
                local.write_bytes(edited + b"\n")
                check_edit(1, 1, 0, 0, output)
        finally:
            resident.stdin.close()
    assert resident.returncode == 0


with tempfile.TemporaryDirectory() as temporary:
    work = Path(temporary)
    if group in ("all", "standalone"):
        standalone(work)
    if group in ("all", "resident", "strings"):
        resident_edits(work)
