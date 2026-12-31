"""Exercise declaration, segment and source-method grants for both collection providers."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from collection_arguments import GENERATOR, METADATA, ROOT


def cases(family, element, local, field):
    type_name = f'vector<{element}>' if family == 'vector' else f'hash<{element},string>'
    canonical = type_name.replace('<int>', '<int64>').replace('<int,', '<int64,')
    declaration = f'$original {type_name}=[]; '
    record = 'struct Item {public int $n;} ' if element == 'Item' else ''
    for body, error in [
        (declaration + '$original->clear();', None if local else 'unknown method clear'),
        (declaration + '$original->reserve(8);', None),
        (declaration + f'$copy {type_name}=$original;', None),
        (declaration + '$copy=$original;', None if local else f'Cannot infer a local type from {canonical}; write an explicit type'),
        (declaration + '$copy=true ? $original : $original;', None if local else 'Ternary arm requires a supported value result'),
        (declaration + '$copy=match(1){default=>$original};', None if local else 'Match arm requires a supported value result'),
        (f'class Holder {{public {type_name} $items;}}', None if field else 'Unsupported instance field type'),
    ]:
        yield record + body + ' return 0;', error
    if family == 'hash':
        value = '3' if element == 'int' else '$item'
        prefix = record + ('' if element == 'int' else '$item Item; ')
        yield prefix + declaration + f'$original[]={value}; return 0;', 'Append requires an appendable collection'
        yield prefix + f'$original hash<{element},int>=[]; $original[]={value}; return count($original);', None
    if element == 'int':
        # Static properties reach conversion only after admission. Globals reject before conversion.
        yield (f'class Holder {{public static {type_name} $items=1;}} return 0;',
               'Unsupported explicit conversion' if field else 'Unsupported static property type')
        yield f'global $items {type_name}=1; return 0;', 'Unsupported namespace-global storage type'


def store_paths(family, nested):
    leaf = 'vector<int>' if family == 'vector' else 'hash<int,int>'
    rows = f'vector<{leaf}>' if family == 'vector' else f'hash<{leaf},int>'
    prefix = f'$a {leaf}=[]; $rows {rows}=[]; '
    conditional_error = 'Indexed coalescing assignment requires a conditional store'
    for body, error in [
        ('$a[0]=3; $a[0]++;', None),
        ('$a[0] ??= 3;', conditional_error if nested else None),
        ('$rows[0][0]=3;', None if nested else 'Nested indexed write requires'),
        ('$rows[0][0]+=3;', None if nested else 'Nested indexed update requires'),
        ('$rows[0][0]++;', None if nested else 'Nested indexed update requires'),
        ('$rows[0][0] ??= 3;', conditional_error if nested else 'Nested indexed update requires'),
    ]:
        yield prefix + body + ' return 0;', error
    items = 'vector<Item>' if family == 'vector' else 'hash<Item,int>'
    yield (f'struct Item {{public int $n;}} $p Item; $a {items}=[]; $a[0] ??= $p; return 0;',
           conditional_error if nested else None)


def prove(work):
    generator = work / 'tools/api_generator'
    shutil.copytree(GENERATOR.parent, generator)
    (work / 'compiler/types').mkdir(parents=True)
    shutil.copyfile(ROOT / 'compiler/types/sdk_roles.json', work / 'compiler/types/sdk_roles.json')
    (work / 'runtime').symlink_to(ROOT / 'runtime', target_is_directory=True)
    generated = work / 'generated'
    boot = work / 'boot.php'
    bootstrap = (ROOT / 'compiler/boot.php').read_text().replace("__DIR__ . '/generated/", repr(str(generated) + '/') + " . '")
    boot.write_text(bootstrap.replace('__DIR__', repr(str(ROOT / 'compiler'))))
    layout = ROOT / 'build/clang/native-layout'
    for local_family in ('vector', 'hash', None):
        programs = []
        for family in ('vector', 'hash'):
            path = generator / f'templates/collections/{family}.concrete.json'
            recipe = json.loads((GENERATOR.parent / path.relative_to(generator)).read_text())
            if local_family is None:
                # Ordinary stores retain their insertion effect without either path grant.
                recipe['index_paths'] = []
                path.write_text(json.dumps(recipe))
                owner = 'vector<int>=[3]' if family == 'vector' else 'hash<int,int>=[0=>3]'
                prefix = f'$items {owner}; $alias =& $items; '
                guarded = 'Cannot structurally mutate or borrow the collection during writable foreach'
                programs.append((prefix + '$alias[0]=7; return 0;', None))
                for key in ([0] if family == 'vector' else [0, 1]):
                    body = f'foreach ($items as &$row) {{$alias[{key}]=7;}} return 0;'
                    programs.append((prefix + body, guarded if family == 'hash' else None))
                continue
            local = family == local_family
            recipe['declarations'] = {'inferred_local': local, 'instance_field': not local}
            recipe['index_paths'].remove('conditional_store' if local else 'nested_store')
            programs.extend(store_paths(family, nested=local))
            if not local:
                del recipe["source_methods"]["clear"]
            # Absence and explicit false both withdraw a grant.
            if family == 'hash':
                recipe['indexed_probes']['source_index'] = local
                recipe['coalescing_lookup']['source_index'] = not local
                prefix = '$h hash<int,string>=["zero"=>0]; '
                programs.extend([
                    (prefix + 'return $h["zero"];', None),
                    (prefix + 'return (int)isset($h["zero"]);', None if local else 'requires a carrier or owned callable'),
                    (prefix + 'return $h["absent"] ?? 7;', 'Coalescing requires a published nullable' if local else None),
                ])
                if local:
                    recipe['key_presence']['source'] = 'contains_entry'
                    recipe['copied_lookup']['source'] = 'copy_entry'
                    recipe['shared_lookup']['source'] = 'shared_entry'
                    programs.extend([
                        (prefix + 'return (int)contains_entry($h,"zero");', None),
                        (prefix + 'return copy_entry($h,"zero") ?? 7;', None),
                        ('class User {} $h hash<User,int>=[]; $user=shared_entry($h,7); return 0;', None),
                    ])
                del recipe['declarations']['instance_field' if local else 'inferred_local']
            del recipe['segment']['write' if local else 'read']
            owner, view = ('vector<int>', 'read_segment<int>') if family == 'vector' else ('hash<int,int>', 'read_hash_segment<int,int>')
            prefix = f'function reader({view} $s):int {{return count($s);}} $items {owner}=[]; '
            error = None if local else 'Segment requires a matching local vector or hash'
            programs.extend([
                (prefix + 'parallel {reader(segment($items,0,0));}; return 0;', error),
                (prefix + 'parallel {job (read: $s=segment($items,0,0)) {return count($s);} }; return 0;', error),
                (prefix + 'foreach ($items as $v) {return $v;} return 0;', None),
            ])
            writer = view.removeprefix('read_')
            prefix = f'function writer({writer} $s):int {{return count($s);}} $items {owner}=[]; '
            error = 'Segment requires a matching local vector or hash' if local else None
            programs.extend([
                (prefix + 'parallel {writer(segment($items,0,0));}; return 0;', error),
                (prefix + 'parallel {job (write: $s=segment($items,0,0)) {return count($s);} }; return 0;', error),
            ])
            path.write_text(json.dumps(recipe))
            for element in ('int', 'Item'):
                programs.extend(cases(family, element, local, not local))
        subprocess.run(['php', generator / GENERATOR.name, 'emit-compiler', METADATA,
                        ROOT / 'build/clang/runtime-publication.json', layout / 'facts.json',
                        layout / 'context.json', generated], check=True)
        check = r'''
use scpp\compiler\{Source_Frontend, diagnostic, diagnostic_group, entry_target, flavor, source_file};
require $argv[1];
foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$source, $expected]) {
    $message = null;
    try { (new Source_Frontend())->prepare(new source_file('test', $source, flavor::php), new entry_target(31)); }
    catch (diagnostic|diagnostic_group $error) { $message = $error->getMessage(); }
    if ($expected === null ? $message !== null : !str_contains($message ?? '', $expected)) {
        throw new RuntimeException($source . "\nExpected " . var_export($expected, true) . ", got " . var_export($message, true));
    }
}
'''
        subprocess.run(['php', '-r', check, boot], input=json.dumps(programs), text=True, check=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='collection-declarations-') as directory:
        prove(Path(directory))
