"""Cross-unit correctness and cleanup for authored Runtime 2 text results."""

PRODUCER = r'''function authored_text(int $mode):result<string> {
    if ($mode === 0) { return ""; }
    if ($mode === 1) { return "inline"; }
    if ($mode === 2) { return "text occupying heap storage beyond the inline extent"; }
    return new Exception("long authored diagnostic containing a raw\0byte");
}
function forward_text(int $mode):result<string> { return authored_text($mode); }
function pending_text(int $mode, int $divisor):result<string> {
    $result = authored_text($mode);
    try {
        try { return $result; }
        finally { echo is_success($result) ? "S" : "F"; }
    } finally { echo 1 / $divisor; }
}
function checked_text(int $mode):int {
    if ($mode === 0) {
        $result = forward_text(3);
        $text string = "keep";
        try { $extracted string = $result; $text = $extracted; }
        finally { echo $text, "/", $result->error()->get_line(); }
    } else {
        try { $text string = forward_text(3); }
        finally { echo "temporary"; }
    }
    return 99;
}
'''

ERROR = 'long authored diagnostic containing a raw\0byte'
HEAP = 'text occupying heap storage beyond the inline extent'


def verify(case, work, module, build):
    source = work / 'app' / 'result_provider.phs'
    original = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(PRODUCER)
    try:
        case('authored_text_result', f'''$kept string = "unchanged";
$result = forward_text(3);
take($kept, $error, $ok) = $result;
if ($ok || $kept !== "unchanged" || !$error || is_success($result)) {{ return 1; }}
if ($error->get_file() !== "app/result_provider.phs" || $error->get_line() !== 5) {{ return 2; }}
if ($result->error()->get_message() !== "long authored diagnostic containing a raw\\0byte") {{ return 3; }}
take($kept, $error, $ok) = forward_text(0);
if (!$ok || $error || $kept !== "") {{ return 4; }}
$inline = forward_text(1);
if (take($value) = $inline) {{ if ($value !== "inline") {{ return 5; }} }} else {{ return 5; }}
take($kept, $error, $ok) = pending_text(2, 1);
if (!$ok || $error || $kept !== "{HEAP}") {{ return 6; }}
take($kept, $error, $ok) = pending_text(3, 1);
if ($ok || !$error || $kept !== "{HEAP}") {{ return 7; }}
echo $error->get_message();
return 0;''', out='S1F1' + ERROR)
        for mode, marker in ((2, 'S'), (3, 'F')):
            case(f'authored_text_cancel_{mode}', f'''$kept string = "keep";
try {{ take($kept) = pending_text({mode}, 0); }}
finally {{ echo $kept; }}
return 99;''', code=1, out=marker + 'keep', err='division_by_zero\n')

        # The scalar entry unit has no canonical string signature or carrier.
        case('authored_text_retain', 'return checked_text(0);', code=1, out='keep/5', err=ERROR + '\n')
        case('authored_text_consume', 'return checked_text(1);', code=1, out='temporary', err=ERROR + '\n')
        case('authored_text_no_error', 'forward_text(1)->error(); return 99;',
             code=1, err='result_no_error\n')
        producer = [path.read_text() for path in (work/'authored_text_result'/'gen').glob('llvm-*.ll')]
        joined = '\n'.join(producer)
        assert 'define i64 @fn_authored_text(ptr %out, i64 %p0)' in joined
        assert 'call i64 @fn_authored_text(ptr %call.' in joined
        assert 'trunc i64 %call.' in joined
        assert 'ptr @root.error.finish' in joined
        assert 'call i64 @text.result.deliver(ptr %out' in joined
        module['sources'] = ['main.phs']
        case('authored_text_same_unit', PRODUCER + '''
echo authored_text(0), authored_text(1), authored_text(3);
echo match (authored_text(3)) { "" => "empty", default => "default" };
if (authored_text(1)) { echo "true"; }
if (authored_text(0)) { return 98; }
return checked_text(1);''', code=1, out='inline' + ERROR + 'defaulttruetemporary', err=ERROR + '\n')
        module['sources'].append(source.name)

        for name, denied, witness in (
            ('parameter', 'function unsupported(result<string> $r):void {}', 'Result parameters are unavailable'),
            ('reference', 'function unsupported(result<string> &$r):void {}', 'Result parameters are unavailable'),
            ('field', 'struct X { public result<string> $member; }', 'Result protocols cannot be stored'),
            ('nullable_result', 'function unsupported():result<?string> {return null;}', 'Unavailable runtime specialization'),
            ('other_payload', 'function unsupported():result<int> {return 1;}', 'Unavailable runtime specialization'),
            ('subclass', 'class Child extends Exception{} function unsupported():result<string> { return new Child(); }',
             'Unavailable runtime service: exceptions'),
        ):
            build(denied, name=f'deny_authored_text_{name}', reject=witness)
    finally:
        module.clear()
        module.update(original)
        source.unlink()
