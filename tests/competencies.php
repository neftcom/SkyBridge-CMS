<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/system/competencies.php';
$count=0;
function check_competence($ok,$message) {global $count;if (!$ok) throw new LogicException($message);++$count;}
function reject_competence(callable $run) {try {$run();} catch (RuntimeException|InvalidArgumentException $error) {check_competence(true,'Rejected invalid binding');return;}throw new LogicException('Invalid value accepted');}
$rows=[];$html='<ul>';
foreach (sps_competence_anchors() as $id=>$anchor) {
    $rows[$id]=[(string)$id,'Title '.$anchor,'/files/advantages/'.$anchor.'.webp',''];
    $html.='<li id="'.$anchor.'" data-competence="'.$id.'"><b>Text '.$anchor.'</b></li>';
}
$html.='<li>Independent service</li></ul>';
foreach ($rows as $id=>$row) {
    $copy=$rows;$copy[$id]=sps_content_row_set_visibility('advantages',$row,'hidden');
    $hidden=sps_competence_filter($html,$copy);
    check_competence(!str_contains($hidden,'id="'.sps_competence_anchor((string)$id).'"'),'Hidden anchor');
    check_competence(str_contains($hidden,'Independent service'),'Independent service retained');
    foreach ($rows as $other=>$unused) if ($other!==$id)
        check_competence(str_contains($hidden,'id="'.sps_competence_anchor((string)$other).'"'),'Other competence retained');
    $copy[$id]=sps_content_row_set_visibility('advantages',$copy[$id],'public');
    check_competence(sps_competence_filter($html,$copy)===sps_competence_filter($html,$rows),'Reactivation');
}
$rows['1708686079']=sps_content_row_set_visibility('advantages',$rows['1708686079'],'hidden');
$legacy='<li>Проведение экспертизы промышленной безопасности зданий и сооружений</li><li>Негосударственная экспертиза результатов инженерных изысканий</li>';
check_competence(!str_contains(sps_competence_filter($legacy,$rows,true),'Проведение экспертизы'),'Legacy inactive service');
check_competence(str_contains(sps_competence_filter($legacy,$rows,true),'Негосударственная'),'Independent expertise');
check_competence(sps_competence_filter($legacy,$rows)===$legacy,'Legacy recognition is opt-in');
$rows['new-item']=['new-item','New &amp; title','',''];
$missing=sps_competence_missing_html($html,$rows,false,$filtered);
check_competence($filtered===sps_competence_filter($html,$rows),'Reuse exact filtered HTML');
check_competence(!str_contains($filtered,'service-4'),'Hidden anchor absent in shared result');
check_competence($missing==='<ul class="sps-competencies"><li id="competence-new-item">New &amp; title</li></ul>','New item without duplicate existing entries');
$rows['new-item']=sps_content_row_set_visibility('advantages',$rows['new-item'],'hidden');
check_competence(sps_competence_missing_html($html,$rows,false,$filtered)==='','New item hidden');
check_competence($filtered===sps_competence_filter($html,$rows),'Empty extra block still returns filtered body');
check_competence(sps_competence_filter('<li data-competence="unknown">Orphan</li>',$rows)==='','Missing catalog record hidden');
check_competence(sps_competence_filter('<li title="A > B" data-competence="1708685541"><strong>Keep</strong></li>',$rows)==='<li title="A > B"><strong>Keep</strong></li>','Preserve other attributes and HTML');
reject_competence(fn()=>sps_competence_filter('<li data-competence="../x">Invalid</li>',$rows));
reject_competence(fn()=>sps_competence_filter('<li data-competence="1708686079"><ul><li>Nested</li></ul></li>',$rows));
reject_competence(fn()=>sps_content_row_set_visibility('advantages',['one'],'invalid'));
check_competence(!str_contains(sps_competence_filter($html,$rows),'data-competence'),'Private binding removed from public markup');
check_competence(sps_competence_filter('<details class="sps-fold"><summary>Hidden group</summary><ul><li data-competence="1708686079">Hidden</li></ul></details>',$rows)==='','Empty service group removed');
$audit='<details class="sps-fold"><summary>Аудит и консалтинг</summary><ul><li data-competence="1708686158">Описание аудита</li></ul></details>';
check_competence(str_contains(sps_competence_filter($audit,$rows),'Описание аудита'),'Audit description shown');
$hiddenAudit=$rows;
$hiddenAudit['1708686158']=sps_content_row_set_visibility('advantages',$hiddenAudit['1708686158'],'hidden');
check_competence(sps_competence_filter($audit,$hiddenAudit)==='','Hidden audit removes the entire disclosure');
$anchored='<details class="sps-fold" id="service-4"><summary>Экспертиза</summary><ul><li data-competence="1708686079">Hidden</li></ul></details>';
check_competence(sps_competence_filter($anchored,$rows)==='','Hidden anchored group removed');
$fixture='<details class="sps-fold" id="service-1"><summary>One</summary><ul><li data-competence="1708685541">Full description</li></ul></details>';
$catalog=['1708685541'=>$rows['1708685541'],'new-item'=>['new-item','New &amp; title','','']];
$unified=sps_competence_services_html($fixture,$catalog);
check_competence(substr_count($unified,'id="service-1"')===1 && str_contains($unified,'Full description'),'Existing disclosure has one anchor');
check_competence(str_contains($unified,'<details class="sps-fold" id="competence-new-item"><summary>New &amp; title</summary>'),'New competence is also a disclosure');
$catalog['new-item']=sps_content_row_set_visibility('advantages',$catalog['new-item'],'hidden');
check_competence(sps_competence_services_html($fixture,$catalog)===sps_competence_filter($fixture,$catalog,true),'Hidden new competence omitted');
echo "PASS: $count competence visibility and binding checks.\n";
