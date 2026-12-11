<?php
// SPDX-License-Identifier: MIT
// One typed API namespace, using the existing core read executor.
// Initial block operations are pure computations, not data/IO/AI grants.
require_once __DIR__.'/service-blocks.php';
require_once __DIR__.'/module-api.php';

function cms_core_block_api_definitions(): array {
    static $definitions=null;
    if($definitions!==null) return $definitions;
    $out=[];
    foreach(cms_core_service_blocks() as $id=>$block) foreach($block['operations'] as $name=>$spec) {
        if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||!is_array($spec)||
            array_diff(array_keys($spec),['version','description','fields','required','result','calculation','dataset_fields'])||
            !is_int($spec['version']??null)||$spec['version']<1||
            !is_string($spec['description']??null)||trim($spec['description'])==='')
            throw new InvalidArgumentException('Invalid core block operation declaration.');
        $fields=cms_module_api_fields($spec['fields']??null);$result=cms_module_api_fields($spec['result']??null);
        $required=$spec['required']??null;
        if(!$result||!is_array($required)||!array_is_list($required)||
            array_filter($required,static fn($v)=>!is_string($v)||!isset($fields[$v]))||
            count(array_unique($required))!==count($required))
            throw new InvalidArgumentException('Invalid core block operation fields.');
        if(array_key_exists('dataset_fields',$spec)) {
            $bound=$spec['dataset_fields'];
            if(!is_array($bound)||!array_is_list($bound)||!$bound||count($bound)>=count($required)||
                array_filter($bound,static fn($k)=>!is_string($k)||!in_array($k,$required,true))||
                count(array_unique($bound))!==count($bound)||isset($spec['calculation']))
                throw new InvalidArgumentException('Invalid thematic dataset field declaration.');
        }
        if(array_key_exists('calculation',$spec)) {
            require_once __DIR__.'/calculation-format.php';
            cms_calculation_declaration($spec['calculation'],$spec);
        }
        $out['block.'.$id.'.'.$name]=$spec+['service'=>$id,'access'=>'public','effect'=>'read',
            'block_owner'=>$id,'block_operation'=>$name];
    }
    return $definitions=$out;
}

// Like the existing module caller boundary, this is a source architecture
// guard for trusted PHP; it is not an executable-code sandbox.
// An immutable read scope for nested pure block calls. The provider receives
// only typed values, never PDO, browser state, actor or a write capability.
function cms_core_block_read_scope(?callable $run=null,?PDO $db=null): mixed {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    static $stack=[];
    if($run===null) return $stack?end($stack):null;
    $parent=$stack?end($stack):null;
    if(($parent!==null&&$parent['db']!==$db)||($db!==null&&!$db->inTransaction()))
        throw new LogicException('Thematic read snapshot mismatch.');
    // Only the root pure dispatch owns this admission memo. Descendants
    // inherit it; finally discards it on success and on every failure.
    $stack[]=$parent??['db'=>$db,'admission'=>(object)['selected'=>null,'states'=>[]]];
    try {return $run();} finally {array_pop($stack);}
}
function cms_core_block_api_assert_caller(string $operation,string $file,?int $version=null): void {
    $block=cms_core_service_block_caller($file);
    if($block!==null) {
        // A technical block may invoke only an explicitly pinned operation
        // of a direct dependency. Transitive readiness is not a call grant.
        $known=cms_core_service_blocks();$caller=$known[$block]??null;
        $def=cms_core_block_api_definitions()[$operation]??null;
        $need=$def['block_owner']??null;$name=$def['block_operation']??null;
        $pin=$need!==null?($caller['dependencies'][$need]??null):null;
        $required=$pin['operations'][$name]??null;
        if(!$caller||!$def||$required!==$def['version']||($version!==null&&$version!==$required)||
            cms_core_service_block_state($block,cms_core_block_read_scope()['db']??null)!=='ready')
            throw new DomainException('Undeclared or unavailable thematic dependency operation.');
        return;
    }
    if(!str_starts_with($operation,'block.')) return;
    $caller=cms_module_api_caller($file,dirname(__DIR__,2));
    if($caller===null) return;
    $def=cms_core_block_api_definitions()[$operation]??null;
    $p=cms_module_package($caller);
    if($def===null||!in_array($def['service'],$p['uses']??[],true)||
        ($p['api_operations'][$operation]??null)!==$def['version'])
        throw new DomainException('Undeclared core block API operation.');
}
function cms_core_block_api_batch(array $definition,array $inputs,?PDO $db=null): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $id=$definition['block_owner']??'';$name=$definition['block_operation']??'';
    $canonical=cms_core_block_api_definitions()['block.'.$id.'.'.$name]??null;
    if($canonical===null||$canonical!==$definition) throw new DomainException('Invalid core block operation.');
    static $providers=[];
    return cms_core_block_read_scope(static function()use($id,$name,$inputs,$db,&$providers): array {
        if(cms_core_service_block_state($id,$db)!=='ready') throw new DomainException('Core service block unavailable: '.$id);
        cms_core_service_block_load($id,$db);
        if(!isset($providers[$id])) {
            $path=dirname(__DIR__,2).'/'.dirname(cms_core_service_block_member($id)).'/api.php';
            $handlers=require $path;
            $expected=cms_core_service_blocks()[$id]['operations'];
            if(!is_array($handlers)||array_diff_key($handlers,$expected)||array_diff_key($expected,$handlers))
                throw new RuntimeException('Invalid core block provider.');
            foreach($handlers as $handler) if(!$handler instanceof Closure) throw new RuntimeException('Invalid core block handler.');
            $providers[$id]=$handlers;
        }
        $settings=[];
        if(isset(cms_core_service_blocks()[$id]['settings'])) {
            require_once __DIR__.'/component-settings.php';
            $settings=cms_component_block_values($id,$db);
        }
        $out=[];
        foreach($inputs as $input) $out[]=$providers[$id][$name]($input,$settings);
        return $out;
    },$db);
}
