<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/search-blocks.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line): never {
    throw new ErrorException($message,0,$severity,$file,$line);
});
$n=0;
function search_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function search_reject(callable $fn): void {
    try {$fn();} catch(LogicException|RuntimeException|JsonException $e) {search_check(true,'rejected');return;}
    throw new LogicException('Invalid search input accepted.');
}
$key='output:content-blocks:body';
$types=['page'=>['fields'=>['title','text'],'function_fields'=>['text'=>['body']]]];
$off=cms_section_output_modes_from_config('{"module_output":{"output:content-blocks:body":"0"}}');
$on=cms_section_output_modes_from_config('{"module_output":{"output:content-blocks:body":"1"}}');
search_check($off===[$key=>'0']&&$on===[$key=>'1'],'Object policy survives decoding');
search_check(cms_search_project_types('content-blocks',$types,false,$off,[])['page']['fields']===['title'],'Local body restriction');
search_check(cms_search_project_types('content-blocks',$types,false,$on,[])['page']['fields']===['title','text'],'Independent allowed structure');
search_check(cms_search_project_types('content-blocks',$types,false,$on,[$key=>'deny'])['page']['fields']===['title'],'Site deny prevails');
search_check(cms_search_project_types('content-blocks',$types,false,$on,[$key=>'auto'])['page']['fields']===['title','text'],'Auto restores stored local preference');
foreach(['{}','{"module_output":{}}','{"module_output":[]}'] as $raw)
    search_check(cms_section_output_modes_from_config($raw)===[],'Empty or absent map');
foreach(['null','[]','{broken','{"module_output":null}','{"module_output":true}','{"module_output":[1]}',
    '{"module_output":{"output:content-blocks:body":0}}','{"module_output":{"wrong":"1"}}',
    '{"module_output":{"output:content-blocks:body":null}}'] as $raw)
    search_reject(fn()=>cms_section_output_modes_from_config($raw));
$block=['id'=>10,'slug'=>'index','name'=>'Fixture','module_id'=>'content-blocks'];
$item=['kind'=>'page','title'=>'Test'];$type=['fields'=>['title']];
$run=static fn(array $i,array $t)=>cms_search_block_result($block,$i,$t);
$expected=$run($item+['params'=>[]],$type);
search_check($run($item,$type)===$expected&&$run($item+['params'=>null],$type)===$expected,'Missing/null selectors are empty');
search_check(str_contains($run($item+['params'=>['pi'=>'sample','ft'=>1,'bp'=>'2']],$type)['url'],'pi_10=sample&ft_10=1&bp_10=2'),'Standard selectors');
$custom=$type+['selectors'=>['work','edition']];
search_check(str_contains($run($item+['params'=>['edition'=>2,'work'=>1]],$custom)['url'],'work_10=1&edition_10=2'),'Custom declaration order');
foreach(['bad',true,['unknown'=>'1'],['ft'=>'0'],['ft'=>str_repeat('9',40)]] as $value)
    search_reject(fn()=> $run($item+['params'=>$value],$type));
foreach([[],['work'=>1],['work'=>1,'edition'=>2,'other'=>3],['work'=>str_repeat('9',40),'edition'=>2]] as $value)
    search_reject(fn()=> $run($item+['params'=>$value],$custom));
restore_error_handler();
echo "SEARCH_POLICY_REGRESSION=PASS checks=$n\n";
