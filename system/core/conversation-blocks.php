<?php
// Structured conversation output, independent of chat and model providers.
// A trusted API result can produce a display block; model output never
// selects a renderer, supplies HTML or authorizes an operation.
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/security.php';
function cms_conversation_block_link($url,string $origin): ?string {
    if (!is_string($url)||strlen($url)>8192||preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$url)||!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin) return null;
    if (str_starts_with($url,'/')&&!str_starts_with($url,'//')) $url=$origin.$url;
    if (strlen($url)>8192||cms_security_origin($url,true)!==$origin) return null;
    $path=parse_url($url,PHP_URL_PATH)??'/';
    return cms_security_request_path($path)?$url:null;
}
// V1 supports read-only references and compact material details. Account
// material fields come only from the same explicitly delegated read already
// returned to the model. The projection is a historical snapshot, not an ACL,
// a tariff, a checkout or a grant. Never persist arbitrary operation payloads.
function cms_conversation_block_text($value,bool &$partial,int $max=8192): string {
    try {return cms_plain_text($value,$max,true);}catch(InvalidArgumentException){$partial=true;return '';}
}
function cms_conversation_blocks_from_reads(array $requests,array $results,string $origin,array $delegated=[]): array {
    $blocks=[];
    foreach($requests as $key=>$node) {
        $operation=$node['operation']??null;
        $detail=$operation==='content.placement.read';
        $field=match($operation) {'search.evidence'=>'sources','public_addresses.page','content.placement.read'=>'items',default=>null};
        if($field===null||($node['version']??null)!==1||!is_array($results[$key][$field]??null)||
            ($detail&&(!in_array($operation,$delegated,true)||($results[$key]['available']??null)!==true))) continue;
        $items=[];$seen=[];$partial=false;
        foreach($results[$key][$field] as $row) {
            if(!is_array($row)||($url=cms_conversation_block_link($row[$detail?'href':'url']??null,$origin))===null) {$partial=true;continue;}
            if(isset($seen[$url])) continue;
            $title=cms_conversation_block_text($row['title']??'', $partial,4096);
            $item=['title'=>$title!==''?$title:$url,'url'=>$url];
            if($detail) {
                $item['summary']=cms_conversation_block_text($row['summary']??'', $partial);
                $item['fields']=[];
                $fields=$row['fields']??[];if(!is_array($fields)) {$fields=[];$partial=true;}
                foreach($fields as $value) {
                    if(!is_array($value)) {$partial=true;continue;}
                    $label=cms_conversation_block_text($value['title']??null,$partial,4096);
                    $text=cms_conversation_block_text($value['value']??null,$partial);
                    if($label!==''&&$text!=='') $item['fields'][]=['label'=>$label,'value'=>$text];
                }
            }
            $seen[$url]=true;$items[]=$item;
        }
        if($items) $blocks[]=['version'=>1,'kind'=>$detail?'details':'references','source'=>$operation,'origin'=>$origin,'partial'=>$partial,'items'=>$items];
    }
    return $blocks;
}
function cms_conversation_blocks_validate(array $blocks): array {
    if(!array_is_list($blocks)) throw new InvalidArgumentException('Invalid conversation block list.');
    foreach($blocks as $block) {
        if(!is_array($block)||array_diff(array_keys($block),['version','kind','source','origin','partial','items'])||
            ($block['version']??null)!==1||!is_bool($block['partial']??null)||
            !is_string($origin=$block['origin']??null)||!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin||
            !is_array($block['items']??null)||!array_is_list($block['items'])||!$block['items'])
            throw new InvalidArgumentException('Invalid conversation block.');
        $source=$block['source']??null;$detail=$source==='content.placement.read';
        if(!in_array($source,['search.evidence','public_addresses.page','content.placement.read'],true)||($block['kind']??null)!==($detail?'details':'references'))
            throw new InvalidArgumentException('Invalid conversation block source.');
        foreach($block['items'] as $item) {
            if(!is_array($item)||array_diff(array_keys($item),$detail?['title','url','summary','fields']:['title','url'])||
                !is_string($item['url']??null)||cms_conversation_block_link($item['url'],$origin)!==$item['url'])
                throw new InvalidArgumentException('Invalid conversation reference.');
            cms_plain_text($item['title']??null,8192);
            if($detail) {
                cms_plain_text($item['summary']??null,8192,true);
                if(!is_array($item['fields']??null)||!array_is_list($item['fields'])) throw new InvalidArgumentException('Invalid detail fields.');
                foreach($item['fields'] as $value) {
                    if(!is_array($value)||array_diff(array_keys($value),['label','value'])) throw new InvalidArgumentException('Invalid detail field.');
                    cms_plain_text($value['label']??null,4096);cms_plain_text($value['value']??null,8192);
                }
            }
        }
    }
    return $blocks;
}
function cms_conversation_blocks_decode(string $json): array {
    if(!str_starts_with(ltrim($json),'[')) throw new InvalidArgumentException('Invalid conversation blocks.');
    $value=json_decode($json,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($value)) throw new InvalidArgumentException('Invalid conversation blocks.');
    return cms_conversation_blocks_validate($value);
}
