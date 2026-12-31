"""Constructor-initialized union fields, owner lifetime and cross-unit layout recovery."""
import argparse
from pathlib import Path
import tempfile

from app_namespace_native import artifacts, invoke, service
from collection_goal_native import revisions
from extends_native import source_edit
from interfaces_native import forms, fresh


def readonly_class_revisions(work):
    # Both PHP field orders inherit readonly after method and static member parsing.
    app, output = work / 'readonly-class', work / 'readonly-class-out'
    app.mkdir()
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    source_edit(app / 'main.phs', 'class Expr {public int $mark=8;} class NameExpr extends Expr {} '
                'class FieldExpr extends Expr {} $h=new Holder(new NameExpr()); echo $h->target->mark; return 0;')
    field = 'NameExpr|FieldExpr $target'
    explicit = ('class Holder {public readonly ' + field + '; '
                'public function __construct(NameExpr|FieldExpr $item){$this->target=$item;}}')
    implied = 'readonly ' + explicit.replace('public readonly', 'public')
    edits = [
        (explicit, None),
        (implied, None),
        (implied.replace(field, '$target NameExpr|FieldExpr'), None),
        ('readonly ' + explicit, None),
        (implied.replace('readonly class', 'class'), 'Expected variable name'),
        (implied.replace('$this->target=$item;', ''), 'Readonly property is not initialized'),
        (implied.replace('$this->target=$item;', '$this->target=$item;$this->target=$item;'), 'exactly once'),
        (implied.replace('public function', 'public readonly function'), 'Readonly applies to instance fields'),
        (implied, None),
    ]
    process = service(app, output)
    try:
        for index, (text, reason) in enumerate(edits):
            source_edit(app / 'holder.phs', text)
            before = artifacts(output)
            result = invoke(process)
            directory = work / f'readonly-class-fresh-{index}'
            clean = fresh(app, directory)
            if reason:
                assert reason in result.get('error', '') and result['error'] == clean.get('error'), (result, clean)
                assert artifacts(output) == before
            else:
                assert 'error' not in result and 'error' not in clean, (result, clean)
                assert artifacts(output) and artifacts(output) == artifacts(directory)
        assert invoke(process)['preparation']['prepared'] == 0
    finally:
        process.stdin.close()
        assert process.wait() == 0


def prove(work, flavor):
    s, _, klass, method, _, _ = forms(flavor)
    fn, v, access = s['function'], s['v'], s['access']
    first, reverse = 'NameExpr|FieldExpr', 'FieldExpr|NameExpr'
    target = v+'this'+access+'target'
    arg = v+'item'
    field = {'php': 'public readonly '+first+' $target;', 'cpp': 'public: readonly '+first+' target;',
             'js': 'readonly target:'+first+';'}[flavor]
    signature = {'php': 'public function __construct('+reverse+' $item)', 'cpp': 'WriteTarget('+reverse+' item)',
                 'js':'constructor(item:'+reverse+')'}[flavor]
    assign = target+'='+arg+';'

    def holder(body):
        return klass('WriteTarget',field+signature+'{'+body+'}')

    h = v+'h'
    read = fn('readBoth','int',[('h','WriteTarget')],h+access+'target'+access+'mark=9;return visit('+
              h+access+'target)+'+h+access+'target'+access+'read();')
    visit = fn('visit','int',[('item',first)],'return '+arg+access+'mark;')
    base = fn('asBase','Expr',[('item',first)],'return '+arg+';')
    make = fn('makeHolder','WriteTarget',[],s['infer']('item','new NameExpr()')+'return new WriteTarget('+arg+');')
    run = fn('exercise','weak<Expr>',[],s['infer']('h','makeHolder()')+'echo readBoth('+h+');return weak(asBase('+h+access+'target));')
    main = s['infer']('w','exercise()')+'if (lock('+v+'w)) {return 1;}return 8;'
    good = holder(assign)
    left = klass('NameExpr','','Expr')
    right = klass('FieldExpr','','Expr')
    sources = dict(aaa_holder=good, api=read+visit+base, factory=make+run, main=main,
                   common=klass('Expr',s['field']('mark','int','4')+method('read','return '+v+'this'+access+'mark;')),
                   left=left, right=right, middle=klass('Middle','','Expr'), other=klass('Other','','Expr'))
    revisions(work,flavor,sources,[
        (None,None,b'18'),(None,None,b'18'),
        ('aaa_holder',holder(''),'Readonly property is not initialized'),
        ('aaa_holder',holder(assign+assign),'exactly once'),
        ('aaa_holder',holder(target+'='+target+';'),'Readonly property is not initialized'),
        ('aaa_holder',holder(target+'=new Other();'),'Argument must belong'),
        ('aaa_holder',good,b'18'),
        ('api',read+visit+base+fn('replace','void',[('h','WriteTarget')],h+access+'target=new FieldExpr();'),'Cannot modify readonly'),
        ('api',read+visit+base,b'18'),
        ('left',klass('NameExpr','','Middle'),b'18'),('right',klass('FieldExpr','','Middle'),b'18'),
        ('right',klass('FieldExpr',''),'common class base'),(None,None,'common class base'),
        ('right',None,None),('right',right,b'18'),('left',left,b'18'),
        ('factory',make.replace('new NameExpr()', 'new FieldExpr()')+run,b'18'),
        ('child',klass('DeepName','','NameExpr'),b'18'),
        ('narrow',klass('NarrowTarget',field+signature.replace('WriteTarget','NarrowTarget').replace(reverse,'DeepName')+'{'+assign+'}'),b'18'),
        ('child',klass('DeepName','','Other'),'Argument must belong'),
        ('child',klass('DeepName','','FieldExpr'),b'18'),
    ])
    for revision, owner in [(0,'Expr'),(10,'Middle'),(15,'Expr')]:
        units = (artifact for artifact in (work/f'{flavor}-fresh-{revision}'/'units').rglob('*') if artifact.is_file())
        assert any(('::App::owner_'+owner+' target{};') in unit.read_text() for unit in units), (flavor,revision,owner)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path)
    parser.add_argument('--readonly-class-only', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-readonly-union-') as tmp:
        work = args.output or Path(tmp)
        work.mkdir(exist_ok=True)
        readonly_class_revisions(work)
        if not args.readonly_class_only:
            for flavor in ('php','cpp','js'):
                prove(work,flavor)
