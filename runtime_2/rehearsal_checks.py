"""Cross transitive source and binary dependencies in a disposable standalone installation."""
import json
import os
from pathlib import Path
import subprocess


def units(work, name):
    return {p.name:p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll')}


def libraries(work, app, module, check, build, save):
    words=work/'words'
    labels=work/'labels'
    words.mkdir()
    labels.mkdir()
    save(words/'module.json',dict(name='words',kind='library',sources=['words.phs'],general_api=True))
    save(labels/'module.json',dict(name='labels',kind='library',sources=['label.phs'],
                                   dependencies=dict(words=dict(path='../words')),general_api=True))
    body=words/'words.phs'
    body.write_text('export function caption(const string &$s):string{return strtoupper(trim($s));}')
    (labels/'label.phs').write_text('export function label(const string &$s,int $n):string{return caption($s).(string)$n;}')
    client='echo consume("  title  ");'
    before=module.copy()
    module.update(entry='main.phs',sources=['main.phs','helper.phs'],dependencies=dict(labels=dict(path='../labels')))
    (app/'helper.phs').write_text('function consume(string $s):string{return label($s,42);}')
    try:
        initial=check(client,out='TITLE42',name='linked')
        warm=check(client,out='TITLE42',name='linked')
        assert not warm['linked'] and not warm['compiled'] and warm['reused']==len(initial['compiled'])
        stamp=body.stat()
        body.write_text(body.read_text().replace('strtoupper','strtolower'))
        os.utime(body, ns=(stamp.st_atime_ns,stamp.st_mtime_ns))
        assert body.stat().st_size==stamp.st_size
        edit=check(client,out='title42',name='linked')
        assert edit['linked'] and not edit['compiled'] and edit['reused']==warm['reused']
        clean=check(client,out='title42',name='from_clean')
        assert units(work,'linked')==units(work,'from_clean')
        assert Path(edit['executable']).read_bytes()==Path(clean['executable']).read_bytes()
        installed=build('', 'installed',labels)
        interface=Path(installed['interface'])
        package=json.loads(interface.read_text())
        assert 'canonical-string' in package['services'] and len(package['archives'])==2
        module['dependencies']['labels']['path']='../installed/bin'
        words.rename(work/'detached_words')
        labels.rename(work/'detached_labels')
        binary=Path(check(client,out='title42',name='binary_client')['executable'])
        old=binary.read_bytes()
        for digest in package['archives']:
            archive=interface.parent/(digest+'.a')
            saved=archive.read_bytes()
            try:
                archive.write_bytes(saved[:-1]+bytes([saved[-1]^1]))
                build(client,'binary_client',reject='Missing or stale archive for labels')
                assert binary.read_bytes()==old
            finally:
                archive.write_bytes(saved)
        restored=check(client,out='title42',name='binary_client')
        assert Path(restored['executable']).read_bytes()==old
    finally:
        module.clear()
        module.update(before)


def provider(work,root,check,build):
    source=root/'string/storage.phs'
    original=source.read_text()
    changed=original.replace('convert_case($out,$s,97,false);','convert_case($out,$s,65,false);')
    assert original!=changed and len(original)==len(changed)
    package=root/'compiler/generated/text.json'
    published=package.read_bytes()
    client='echo strtoupper("MiXeD");'
    binary=Path(check(client,out='MIXED',name='role_edit')['executable'])
    saved=binary.read_bytes()
    def publish(text):
        source.write_text(text)
        subprocess.run([os.getenv('PHP','php'),root/'publish_text.php'],check=True)
    try:
        publish(changed)
        assert package.read_bytes()!=published
        edit=check(client,out='mixed',name='role_edit')
        assert edit['linked'] and binary.read_bytes()!=saved
        clean=check(client,out='mixed',name='role_clean')
        assert units(work,'role_clean')==units(work,'role_edit')
        assert Path(clean['executable']).read_bytes()==binary.read_bytes()
        package.write_bytes(published)
        build(client,'role_edit',reject='damaged canonical-string')
        assert binary.read_bytes()==Path(clean['executable']).read_bytes()
    finally:
        publish(original)
    assert package.read_bytes()==published
    check(client,out='MIXED',name='role_edit')
    assert binary.read_bytes()==saved
    assert not check(client,out='MIXED',name='role_edit')['linked']
