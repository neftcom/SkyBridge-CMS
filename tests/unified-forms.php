<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];
require DR.'/system/core/locale.php';
require DR.'/system/core/localized-text.php';
require DR.'/system/core/form-config.php';
require DR.'/templates/base-minimal/components/field-control.php';
$schema=[];foreach(cms_material_field_types() as $kind) $schema[$kind]=['type'=>$kind,'label'=>ucfirst($kind),'required'=>true];
$schema['text']['max_chars']=2;$schema['text']['max_bytes']=8;
$schema['textarea']['max_bytes']=262144;
$schema['phone']=['type'=>'phone','label'=>'Phone','required'=>true,'autocomplete'=>'tel'];
foreach(['choice','choices'] as $kind) $schema[$kind]=['type'=>$kind,'label'=>ucfirst($kind),'required'=>false,'options'=>['alpha'=>'Alpha','beta'=>'<Beta>']];
if (($argv[1]??'')==='--fixture') {
    $schema['choice']['options']['long']=str_repeat('LongLabel',30);
    foreach(['public'=>'base-form','admin'=>'core-field-form'] as $id=>$class) {
        echo '<form id="'.$id.'" class="'.$class.'">';$fields=$schema;require DR.'/templates/base-minimal/components/typed-form-fields.php';
        echo '<label>Flag'.cms_field_control('config[flag]',['type'=>'checkbox'],'0').'</label><button type="submit">Submit</button></form>';
    }exit;
}
if (($argv[1]??'')==='--validate') {
    parse_str(stream_get_contents(STDIN),$post);
    try {echo json_encode(['ok'=>true,'values'=>cms_form_values($schema,$post['values']??null),'flag'=>$post['config']['flag']??null],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    catch(InvalidArgumentException $e) {echo json_encode(['ok'=>false]);}
    exit;
}
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn,string $label): void {try {$fn();}catch(InvalidArgumentException|LogicException $e){ck(true,$label);return;}throw new LogicException('Expected rejection: '.$label);}
foreach(['text'=>'text','number'=>'text','date'=>'date','email'=>'email','url'=>'url','phone'=>'tel','integer'=>'number'] as $kind=>$type) {
    $html=cms_field_control('values[example]',['type'=>$kind,'required'=>true],'"><img src=x>');
    ck(str_contains($html,'type="'.$type.'"')&&str_contains($html,'name="values[example]"')&&str_contains($html,' required'),'typed control '.$kind);
    ck(!str_contains($html,'<img')&&str_contains($html,'&quot;&gt;&lt;img src=x&gt;'),'escaped value '.$kind);
}
ck(str_contains(cms_field_control('decimal',['type'=>'number'],'9007199254740993.25'),'inputmode="decimal"'),'exact decimals remain text');
ck(str_contains(cms_field_control('config[position]',['type'=>'integer','min'=>0,'max'=>90],'12'),'min="0" max="90"'),'bounded integer presentation');
ck(str_contains(cms_field_control('text',$schema['text'],'🌐🌐'),'maxlength="4"'),'UTF-16 browser upper bound');
ck(!str_contains(cms_field_control('text',['type'=>'text','max_chars'=>PHP_INT_MAX]),'maxlength='),'no integer overflow');
ck(cms_field_control('config[flag]',['type'=>'checkbox'],'0')==='<input type="hidden" name="config[flag]" value="0"><input type="checkbox" name="config[flag]" value="1">','unchecked block flag sentinel');
ck(str_contains(cms_field_control('config[flag]',['type'=>'checkbox'],'1'),' checked'),'checked block flag');
ck(cms_field_control('select',['type'=>'select','options'=>[],'empty'=>false])==='<select name="select"></select>','empty select does not invent options');
ck(str_contains(cms_field_control('boolean',['type'=>'boolean'],'0'),'<option value="0" selected>'),'zero not confused with absence');
ck(!str_contains(cms_field_control('flag',['type'=>'boolean','empty'=>false],'0'),'value=""'),'mandatory two-state selector');
ck(str_contains(cms_field_control('values[body]',['type'=>'textarea','rows'=>3],'</textarea><script>x</script>'),'&lt;/textarea&gt;&lt;script&gt;'),'textarea escapes closing tag');
ck(!str_contains(cms_field_control('values[body]',['type'=>'textarea']),'rows='),'default textarea rows preserved');
$multi=cms_field_control('values[choices]',$schema['choices'],"alpha\nbeta");
ck(substr_count($multi,'name="values[choices][]"')===2&&substr_count($multi,' selected')===2&&str_contains($multi,' multiple'),'multiple sentinel and selection');
ck(str_contains($multi,'&lt;Beta&gt;'),'option label escaped');
$choice=['field_type'=>'choice','options'=>['alpha'=>['title'=>'Base','title_i18n'=>'{"ru":"Русский","en":"English","de":"Deutsch","fr":"Français","it":"Italiano","be":"Беларуская"}']]];
foreach(cms_languages() as $lang=>$label) {
    $html=cms_material_control($choice,'choice','alpha',$lang);
    ck(str_contains($html,'value="alpha" selected')&&str_contains($html,cms_h($label==='Русский'?'Русский':$label)),'localized choice '.$lang);
}
foreach([...cms_material_field_types(),'choice','choices'] as $kind) ck(cms_form_input_kind($kind),'canonical input kind '.$kind);
foreach(['file','image','reference','references','phone','unknown'] as $kind) ck(!cms_form_input_kind($kind),'not a direct schema input '.$kind);
reject(fn()=>cms_field_control('x',['type'=>'"><script>']),'unknown display type not injected');
reject(fn()=>cms_material_control($choice,'choice','<bad>','en'),'invalid stored choice rejected');
foreach([false,[],['type'=>'script'],['type'=>'text','max_chars'=>'2'],['type'=>'text','max_chars'=>-1],['type'=>'text','max_bytes'=>0],['type'=>'choice'],['type'=>'choices','options'=>'bad']] as $bad)
    reject(fn()=>cms_form_values(['x'=>$bad],[]),'malformed field definition fails even when absent');
ck(cms_form_values(['x'=>$schema['text']],['x'=>'🌐🌐'])===['x'=>'🌐🌐'],'supplementary characters counted by code point');
reject(fn()=>cms_form_values(['x'=>['type'=>'text','max_chars'=>2]],['x'=>'🌐🌐🌐']),'character policy enforced');
reject(fn()=>cms_form_values(['x'=>['type'=>'text','max_bytes'=>3]],['x'=>'🌐']),'byte policy independently enforced');
ck(cms_form_values(['x'=>$schema['number']],['x'=>'9007199254740993.2500'])===['x'=>'9007199254740993.25'],'precision preserved');
ck(cms_form_values(['x'=>$schema['boolean']],['x'=>'0'])===['x'=>'0'],'false preserved');
ck(cms_form_values(['x'=>$schema['choices']],['x'=>['']])===['x'=>''],'empty multiple selection');
ck(cms_form_values(['x'=>$schema['choices']],['x'=>['','beta','alpha']])===['x'=>"beta\nalpha"],'multiple order preserved');
reject(fn()=>cms_form_values(['x'=>['type'=>'choices','options'=>['a'=>'A','b'=>'B'],'max_chars'=>2]],['x'=>['a','b']]),'multiple selection obeys declared character policy');
reject(fn()=>cms_form_values(['x'=>$schema['choices']],['x'=>['','alpha','alpha']]),'duplicate options rejected');
reject(fn()=>cms_form_values(['x'=>$schema['choices']],['x'=>['unknown']]),'unknown option rejected');
reject(fn()=>cms_form_values(['x'=>$schema['text']],['x'=>'ok','private'=>'secret']),'unprojected field rejected');
reject(fn()=>cms_form_values(['x'=>$schema['text']],['x'=>['nested']]),'array injection rejected');
$h='cms_h';$field=['key'=>'size','label'=>'Size','type'=>'number','value'=>5,'min'=>1,'max'=>20,'required'=>true];
ob_start();require DR.'/templates/admin/components/block-field.php';$html=ob_get_clean();
ck(str_contains($html,'name="config[size]" type="number" value="5" required min="1" max="20"'),'actual block settings use integer control');
$field=['key'=>'show','label'=>'Show','type'=>'checkbox','value'=>0,'required'=>false];ob_start();require DR.'/templates/admin/components/block-field.php';$html=ob_get_clean();
ck(substr_count($html,'name="config[show]"')===2&&!str_contains($html,' checked'),'actual block settings preserve sentinel');
$tr='cms_t';$c=['page'=>['enabled'=>0,'revision'=>0,'slug'=>'','presentation'=>'card','access'=>2,'published'=>1,'sitemap'=>0,'menu'=>1]];
ob_start();require DR.'/templates/admin/components/content-page-fields.php';$html=ob_get_clean();
ck(str_contains($html,'name="page[access]"')&&str_contains($html,'value="2" selected')&&str_contains($html,'value="card" selected'),'actual page policy selects preserve values');
ck(!str_contains($html,'<option value="">'),'page booleans/permissions do not offer invalid blank option');
$systemControls=cms_content_system_profile_controls(cms_content_input_profile(['title'=>0,'summary'=>2,'body'=>1]));
foreach(['title'=>0,'summary'=>2,'body'=>1] as $key=>$mode) {
    ck(preg_match('~<select name="author_profile\['.$key.'\]">(.*?)</select>~s',$systemControls,$matches)===1&&str_contains($matches[1],'<option value="'.$mode.'" selected>'),'current system field mode '.$key);
}
ck(!str_contains($systemControls,'author_fields')&&!str_contains($systemControls,'<option value="">'),'one complete author profile form');
$translationControls=cms_content_input_controls(cms_content_editor_fields(true,true),['title'=>'','summary'=>'','body'=>'<p>text</p>'],['title'=>'"<Title>','summary'=>'<Summary>']);
ck(str_contains($translationControls,'placeholder="&quot;&lt;Title&gt;"')&&str_contains($translationControls,'placeholder="&lt;Summary&gt;"'),'translation uses escaped shared placeholders');
ck(!str_contains($translationControls,' required')&&str_contains($translationControls,'class="editor" rows="10"')&&str_contains($translationControls,'&lt;p&gt;text&lt;/p&gt;'),'translation uses optional common editorial fields');
$meta=['csrf'=>'a"<&','act'=>'save_entry','revision'=>7,'complete'=>'1'];
$rendered=cms_field_hidden($meta);$expected='';
foreach($meta as $name=>$value) $expected.='<input type="hidden" name="'.cms_h($name).'" value="'.cms_h($value).'">';
ck($rendered===$expected,'hidden metadata preserves order, names, values and escaping');
reject(fn()=>cms_field_hidden(['bad'=>['nested']]),'hidden metadata rejects nonscalar data');
ck(cms_field_translations(['en'=>'English','ru'=>'Russian'],['en'=>'A"<&'])==='<label>English<input name="translations[en]" value="A&quot;&lt;&amp;"></label><label>Russian<input name="translations[ru]" value=""></label>','translation inputs preserve blank fallback and escape values');
$flags=cms_field_flags(['public'=>'yes','archived'=>'no'],['public'=>1,'archived'=>0]);
ck(substr_count($flags,' checked')===1&&str_contains($flags,'name="public" checked')&&str_contains($flags,'name="archived">'),'checkbox presence contract unchanged');
foreach(['text'=>'text','number'=>'text','date'=>'date','email'=>'email','url'=>'url'] as $kind=>$type) {
    $html=cms_material_control(['field_type'=>$kind],'value','','en',['rows'=>2]);
    ck(str_contains($html,'type="'.$type.'"')&&str_contains($html,'name="values[value]"'),'delegated typed field '.$kind);
}
ck(str_contains(cms_material_control(['field_type'=>'boolean'],'value','0','en'),'value="0" selected'),'delegated boolean uses canonical selector');
ck(str_contains(cms_material_control(['field_type'=>'text'],'value',"line one\nline two",'en',['rows'=>2]),"<textarea name=\"values[value]\" rows=\"2\">line one\nline two</textarea>"),'existing multiline text remains editable without browser truncation');
$key='news';$h='cms_h';$tr='cms_t';
$c=['page'=>['enabled'=>false,'revision'=>0,'slug'=>'','presentation'=>'standard','access'=>1,'published'=>false,'sitemap'=>false,'menu'=>false]];
ob_start();require dirname(__DIR__).'/templates/admin/components/content-page-fields.php';ob_end_clean();
ck($key==='news','page options preserve material type in history and translation links');
echo "PASS: $n shared field, localization, exact numeric, validation and management-render checks.\n";
