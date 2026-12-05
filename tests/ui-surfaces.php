<?php
// Pure contract and plan test. No native database or browser is simulated
// as accepted. All activation and access decisions belong to the real API.
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/ui-surface-contract.php';
require dirname(__DIR__).'/system/core/profile-sections.php';
function cms_core_package(string $id): bool {return $id==='core';}
function cms_core_api_type(mixed $v,string|array $t): bool {
    if (is_array($t)) {
        if (!is_array($v)||array_diff_key($v,$t)||array_diff_key($t,$v)) return false;
        foreach($t as $k=>$type) if (!cms_core_api_type($v[$k],$type)) return false;
        return true;
    }
    return match($t) {'string'=>is_string($v),'integer'=>is_int($v),'positive'=>is_int($v)&&$v>0,default=>false};
}
$n=0;function us_check(bool $v,string $why): void {global $n;if (!$v) throw new LogicException($why);++$n;}
function us_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){us_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
$op=static fn(string $access,array $fields=[])=>['version'=>1,'access'=>$access,'effect'=>'read','fields'=>$fields,'required'=>array_keys($fields),'result'=>cms_ui_surface_result_spec()];
$p=['id'=>'fixture','uses'=>['modules','users','pages','content_queries','access','files'],
    'provides_operations'=>['links'=>$op('public'),'profile'=>$op('account'),'project'=>$op('account',['group_id'=>'string','revision'=>'positive'])],
    'profile_sections'=>['profile'=>['title'=>'profile','operation'=>'profile','version'=>1]],
    'ui_surfaces'=>[
        'links'=>['title'=>'links','operation'=>'links','version'=>1,'context'=>'site','zones'=>['header','footer']],
        'project'=>['title'=>'project','operation'=>'project','version'=>1,'context'=>'project','zones'=>['tabs','actions']]
    ]];
us_check(cms_ui_surface_manifest($p,$p['ui_surfaces'])===$p['ui_surfaces'],'declarations');
us_check(cms_profile_module_sections_validate($p,$p['profile_sections'])===$p['profile_sections'],'profile shorthand');
foreach([['zones'=>['script']],['zones'=>['footer','footer']],['version'=>2],['renderer'=>'evil.php'],['context'=>'file']] as $bad)
    us_reject(fn()=>cms_ui_surface_validate_spec($p,'links',array_replace($p['ui_surfaces']['links'],$bad)));
$bad=$p;$bad['provides_operations']['project']['access']='public';
us_reject(fn()=>cms_ui_surface_manifest($bad,$bad['ui_surfaces']));
$bad=$p;$bad['provides_operations']['links']['fields']=['actor'=>'positive'];
us_reject(fn()=>cms_ui_surface_manifest($bad,$bad['ui_surfaces']));
$bad=$p;$bad['ui_surfaces']['profile']=$p['ui_surfaces']['links'];us_reject(fn()=>cms_ui_surface_manifest($bad,$bad['ui_surfaces']));
$catalog=cms_ui_surface_catalog(['fixture'=>$p]);us_check(count($catalog)===5,'common catalogue');
$site=['site'=>['input'=>[],'public'=>true]];
$profile=['profile'=>['input'=>[],'public'=>false]];
$group=['project'=>['input'=>['group_id'=>str_repeat('a',32),'revision'=>3],'public'=>false]];
$empty=cms_ui_surface_plan($catalog,[],$site,null);us_check($empty['jobs']===[],'new zones opt in');
$plan=cms_ui_surface_plan($catalog,[],$profile,null);us_check(count($plan['jobs'])===1&&$plan['private'],'existing private profile default');
$input=[];foreach($catalog as $key=>$s)$input[$key]=['mode'=>'on','position'=>20];
$input['module.fixture.links|footer']['position']='1';
$policy=cms_ui_surface_policy_change($catalog,[],'site',$input);
$raw=json_encode(['schema'=>'cms.ui-surfaces','version'=>1,'scopes'=>$policy],JSON_THROW_ON_ERROR);
us_check(cms_ui_surface_policy_decode($raw)===$policy,'stored policy roundtrip');
$plan=cms_ui_surface_plan($catalog,$policy,$site+$group,null);
us_check(count($plan['jobs'])===2&&count($plan['bindings'])===4&&$plan['private'],'one read for each distinct context, four placements');
us_check($plan['bindings'][0]['zone']==='footer','position ordered');
$results=[];foreach($plan['jobs'] as $id=>$job) $results[$id]=['read'=>['items'=>[['label'=>'<script>','value'=>'<b>','href'=>'/sitemap.xml'],['label'=>'Note','value'=>'Text','href'=>'']]]];
$out=cms_ui_surface_project($plan['bindings'],$results,static fn($id,$label)=>$label);
us_check(count($out['site']['header'][0]['items'])===2&&count($out['site']['footer'][0]['items'])===2,'shared model');
us_check(count($out['project']['actions'][0]['items'])===1&&count($out['project']['tabs'][0]['items'])===2,'actions only links');
us_check(cms_ui_surface_project($plan['bindings'],[],static fn($id,$label)=>$label)===[],'failed or disabled provider leaves no zone');
$badResults=$results;foreach($badResults as &$r)$r['read']['items'][0]['href']='javascript:alert(1)';unset($r);
us_check(cms_ui_surface_project($plan['bindings'],$badResults,static fn($id,$label)=>$label)===[],'unsafe results excluded');
foreach(['//evil.test','/\\evil.test','/%2f/evil','javascript:alert(1)','data:text/html,x','https://user:pass@example.test'] as $href) us_check(!cms_ui_surface_href($href),'unsafe href rejected');
foreach(['/sitemap.xml','https://example.test/a','/account.php?tab=profile',''] as $href) us_check(cms_ui_surface_href($href),'safe href');
$uid=str_repeat('b',32);$local=array_intersect_key($input,cms_ui_surface_catalog_scope($catalog,$uid));
$local['module.fixture.links|header']['mode']='off';$local['module.fixture.links|footer']['mode']='inherit';
$changed=cms_ui_surface_policy_change($catalog,$policy,$uid,$local);
$plan=cms_ui_surface_plan($catalog,$changed,$site,$uid);
us_check(count($plan['bindings'])===1&&$plan['bindings'][0]['zone']==='footer','page override, site inheritance');
us_check(count(cms_ui_surface_plan($catalog,$changed,$site,null)['bindings'])===2,'site unaffected');
us_check(cms_ui_surface_plan($catalog,$changed,$site,$uid,[],static fn()=>false)['jobs']===[],'global provider deny');
us_reject(fn()=>cms_ui_surface_policy_change($catalog,$changed,'site',[]));
$bad=$input;$bad['module.fixture.links|header']['position']='-1';us_reject(fn()=>cms_ui_surface_policy_change($catalog,$changed,'site',$bad));
$gone=cms_ui_surface_policy_change([], $changed,'site',[]);
us_check($gone===$changed,'detached package settings retained');
us_check(cms_ui_surface_policy_token($catalog,$policy,'site')!==cms_ui_surface_policy_token($catalog,$changed,'site'),'CAS observes other scope edits');
// The actual shared renderer must escape even otherwise valid text values.
require dirname(__DIR__).'/templates/base-minimal/common/surfaces.php';
function cms_h(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t(string $s): string {return $s;}
ob_start();base_minimal_surface_layout_start([]);base_minimal_surface_layout_end([]);base_minimal_object_surfaces([],'empty');$html=ob_get_clean();
us_check($html==='','empty shell and object have no wrappers');
ob_start();base_minimal_surface_layout_start(['sidebar-left'=>$out['site']['header'],'sidebar-right'=>$out['site']['footer']]);
echo '<main>Object</main>';base_minimal_surface_layout_end(['sidebar-left'=>$out['site']['header'],'sidebar-right'=>$out['site']['footer']]);$html=ob_get_clean();
us_check(str_contains($html,'has-left has-right')&&substr_count($html,'<aside ')==2,'two independent sidebar zones');
us_check(str_contains($html,'&lt;script&gt;')&&str_contains($html,'&lt;b&gt;')&&!str_contains($html,'<script>')&&!str_contains($html,'<b>'),'renderer escapes label and value');
ob_start();base_minimal_object_surfaces($out['project'],'project-one');base_minimal_object_surfaces($out['project'],'project-two');$html=ob_get_clean();
us_check(substr_count($html,'role="tablist"')===2&&substr_count($html,'role="tab"')===2,'tab controls for both objects');
preg_match_all('/aria-controls="([^"]+)"/',$html,$matches);
us_check(count(array_unique($matches[1]))===2&&str_contains($html,'id="'.$matches[1][0].'"')&&str_contains($html,'id="'.$matches[1][1].'"'),'unique panel identities match controls');
us_check(!preg_match('/\\son[a-z]+\\s*=/i',$html)&&!str_contains($html,'<script>'),'no inline event or executable script');
echo "PASS: $n shared UI surface declaration, inheritance, plan and safe model/render checks.\n";
