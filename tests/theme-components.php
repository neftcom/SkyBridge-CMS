<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];$_COOKIE=[];$_SERVER['REQUEST_METHOD']='GET';
require DR.'/system/editor-drafts.php';
require_once DR.'/system/core/theme-fields.php';
require DR.'/templates/base-minimal/components/field-control.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|RuntimeException $e){ck(true,'reject invalid context');return;}throw new LogicException('Accepted invalid input.');}
$components=cms_theme_components();$root=DR.'/templates';
$paths=array_map('basename',glob($root.'/base-minimal/components/*.php'));sort($paths);$keys=array_keys($components);sort($keys);
ck($paths===$keys,'all current PHP components are declared');
foreach($components as $name=>$spec) {
    $file='components/'.$name;$id='base-minimal/'.$file;$path=$root.'/'.$id;
    ck(cms_theme_editor_source($root,$file)===$path,'shared file resolved');
    ck(cms_theme_editor_id($file)===$id,'theme-scoped draft identity');
    ck(cms_theme_editor_files()[$file][0]===$spec[0],'same purpose as manifest');
    ck(cms_theme_file_views($file)===[]&&cms_theme_content_path($file)===null,'not public block view');
    ck(in_array('templates/'.$id,cms_theme_required_files(),true),'mandatory shared source');
    $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>$id,'base'=>hash_file('sha256',$path)]);
    ck($context['id']===$id&&sps_editor_draft_data($context,['source'=>['<?php echo 1;']])===['source'=>['<?php echo 1;']],'source-only draft');
    foreach($spec[2] as $caller) ck(is_file(DR.'/'.$caller),'declared principal caller exists');
}
foreach(['components/wysiwyg.php','components/photo-dialog.php','components/media-picker.php'] as $file) {
    ck($components[basename($file)][1]==='admin','admin-only component');
    ck(cms_theme_source_file($root.'/base-minimal',$file)===null,'no theme dispatch');
}
foreach(['../system/core/db.php','components/../admin/start.php','components/content-choice-input.php','components/icons/site.svg','template.json','components/.htaccess','components/wysiwyg.php/extra'] as $bad) {
    ck(cms_theme_editor_source($root,$bad)===null,'undeclared source not opened');
    reject(fn()=>sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>$bad,'base'=>str_repeat('a',64)]));
}
ck(cms_theme_editor_source($root,'base-minimal/components/wysiwyg.php')===null,'file selector remains relative to theme');
reject(fn()=>sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'components/wysiwyg.php','base'=>str_repeat('a',64)]));
ck(!is_dir($root.'/components'),'no former global components directory');
$context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/page.php','base'=>str_repeat('a',64)]);
ck($context['id']==='base-minimal/site/page.php','existing theme draft identity unchanged');
$tmp=sys_get_temp_dir().'/cms-component-test-'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/base-minimal/components',0700,true);
try {symlink($root.'/base-minimal/components/wysiwyg.php',$tmp.'/base-minimal/components/wysiwyg.php');ck(cms_theme_editor_source($tmp,'components/wysiwyg.php')===null,'symlink source rejected');}
finally {unlink($tmp.'/base-minimal/components/wysiwyg.php');rmdir($tmp.'/base-minimal/components');rmdir($tmp.'/base-minimal');rmdir($tmp);}
$html=cms_file_input(['name'=>'userfile[]','id'=>'x" onclick="evil','accept'=>'image/*','required'=>true,'multiple'=>true,'mode'=>'core','onclick'=>'evil']);
ck(str_contains($html,'name="userfile[]"')&&str_contains($html,'id="x&quot; onclick=&quot;evil"')&&str_contains($html,'required multiple data-core-upload'),'escaped fixed upload attributes');
ck(!str_contains($html,' onclick="evil"')&&!str_contains($html,'data-local'),'no arbitrary attributes');
ck(cms_file_input(['mode'=>'local','accept'=>'image/png'])==='<input type="file" accept="image/png" data-local>','photo local marker');
reject(fn()=>cms_file_input(['mode'=>'arbitrary']));
$checkbox=cms_field_control('choice',['type'=>'checkbox','id'=>'visible"id'],'1');
ck(substr_count($checkbox,'id="visible&quot;id"')===1&&str_contains($checkbox,'name="choice" value="0"')&&str_contains($checkbox,' checked'),'checkbox visible identity only');
$multi=cms_field_control('choices',['type'=>'choices','id'=>'choice-set','options'=>['one'=>'One','two'=>'Two'],'required'=>true],"one\ntwo");
ck(substr_count($multi,'id="choice-set"')===1&&str_contains($multi,'<select name="choices[]" id="choice-set" required multiple>')&&substr_count($multi,' selected')===2,'multiple selection retains identity and payload');
foreach(['onclick','style','data-unknown'] as $name) {try {cms_field_attrs([$name=>'bad']);throw new RuntimeException('Unexpected attribute accepted');} catch(LogicException $e) {ck(true,'unknown attribute rejected');}}
$html=cms_field_control('tab_html[]',['type'=>'textarea','class'=>'editor','id'=>'text','rows'=>6,'cols'=>100],'</textarea><script>x</script>');
ck(str_contains($html,'name="tab_html[]" id="text" class="editor" rows="6" cols="100"')&&str_contains($html,'&lt;/textarea&gt;&lt;script&gt;')&&!str_contains($html,'<script>'),'same WYSIWYG control and escaped value');
function upload_html(array $upload): string {ob_start();try {require DR.'/templates/base-minimal/components/file-upload.php';return ob_get_contents();} finally {ob_end_clean();}}
ck(!str_contains(upload_html(['allowed'=>false]),'type="file"'),'denied upload has no input');
$html=upload_html(['allowed'=>true,'id'=>'personal','accept'=>'*/*','name'=>'file','multiple'=>false]);
ck(str_contains($html,'name="file"')&&str_contains($html,'required data-core-upload')&&!str_contains($html,' multiple'),'personal upload contract');
function picker_url($folder): string {return '/vid/file-picker.php?folder='.rawurlencode($folder);}
function picker_html(bool $allowed): string {
    $target='browse';$field='';$folder='docs';$manageUrl='/vid/files.php?folder=docs';$notices=['<notice>'];$dirs=['<dir>'];
    $files=[['name'=>'<file>.png','image'=>true,'url'=>'/files/docs/%3Cfile%3E.png','preview'=>'/vid/media-preview.php?path=x','size'=>'4 KB']];
    $upload=$allowed?['allowed'=>true,'block'=>8192,'limit'=>65536,'limit_label'=>'64 KB','csrf'=>'fixture','per_file'=>'8 KB','per_batch'=>'16 KB']:['allowed'=>false];
    ob_start();try {require DR.'/templates/base-minimal/components/media-picker.php';return ob_get_contents();} finally {ob_end_clean();}
}
$html=picker_html(false);
ck(!str_contains($html,'data-resume-folder')&&!str_contains($html,'type="file"')&&str_contains($html,'data-file="/files/docs/%3Cfile%3E.png"'),'disabled upload keeps authorized selection');
ck(str_contains($html,'&lt;file&gt;.png')&&str_contains($html,'&lt;dir&gt;')&&str_contains($html,'&lt;notice&gt;')&&!str_contains($html,'<notice>'),'prepared picker model escaped');
$html=picker_html(true);
ck(str_contains($html,'data-resume-folder="docs" data-block="8192" data-limit="65536"')&&str_contains($html,'name="csrf" value="fixture"')&&str_contains($html,'name="userfile[]"')&&str_contains($html,'required multiple'),'resumable upload form unchanged');
ck(str_contains($html,'64 KB')&&str_contains($html,'8 KB')&&str_contains($html,'16 KB')&&str_contains($html,'4 KB'),'prepared display sizes');
ck(cms_theme_general_snippets('blocks/common/form.php')['content_form']!==''&&cms_theme_general_snippets('account/personal-files.php')['file_upload']!=='','valid context examples');
foreach(array_keys(cms_theme_contract()) as $file) foreach(cms_theme_general_snippets($file) as $snippet) {
    token_get_all($snippet,TOKEN_PARSE);ck(!str_contains($snippet,'wysiwyg.php')&&!str_contains($snippet,'photo-dialog.php')&&!str_contains($snippet,'media-picker.php'),'no admin widgets in public template help');
}
$picker=file_get_contents(DR.'/templates/base-minimal/components/media-picker.php');
foreach(['$_SESSION','$_FILES','sps_media_total_limit','sps_media_store_batch','filesize(','cms_file_upload_enabled_for_request'] as $bad) ck(!str_contains($picker,$bad),'no controller operation in picker view');
foreach(['templates/admin/components/wysiwyg.php','templates/admin/components/photo-dialog.php','templates/base-minimal/components/content-choice-input.php'] as $old) ck(!file_exists(DR.'/'.$old),'no duplicate or retired wrapper');
echo "PASS: $n shared component, template contract, input and rendering checks.\n";
