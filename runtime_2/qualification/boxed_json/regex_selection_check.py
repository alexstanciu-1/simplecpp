"""Qualify the installed packed-history PHP boxed regex selection routes."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

import check
from public_check import app, denies, observe
from removal_check import native_program


REGEX = check.REPO/'runtime_2/qualification/regex'
FIXTURE = REGEX/'boxed_selection'
GRANT = {'runtime': {'modules': ['regex']}}
MODES = (([], 'debug'), (['--release'], 'release'))
NAMES = ('preg_grep_mixed', 'filter_mixed', 'filter_mixed_limit', 'filter_mixed_count',
         'filter_mixed_rule_literal', 'filter_mixed_rule_list')
EXPECTED = (b'true|sfirst=[2026];i4=[2626];|true|i2=[true];szero=[null];sbin\0key=[a\0b];|true|i0=[a];i2=[aa];'
            b'|true|0|false|prior|true|2|sfirst=[20X];i4=[X26];|true|sfoo=[xx];|true|i0=[a];'
            b'|true|0|0|true|i4=[a];s04=[aa];|false|prior|false|1|prior|true|4|sfirst=[zb];i4=[bz];'
            b'|true|4|sfirst=[xb];i4=[bx];|true|4|sfirst=[b];i4=[b];|true|0|0|false|1|prior|false|0|prior')


def generation(sdk):
    package = sdk/'runtime_2/regex'
    manifest = json.loads((package/'module.json').read_text())
    pin = manifest['publication']
    interface = (package/pin/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    metadata = json.loads(interface)
    archives = {package/pin/(digest+'.a') for digest in metadata['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return pin, metadata, archives


def installed(sdk, project, options):
    built = check.run([sdk/'scpp', 'build', project, *options])
    assert not built.stderr, built
    return Path(os.fsdecode(built.stdout.strip()))


def output(exe, expected, *args):
    run = check.run([exe, *args], check=False)
    assert (run.returncode, run.stdout, run.stderr) == expected, run


def allocate(sdk, work, profile, options, exports, sanitize):
    allocation = work/('allocation-'+profile)
    project = app(work, 'fault-'+profile, (FIXTURE/'allocation.phs').read_text(), GRANT)
    installed(sdk, project, options)
    allocation.mkdir()
    generated = project/f'.scpp/{profile}/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    call = re.compile(r'^  (%[^\n]*? = call [^\n]*? @(' + '|'.join(exports) + r')\([^\n]*\))$', re.MULTILINE)
    inputs = []
    total = 0
    for name in manifest['sources'].values():
        text, changes = call.subn(r'  call void @scpp_regex_allocation_window(i32 1)\n  \1\n'
                                  r'  call void @scpp_regex_allocation_window(i32 0)', (generated/name).read_text())
        if changes:
            text += '\ndeclare void @scpp_regex_allocation_window(i32)\n'
        if sanitize:
            text = re.sub(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', r'\1 sanitize_address {', text, flags=re.MULTILINE)
        unit = allocation/name
        unit.write_text(text)
        inputs.append(unit)
        total += changes
    assert total == 3, total
    wrap = ['pcre2_match_8', 'pcre2_code_free_8', 'pcre2_match_data_free_8', 'malloc', 'free']
    program = allocation/'instrumented'
    san = ['-fsanitize=address,undefined', '-fno-omit-frame-pointer'] if sanitize else []
    check.run(['clang', '-Wno-override-module', '-O2' if profile == 'release' else '-O0', '-Wall', '-Wextra', '-Werror',
               *san, *inputs, REGEX/'preg_offset_allocation.c', *manifest['link_inputs'],
               *(f'-Wl,--wrap={symbol}' for symbol in wrap), '-o', program])
    counts = []
    for argc, drops in enumerate((1, 1, 2)):
        args = ['arg']*argc
        env = dict(os.environ, SCPP_REGEX_SELECTION_DROPS=str(drops), ASAN_OPTIONS='halt_on_error=1:detect_leaks=1')
        for ordinal in range(1, 129):
            run = subprocess.run([program, *args], capture_output=True, timeout=5,
                                 env={**env, 'SCPP_REGEX_FAIL_ALLOCATION': str(ordinal)})
            observed = (run.returncode, run.stdout, run.stderr)
            if observed == (0, b'3', b''):
                assert ordinal > 1, (profile, argc, run)
                counts.append(ordinal-1)
                break
            assert observed == (1, b'prior', b'allocation_failed\n'), (profile, argc, ordinal, run)
        else:
            raise AssertionError((profile, argc, 'Allocation sweep did not reach success'))
    print(f'{profile}: {counts} counted denials for grep, scalar filter and ordered filter', flush=True)


def qualify(preview, work, sanitize):
    work.mkdir()
    stage = ['bash', check.REPO/'runtime_2/stage.sh']
    staging = work/'staging'
    check.run([*stage, staging, '--boxed-sdk'])
    check.run(['php8.5', staging/'publish_regex.php'])
    sdk = work/'relocated sdk'
    staging.rename(sdk)
    pin, meta, archives = generation(sdk)
    assert len(archives) == 2 and 'authored-sentinel-mixed' in meta['services']
    exports = {}
    for name in NAMES:
        row = meta['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<mixed>' and row['abi'] == 'ordinary-v2', row
        exports[name] = row['symbol']
    shutil.rmtree(sdk/'regex')
    shutil.rmtree(sdk/'regex-build')
    fixture = app(work, 'boxed-selection', (FIXTURE/'main.phs').read_text(),
                  {'runtime': {'modules': ['regex', 'json', 'numeric']}}, general=True)
    output(native_program(preview, fixture, work), (0, EXPECTED, b''))
    for options, profile in MODES:
        binary = installed(sdk, fixture, options)
        output(binary, (0, EXPECTED, b''))
        generated = fixture/f'.scpp/{profile}/compiler/generated'
        bundle = json.loads((generated/'llvm-manifest.json').read_text())
        assert archives <= set(map(Path, bundle['link_inputs'])), bundle
        assert not any(bundle[k] for k in ('bindings', 'native_sources', 'support_sources', 'helper_calls')), bundle
        ir = ''.join((generated/name).read_text() for name in bundle['sources'].values())
        assert all('@'+symbol+'(' in ir for symbol in exports.values())
        assert 'pcre2_compile_8' not in ir
    named = app(work, 'named-order', r'''
function text(string $label,string $v):string {echo $label; return $v;}
function subject(mixed $v):mixed {echo "S"; return $v;}
$input mixed=["a"=>"a"];
$count=8;
$out mixed="";
take($out,$ok)=preg_filter(count:$count, subject:subject($input), replacement:text("R","z"), pattern:text("P","/a/"),limit:1);
echo $ok,"|",$count,"|",(string)$out["a"];
''', GRANT)
    observe(sdk, named, b'SRPtrue|1|z')
    denies(sdk, app(work, 'no-grant', '$input mixed=[]; preg_grep("/a/",$input);', {}), b'Unknown function: preg_grep')
    denies(sdk, app(work, 'no-private-role', '$input mixed=[]; regex\\preg_grep_mixed("/a/",$input);', GRANT),
           b'Unknown function: regex\\preg_grep_mixed')
    deny_carrier = 'function input():result_or_false<mixed>{return false_sentinel;} preg_grep("/a/",input());'
    denies(sdk, app(work, 'no-implicit-carrier', deny_carrier, GRANT), b'Use an explicit (mixed) cast')

    module = sdk/'runtime_2/regex/module.json'
    publication = module.read_bytes()
    try:
        module.write_text(json.dumps({**json.loads(publication), 'publication': '0'*64}))
        denies(sdk, fixture, b'Stale library interface')
    finally:
        module.write_bytes(publication)
    observe(sdk, fixture, EXPECTED)
    source = fixture/'main.phs'
    original = source.read_text()
    source.write_text(original.replace('preg_grep("/26$/", $input)', 'preg_grep("/fail/", $input)'))
    observe(sdk, fixture, EXPECTED.replace(b'sfirst=[2026];i4=[2626];', b's04=[fail];', 1))
    source.unlink()
    denies(sdk, fixture, b'main.phs')
    source.write_text(original)
    observe(sdk, fixture, EXPECTED)
    observe(sdk, app(work, 'fresh-selection', original,
                     {'runtime': {'modules': ['regex', 'json', 'numeric']}}, general=True), EXPECTED)

    stock = work/'stock'
    check.run([*stage, stock])
    check.run(['php8.5', stock/'compiler/metadata/publish.php', stock/'compiler/generated'])
    check.run(['php8.5', stock/'publish_text.php'])
    check.run(['php8.5', stock/'publish_regex.php'])
    stock_pin, stock_meta, _ = generation(stock)
    assert all('regex\\'+name not in stock_meta['functions'] for name in NAMES)
    typed = app(work, 'typed-control', (REGEX/'preg_grep.phs').read_text(), GRANT)
    for options, _ in MODES:
        output(installed(stock, typed, options), (0, b'verified', b''))
        output(installed(sdk, typed, options), (0, b'verified', b''))
    for options, profile in MODES:
        allocate(sdk, work, profile, options, list(exports.values()), sanitize)
    print(f'Packed regex {pin}, stock regex {stock_pin}. Native parity and detached installed recovery passed.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
