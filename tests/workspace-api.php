<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function wa_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Workspace API check failed.');++$n;}
function wa_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){wa_check(true);return;}throw new LogicException('Invalid workspace API call accepted.');}
$ops=cms_workspace_api_definitions();$catalog=cms_core_api_catalog();
wa_check(count($ops)===19);
foreach($ops as $name=>$spec) {
    wa_check($spec['version']===1&&$spec['service']==='files'&&!isset($spec['ai_account'])&&!isset($spec['ai_public']));
    wa_check(cms_core_api_requirements(['files'],[$name=>1])===[$name=>1]);
    wa_check(!isset($catalog[$name]['handler']));
    if ($spec['effect']==='write') wa_check($spec['transport']==='browser_post'&&$spec['access']==='account');
    wa_reject(fn()=>cms_core_api_input($name,['actor'=>1]));
}
$id=str_repeat('a',32);
$read=['workspace_id'=>$id,'node_id'=>$id];
wa_check(cms_core_api_input('workspace.file.text',$read)===$read);
wa_reject(fn()=>cms_core_api_input('workspace.file.text',$read+['version'=>1]));
wa_reject(fn()=>cms_core_api_input('workspace.file.text',$read+['path'=>'/tmp/source.php']));
$write=['workspace_id'=>$id,'revision'=>1,'parent_id'=>'','name'=>'main.php','text'=>'<?php echo "text"; ?>'];
wa_check(cms_core_api_input('workspace.file.create_text',$write)===$write);
wa_reject(fn()=>cms_core_api_call('workspace.file.create_text',$write,CmsCoreApiContext::anonymous()));
wa_reject(fn()=>cms_core_api_input('workspace.file.create_text',$write+['mime'=>'text/html']));
wa_reject(fn()=>cms_core_api_input('workspace.file.create_text',array_replace($write,['revision'=>0])));
$policy=['workspace_id'=>$id,'revision'=>2,'scope_id'=>$id,'public_mask'=>1,'registered_mask'=>0,'grants'=>[]];
wa_check(cms_core_api_input('workspace.policy.write',$policy)===$policy);
wa_reject(fn()=>cms_core_api_input('workspace.policy.write',array_replace($policy,['grants'=>[['principal'=>'account','account_id'=>1,'mask'=>1]]])));
$copy=['workspace_id'=>$id,'revision'=>2,'node_id'=>$id,'node_revision'=>1,'destination_workspace_id'=>'','destination_revision'=>1,'parent_id'=>'','name'=>'copy.txt','confirm'=>false];
wa_check(cms_core_api_input('workspace.node.copy',$copy)===$copy);
wa_reject(fn()=>cms_core_api_input('workspace.node.copy',$copy+['version'=>1]));
wa_reject(fn()=>cms_core_api_input('workspace.node.copy',$copy+['path'=>'/tmp/source']));
wa_reject(fn()=>cms_core_api_call('workspace.node.copy',$copy,CmsCoreApiContext::anonymous()));
echo "PASS: $n workspace API declarations and argument boundaries.\n";
