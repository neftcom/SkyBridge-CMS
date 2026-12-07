<?php
// Independent SQL oracle sends already folded titles; no PHP extension shim.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/search-ranking.php';
$ranking=new CmsSearchRanking();$sealed=false;
while(($line=fgets(STDIN))!==false) {
    $in=json_decode($line,true,40,JSON_THROW_ON_ERROR);
    if($in[0]==='add') {$ranking->add($in[1],$in[2],$in[3]);continue;}
    if($in[0]==='all') $out=$ranking->all($in[1],$in[2]);
    elseif($in[0]==='page') $out=$ranking->page($in[1],$in[2],$in[3],$in[4]);
    elseif($in[0]==='sealed') {
        try {$ranking->add(1,['url'=>'/late','title'=>'late','score'=>1],'late');throw new RuntimeException('Late add accepted');}
        catch(LogicException $e) {$out=true;}
    } else throw new InvalidArgumentException('Unknown fixture command.');
    echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";flush();
}
