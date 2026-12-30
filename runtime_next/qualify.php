<?php
declare(strict_types=1);

// Offline SDK qualification. Only reviewed SDK metadata may define a projection.
function require_abi(bool $ok, string $where): void
{
    if (!$ok) throw new RuntimeException("Invalid native ABI contract: $where");
}

function identifier(string $name): string
{
    require_abi((bool)preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name), $name);
    return $name;
}

function qualify(array $meta, string $dir, string $cxx, array $libraries): array
{
    require_abi(!array_diff(array_keys($meta), ['units','namespace','headers','records','functions','roles','package','opaque']), 'unknown package field');
    foreach ($meta['units'] as $unit) require_abi((bool)preg_match('/^[a-zA-Z0-9_]+\.phs$/D',$unit), 'SDK unit');
    $probe = "#include <cstdio>\n#include <cstddef>\n#include <type_traits>\n";
    foreach ($meta['headers'] as $header) {
        require_abi((bool)preg_match('~^[a-zA-Z0-9_/]+\.h(pp)?$~D', $header), 'header');
        $probe .= "#include <$header>\n";
    }
    $probe .= "static_assert(sizeof(long long) == 8);\n";
    $probe .= "static_assert(sizeof(void*) == 8 && sizeof(long) == 8 && sizeof(int) == 4 && sizeof(size_t) == 8);\nint main() {\n";
    $types = ['int'=>'i32','clockid_t'=>'i32','long long'=>'i64','ssize_t'=>'i64','size_t'=>'i64',
        'double'=>'double','char*'=>'ptr','const char*'=>'ptr','const void*'=>'ptr','void*'=>'ptr'];
    foreach ($meta['opaque'] ?? [] as $type) $types[identifier($type).'*'] = 'ptr';
    foreach ($meta['records'] ?? [] as $type => $record) {
        identifier($type);
        require_abi($record['initialization'] === 'zero', $type);
        $types["$type*"] = $types["const $type*"] = 'ptr';
        $probe .= "static_assert(std::is_standard_layout_v<$type> && std::is_trivial_v<$type>);\n";
        $probe .= "printf(\"record $type %zu %zu\\n\", sizeof($type), alignof($type));\n";
        foreach ($record['fields'] as $field => $native) {
            identifier($field);
            require_abi((bool)preg_match('/^[a-zA-Z_ ]+$/D', $native), $field);
            $probe .= "static_assert(std::is_same_v<decltype($type::$field), $native>);\n";
            $probe .= "printf(\"field $type $field %zu %zu\\n\", offsetof($type,$field), sizeof($type::$field));\n";
        }
    }
    $namespace = explode('\\', $meta['namespace']);
    require_abi(array_slice($namespace,0,2) === ['scpp','native'] && count($namespace) === 3, 'namespace');
    identifier($namespace[2]);
    $calls = [];
    foreach ($meta['functions'] as $name => $fn) {
        $key = 'func:'.$meta['namespace'].'\\'.identifier($name);
        require_abi(!array_diff(array_keys($fn),['symbol','service','release','custom','result','record','read_on_success','write','inputs','arguments','output']), $key);
        if (isset($fn['service'])) {
            $alloc = $meta['roles'][$fn['service']];
            $release = $meta['roles'][$fn['release']];
            require_abi($fn['service'] === 'memory.allocate' && $fn['release'] === 'memory.release'
                && $alloc['parameters'] === array_column($fn['arguments'], 0) && $alloc['result'] === 'void*'
                && $release['parameters'] === ['void*'] && $release['result'] === 'void', $key);
            $fn['symbol'] = $alloc['symbol'];
            $fn['result'] = $alloc['result'];
            $fn['release'] = $release['symbol'];
        }
        $symbol = identifier($fn['symbol']);
        $result = $fn['result'];
        $record = $fn['record'] ?? null;
        $fields = $meta['records'][$record]['fields'] ?? [];
        require_abi(isset($types[$result]) && array_is_list($fn['inputs']) && array_is_list($fn['arguments'])
            && !array_diff($fn['inputs'], ['int','string','ReadableBytes','WritableBytes','float64']), $key);
        $output = $fn['output'] ?? null;
        $writers = array_keys($fn['inputs'], 'WritableBytes', true);
        if ($output !== null || $writers) {
            require_abi(is_array($output) && count($output) === 4 && count($writers) === 1
                && ($output['parameter'] ?? null) === $writers[0] && ($output['written'] ?? null) === 'return'
                && ($output['success'] ?? null) === 'nonnegative' && in_array($result, ['long long','ssize_t'], true)
                && !$record && !isset($fn['release']) && !isset($fn['service']), $key);
            $limit = $output['limit'] ?? null;
            require_abi($limit === 'available' || (is_int($limit) && ($fn['inputs'][$limit] ?? null) === 'int'), $key);
        }
        require_abi($result !== 'double', $key);
        if (isset($fn['custom'])) require_abi($fn['custom'] === true && $libraries !== [], $key);
        $params = [];
        require_abi(count($fn['inputs']) <= 32, $key);
        require_abi(!isset($fn['read_on_success']) || !isset($fn['write'][$fn['read_on_success']]), $key);
        $slots = [];
        foreach ($fn['arguments'] as $index => [$type,$projection]) {
            require_abi(isset($types[$type]), $key);
            $params[] = $type;
            if ($types[$type] !== 'ptr') $probe .= "static_assert(sizeof($type) == ".($types[$type] === 'i32' ? 4 : 8).");\n";
            if (is_array($projection)) {
                $constant = $projection['constant'];
                require_abi(in_array($types[$type], ['i32','i64'], true) && (is_int($constant) || identifier($constant)), $key);
                $probe .= "static_assert(($constant) >= 0 && ($constant) <= 2147483647);\n";
                $probe .= "printf(\"constant $name $index %lld\\n\", (long long)($constant));\n";
            } elseif (is_int($projection)) {
                require_abi(($type === 'double' && ($fn['inputs'][$projection] ?? null) === 'float64')
                    || (in_array($type, ['int','long long'], true) && ($fn['inputs'][$projection] ?? null) === 'int'), $key);
            } elseif ($output && $projection === 'output_data:'.$writers[0]) {
                require_abi(in_array($type, ['void*','char*'], true), $key);
            } elseif ($output && $projection === 'output_limit:'.$writers[0]) {
                require_abi($type === 'size_t', $key);
            } elseif ($projection === 'record') {
                require_abi($fields && in_array($type, ["$record*", "const $record*"], true), $key);
            } elseif ($projection === 'null') {
                require_abi($types[$type] === 'ptr' && isset($fn['release']), $key);
            } else {
                require_abi(preg_match('/^(data|length):([0-9]+)$/D', $projection, $m) === 1
                    && in_array($fn['inputs'][$m[2]] ?? null, ['string','ReadableBytes'], true)
                    && ($m[1] === 'length' ? $type === 'size_t' : in_array($type,['const char*','const void*'],true)), $key);
            }
            $slots[] = [$types[$type],$projection];
        }
        if ($output) {
            $sources = array_column($slots, 1);
            foreach (['output_data:', 'output_limit:'] as $prefix) {
                require_abi(count(array_keys($sources, $prefix.$writers[0], true)) === 1, 'unbounded writable projection');
            }
        }
        foreach ($slots as [, $from]) {
            if (is_string($from) && str_starts_with($from,'data:')) {
                require_abi(in_array('length:'.substr($from,5), array_column($slots,1), true), 'unbounded byte projection');
            }
        }
        require_abi(($record !== null) === in_array('record',array_column($slots,1),true), $key);
        foreach ($fn['write'] ?? [] as $field => $input) {
            require_abi(($fields[$field] ?? '') === 'unsigned long' && preg_match('/^length:([0-9]+)$/D',$input,$m)
                && ($fn['inputs'][$m[1]] ?? null) === 'string', $key);
        }
        if (isset($fn['read_on_success'])) require_abi(($fields[$fn['read_on_success']] ?? '') === 'long' && $result === 'int', $key);
        if ($types[$result] !== 'ptr') $probe .= "static_assert(sizeof($result) == ".($types[$result] === 'i32' ? 4 : 8).");\n";
        $signature = implode(',', $params);
        $probe .= "static_assert(std::is_convertible_v<decltype(&::$symbol), $result (*)($signature)>);\n";
        $probe .= "auto volatile p_$name = &::$symbol; (void)p_$name;\n";
        require_abi(isset($fn['release']) === ($types[$result] === 'ptr'), $key);
        if (isset($fn['release'])) {
            $drop = identifier($fn['release']);
            $probe .= "static_assert(std::is_convertible_v<decltype(&::$drop), void (*)($result)>);\n";
            $probe .= "auto volatile d_$name = &::$drop; (void)d_$name;\n";
        }
        $calls[$name] = ['key'=>$key, 'symbol'=>$symbol, 'inputs'=>$fn['inputs'], 'args'=>$slots,
            'result'=>$types[$result], 'record'=>$record, 'read'=>$fn['read_on_success'] ?? null,
            'output'=>$output, 'write'=>$fn['write'] ?? [], 'release'=>$fn['release'] ?? null];
    }
    $file = "$dir/probe.cpp";
    file_put_contents($file, $probe."}\n");
    $process = proc_open([$cxx,'-MD','-MF',"$dir/probe.d",'-MT',"$dir/abi.json",'-stdlib=libc++','-std=c++23','-I'.__DIR__.'/native',$file,...$libraries,'-o',"$dir/probe"], [], $pipes);
    require_abi(proc_close($process) === 0, 'header/signature/link mismatch');
    exec(escapeshellarg("$dir/probe"), $lines, $status);
    require_abi($status === 0, 'layout probe');
    $records = [];
    foreach ($lines as $line) {
        [$kind,$owner,$a,$b,$c] = array_pad(explode(' ', $line),5,null);
        if ($kind === 'constant') $calls[$owner]['args'][$a][1] = ['constant'=>(int)$b];
        elseif ($kind === 'record') $records[$owner] = ['name'=>$owner,'size'=>(int)$a,'align'=>(int)$b];
        else $records[$owner]['offsets'][$a] = (int)$b;
    }
    $bindings = [];
    foreach ($calls as $call) {
        if ($call['record']) $call['record'] = $records[$call['record']];
        $bindings[$call['key']] = $call;
    }
    return ['units'=>$meta['units'],'headers'=>$meta['headers'],'calls'=>$bindings,'libraries'=>$libraries];
}

if (realpath($argv[0]) === __FILE__) {
    [, $profile, $output, $compiler] = $argv;
    $source = __DIR__.'/metadata/'.identifier($profile).'.json';
    $metadata = file_get_contents($source);
    $meta = json_decode($metadata,true,flags:JSON_THROW_ON_ERROR);
    $plan = qualify($meta, dirname($output), $compiler, array_slice($argv,4));
    if (isset($meta['package'])) {
        exec('pkg-config --modversion '.escapeshellarg($meta['package']), $version, $status);
        require_abi($status === 0 && count($version) === 1, 'native dependency version');
        $plan['package'] = [$meta['package'] => $version[0]];
    }
    $plan['qualifier'] = hash_file('sha256', __FILE__);
    $plan['digest'] = hash('sha256',$metadata);
    $bytes = json_encode($plan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
    if (!is_file($output) || file_get_contents($output) !== $bytes) {
        require_abi(file_put_contents("$output.tmp",$bytes) === strlen($bytes) && rename("$output.tmp",$output), 'publish');
    }
}
