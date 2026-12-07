<?php
// Exercise the actual module attachment handler, without the live database.
// The snapshot reader and ordinary report service are isolated fixtures.
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__).'/modules/site-diagnostics';
$root=sys_get_temp_dir().'/cms-feedback-download-'.bin2hex(random_bytes(12));
if (!mkdir($root,0700)) throw new RuntimeException('Cannot initialize fixture.');
register_shutdown_function(static function()use($root): void {
    foreach(glob($root.'/*')?:[] as $file) unlink($file);
    rmdir($root);
});
foreach(['download.php','feedback.php'] as $name)
    if (!copy($source.'/'.$name,$root.'/'.$name)) throw new RuntimeException('Fixture copy failed.');
file_put_contents($root.'/report.php',"<?php require_once __DIR__.'/feedback.php';\n");
define('DR',$root);
class FeedbackFixturePDO extends PDO {public function __construct() {}}
function cms_diag_snapshot(string $id): array {
    ++$GLOBALS['reads'];
    if ($id!==$GLOBALS['id']) throw new DomainException('Snapshot unavailable.');
    return $GLOBALS['snapshot'];
}
function cms_ui_locale(): string {throw new LogicException('Ordinary report path reached.');}
function mod_site_diagnostics_report(...$unused): array {throw new LogicException('Live observation path reached.');}
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){ck(true,'rejected');return;}throw new LogicException('Unexpected attachment.');}
$id='20261207000000-0000000000000001';$origin='https://fixture.test';$reads=0;
$snapshot=['checked_at'=>123,'facts'=>['site_crawl'=>['value'=>['origin'=>$origin,'outcome'=>'complete','coverage'=>['complete'=>true],
    'pages'=>[['kind'=>'page','status'=>'error','checked_at'=>122,'http'=>404,'url'=>$origin.'/private?token=SECRET']],'links'=>[]]]]];
$handler=require $root.'/download.php';$db=new FeedbackFixturePDO();
$body=mod_site_diagnostics_feedback_body($id,$origin,$snapshot,['p-0']);
$query=['selection'=>'feedback','download'=>'json','snapshot'=>$id,'origin'=>$origin,'findings'=>['p-0'],'feedback_digest'=>hash('sha256',$body)];
ck($handler($db,$query)===['filename'=>'site-diagnostics-feedback-'.$id.'.json','content_type'=>'application/json','body'=>$body]&&$reads===1,'actual handler returns exact reviewed attachment');
ck(!str_contains($body,'SECRET')&&!str_contains($body,$origin),'attachment redaction');
denied(fn()=>$handler($db,array_replace($query,['download'=>'csv'])));
ck($reads===1,'wrong format rejected before snapshot read');
denied(fn()=>$handler($db,array_replace($query,['origin'=>'https://other.test'])));
denied(fn()=>$handler($db,array_replace($query,['snapshot'=>'other'])));
denied(fn()=>$handler($db,array_replace($query,['findings'=>['p-1']])));
denied(fn()=>$handler($db,array_diff_key($query,['feedback_digest'=>true])));
denied(fn()=>$handler($db,array_replace($query,['feedback_digest'=>str_repeat('a',64)])));
$snapshot['facts']['site_crawl']['value']['pages'][0]['http']=500;
denied(fn()=>$handler($db,$query));
ck($reads===7,'all feedback reads use only immutable snapshot adapter');
echo "PASS: $n local feedback attachment route checks (snapshot fixture; native owner gate tested separately).\n";
