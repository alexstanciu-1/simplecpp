"""Checked expressions and declaration visibility in a standalone installation."""
import subprocess


def modules(check, build, module, helper):
    helper.write_text('function slots():int{return cli_argument_count();}')
    native = check('echo slots(),cli_argc();', out='11', name='argc')
    run = subprocess.run([native['executable'], 'x', 'y'], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'33', b''), run
    helper.write_text('global $n int = 3;function read_count():int{return $n;}')
    check(r'echo read_count();\$n+=2;echo read_count();',out='35',name='scalar_global')
    source = 'function read(int $v):int16{return (int16)$v;} echo (int)read(-32768);'
    module['dependencies'] = dict(runtime=dict(modules=['numeric']))
    check(source, out='-32768', name='width')
    module.pop('dependencies')
    build(source, 'width', reject='requires module runtime-numeric')


def verify(case):
    power = 'function power(int $a,int $b):int{return $a**$b;} '
    case('powers', power+'''
        $n byte = 3; $n **= 4;
        echo power(-2,63),power(0,0),(int)$n,power(9223372036854775807,1);
    ''', out='-92233720368547758081819223372036854775807')
    for name, exponent, error in [('power_square',64,'power_overflow'),
                                  ('power_accumulate',63,'power_overflow'),
                                  ('power_negative',-1,'power_negative_exponent')]:
        case(name, power+'''
            function side(int $v):int{echo $v;return $v;}
            try{echo power(side(2),side(%d));}finally{echo 9;}
        ''' % exponent, 1, f'2{exponent}9', error+'\n')
    case('divide_float', '''
        function divide(float $b):int{return (int)(3.0/$b);}
        try{echo divide(0.5),divide(-0.0);}finally{echo 9;}
    ''',1,'69','division_by_zero\n')
    case('order_float','''
        function order(float $a):int{return $a <=> 0.0;}
        function bad(float $a):int{return order($a*$a-$a*$a);}
        echo null,order(-0.0),order(-1.0),order(1.0),bad(1e300);
    ''',1,'null0-11','unordered_comparison\n')
    case('byte_neighbors','''
        struct Fields {public byte $a;public byte $b;public int $x;public byte $c;}
        $s Fields; $s->x=777; $s->c=(byte)255; $s->b=(byte)9; $s->a=(byte)1;
        echo (int)$s->a,(int)$s->b,$s->x,(int)$s->c;
    ''',out='19777255')
    case('enum_widths','''
        enum State:int{case Low=-129;case High=256;}
        struct Pair{public State $a=State::Low;public State $b=State::High;}
        $s Pair;
        echo layout_sizeof(Pair),layout_alignof(Pair),layout_offsetof(Pair,b),layout_field_sizeof(Pair,a);
        try{$s->b=enum_from_value(State::class,65792);}
        finally{echo enum_name($s->a),enum_name($s->b);}
    ''',1,'4222LowHigh','Invalid value for enum helper\n')
