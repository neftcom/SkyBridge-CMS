<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/storage/record-io.php';
// Article bodies are migrated individually. The section index still owns the public ID and title.
function sps_article_empty($source='') {
    return ['schema'=>'sps.article','version'=>1,'source_html'=>$source,'layout'=>[],
        'summary'=>'','seo'=>['phrase'=>'','title'=>'','description'=>'']];
}

function sps_article_read($file) {
    $raw=sps_record_read_bytes($file);
    return sps_article_decode($raw);
}
function sps_article_decode($raw) {
    if (!str_starts_with(ltrim($raw),'{')) return sps_article_empty($raw);
    $record=json_decode($raw,true);
    if (($record['schema'] ?? null)!=='sps.article') {
        if ($record===null && preg_match('/^\s*\{\s*"schema"\s*:\s*"sps\.article"/',$raw)) throw new RuntimeException('Поврежден файл статьи.');
        return sps_article_empty($raw);
    }
    if (($record['version'] ?? null)!==1 || !is_string($record['source_html'] ?? null)
        || !is_array($record['layout'] ?? null) || !is_string($record['summary'] ?? null) || !is_array($record['seo'] ?? null))
        throw new RuntimeException('Неизвестный формат файла статьи.');
    foreach (['phrase','title','description'] as $key) {
        if (!is_string($record['seo'][$key] ?? null)) throw new RuntimeException('Повреждены поисковые поля статьи.');
    }
    return $record;
}

function sps_article_plain($html) {
    return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|td|th|h[1-6]))>~i',' ',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
}

function sps_article_hash($source) {
    return hash('sha256',str_replace(["\r\n","\r"],"\n",$source));
}

// Locate complete top-level paragraphs by byte offset. All other markup is opaque.
// Insertions leave links, tables, figures, formulas and the original wording intact.
function sps_article_blocks($source) {
    $blocks=[];
    $add=static function($start,$end,$inner,$plain,$tag,$innerStart) use(&$blocks,$source) {
        $text=sps_article_plain(substr($source,$start,$end-$start));
        if ($text==='') return;
        $breaks=[];
        if ($plain && preg_match_all('/(?:[.!?…][»”")]*[\p{Z}\s]+|\R+)/u',$inner,$cuts,PREG_OFFSET_CAPTURE)) {
            foreach ($cuts[0] as [$match,$offset]) {
                $after=$offset+strlen($match);
                if ($after<strlen($inner)) $breaks[]=$innerStart+$after;
            }
        }
        $blocks[]=['start'=>$start,'end'=>$end,'text'=>$text,'breaks'=>$breaks,'p'=>$tag!=='','tag'=>$tag];
    };
    $tokens='~<!--.*?-->|<(?:"[^"]*"|\'[^\']*\'|[^\'"<>])*>~s';
    preg_match_all($tokens,$source,$tags,PREG_OFFSET_CAPTURE);
    $stack=[];$cursor=0;$start=0;$openEnd=0;
    foreach ($tags[0] as [$tag,$pos]) {
        if (!$stack && $pos>$cursor) $add($cursor,$pos,substr($source,$cursor,$pos-$cursor),true,'',$cursor);
        $cursor=$pos+strlen($tag);
        if (!preg_match('~^<(/?)([a-z][\w:-]*)\b~i',$tag,$m)) continue;
        $name=strtolower($m[2]);
        if ($m[1]==='/') {
            if (array_pop($stack)!==$name) return [];
            if (!$stack && in_array($name,['p','div'],true)) {
                $inner=substr($source,$openEnd,$pos-$openEnd);
                if ($name==='p' || !preg_match('~<(?:div|p|h[1-6]|ul|ol|table|figure|pre|blockquote|section|article)\b~i',$inner))
                    $add($start,$cursor,$inner,!str_contains($inner,'<'),$name,$openEnd);
            }
        } elseif (!in_array($name,['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'],true) && !str_ends_with($tag,'/>')) {
            if (!$stack) {$start=$pos;$openEnd=$cursor;}
            $stack[]=$name;
        }
    }
    if ($stack) return [];
    if ($cursor<strlen($source)) $add($cursor,strlen($source),substr($source,$cursor),true,'',$cursor);
    return $blocks;
}

function sps_article_checked_ops($ops,$blocks) {
    if (!is_array($ops) || !array_is_list($ops)) throw new RuntimeException('Недопустимый план оформления.');
    $result=[];$seen=[];$listEnd=-1;
    foreach ($ops as $op) {
        $n=$op['block'] ?? null;$type=$op['type'] ?? '';
        if (!is_int($n) || !isset($blocks[$n])) throw new RuntimeException('Неизвестный абзац.');
        $next=['type'=>$type,'block'=>$n];
        if ($type==='heading') {
            $label=$op['label'] ?? null;
            if (!is_string($label) || trim($label)==='' || !preg_match('/^.{1,160}$/usD',$label)) throw new RuntimeException('Проверьте подзаголовок.');
            $next['label']=trim($label);
        } elseif ($type==='list') {
            $end=$op['end'] ?? null;
            if (!is_int($end) || $end<=$n || !isset($blocks[$end]) || $n<=$listEnd) throw new RuntimeException('Проверьте границы списка.');
            for ($i=$n;$i<=$end;$i++) {
                if (!$blocks[$i]['p'] || ($i>$n && !$blocks[$i]['joins_previous'])) throw new RuntimeException('Между пунктами списка есть другой элемент.');
            }
            $next['end']=$listEnd=$end;
        } elseif ($type==='paragraph') {
            $cut=$op['cut'] ?? null;
            if (!is_int($cut) || !isset($blocks[$n]['breaks'][$cut])) throw new RuntimeException('Проверьте границу абзаца.');
            $next['cut']=$cut;
        } else throw new RuntimeException('Неизвестный способ оформления.');
        $key=$type.':'.$n.':'.($next['cut'] ?? '');
        if (isset($seen[$key])) continue;
        $seen[$key]=true;$result[]=$next;
    }
    return $result;
}

function sps_article_positions($source) {
    $blocks=sps_article_blocks($source);
    foreach ($blocks as $i=>&$b) $b['joins_previous']=$i>0 && trim(substr($source,$blocks[$i-1]['end'],$b['start']-$blocks[$i-1]['end']))==='';
    return $blocks;
}

function sps_article_html($record) {
    $source=$record['source_html'];
    if (!$record['layout']) return $source;
    $blocks=sps_article_positions($source);
    $ops=sps_article_checked_ops($record['layout'],$blocks);
    $at=[];
    foreach ($ops as $op) {
        $n=$op['block'];$b=$blocks[$n];
        if ($op['type']==='heading') $at[$b['start']][3]='<h3>'.htmlspecialchars($op['label'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h3>';
        if ($op['type']==='paragraph') $at[$b['breaks'][$op['cut']]][3]=$b['p']?'</'.$b['tag'].'><'.$b['tag'].'>':'<br><br>';
        if ($op['type']==='list') {
            for ($i=$n;$i<=$op['end'];$i++) {
                $at[$blocks[$i]['start']][2]=($i===$n?'<ul>':'').'<li>';
                $at[$blocks[$i]['end']][0]='</li>'.($i===$op['end']?'</ul>':'');
            }
        }
    }
    ksort($at,SORT_NUMERIC);$html='';$cursor=0;
    foreach ($at as $pos=>$parts) {
        ksort($parts,SORT_NUMERIC);
        $html.=substr($source,$cursor,$pos-$cursor).implode('',$parts);$cursor=$pos;
    }
    return $html.substr($source,$cursor);
}

function sps_article_from_form($source,$post,$previous=null) {
    if ($source!==($previous['source_html'] ?? '')) {
        require_once dirname(__DIR__,2).'/system/editor-html.php';
        sps_editor_html_validate($source);
    }
    if ($previous!==null && !empty($post['article_revision'])
        && $post['article_revision']!==hash('sha256',sps_article_bytes($previous)))
        throw new RuntimeException('Материал уже изменен в другой вкладке. Откройте его заново.');
    $record=$previous ?? sps_article_empty();
    $hash=sps_article_hash($source);
    if ($hash!==sps_article_hash($record['source_html'])) $record['layout']=[];
    $record['source_html']=$source;
    if (isset($post['article_layout']) && $post['article_layout']!=='') {
        $plan=json_decode($post['article_layout'],true,512,JSON_THROW_ON_ERROR);
        if (($plan['hash'] ?? '')!==$hash) throw new RuntimeException('Текст изменился. Обновите предложения оформления.');
        $record['layout']=sps_article_checked_ops($plan['ops'] ?? null,sps_article_positions($source));
    } elseif (array_key_exists('article_layout',$post)) $record['layout']=[];
    foreach (['summary','phrase','title','description'] as $field) {
        if (!isset($post['article_'.$field])) continue;
        $v=$post['article_'.$field];
        if (!is_string($v)) throw new RuntimeException('Некорректные данные статьи.');
        if ($field==='summary') $record['summary']=trim($v);
        else $record['seo'][$field]=trim($v);
    }
    return $record;
}
function sps_article_bytes($record) {
    return json_encode($record,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}

function sps_article_teaser($record) {
    if ($record['summary']!=='') return $record['summary'];
    $text=sps_article_plain($record['source_html']);
    if (!preg_match('/^(.{1,240})(.+)$/usD',$text,$m)) return $text;
    $cut=preg_replace('/\s+\S*$/u','',$m[1]);
    return rtrim($cut ?: $m[1]).'…';
}

// A public view is derived from the original article and never persisted.
// Explicit competence bindings apply in detail views, cards, feeds, search,
// and the publication preview; unrelated historical text is not keyword-filtered.
function sps_article_public_view(array $record,?string $site=null,bool $withTeaser=true): array {
    require_once dirname(__DIR__,2).'/system/competencies.php';
    $rendered=sps_article_html($record);
    $html=sps_competence_public_html($rendered,false,$site);
    $view=['html'=>$html,'summary'=>$record['summary']];
    if ($withTeaser) {
        $teaserRecord=$html===$rendered?$record:array_replace($record,['source_html'=>$html]);
        $view['teaser']=sps_article_teaser($teaserRecord);
    }
    return $view;
}

require_once dirname(__DIR__,2).'/system/storage-atomic.php';
function sps_article_atomic($path,$body) {sps_storage_atomic($path,$body);}

// Caller holds the section write lock for both the index row and its body.
function sps_article_save_row($dir,$id,$old,$row,$bytes,$lines=null,$pagesLock=null,?array $catalogPost=null) {
    require_once __DIR__.'/history.php';
    if (!System::validPath($id) || ($old!==null && !System::validPath($old)) || explode('^',$row,2)[0]!==$id)
        throw new InvalidArgumentException('Некорректный идентификатор материала.');
    $file=$dir.'/list.dat';[$indexBytes,$current]=sps_content_index_read($file);
    if ($lines!==null && $lines!==$current) throw new RuntimeException('Список изменился. Откройте редактор заново.');
    $lines=$current;$ids=array_map(static fn($s)=>explode('^',$s,2)[0],$lines);
    if ($old!==$id && in_array($id,$ids,true)) throw new RuntimeException('Этот ID уже занят.');
    $body=$dir.'/txt-'.$id.'.dat';
    if ($old!==$id && (cms_record_exists($body)||is_link($body))) throw new RuntimeException('Целевой адрес уже занят файлом.');
    $before=null;$snapshot=null;$pos=false;
    if ($old!==null) {
        $pos=array_search($old,$ids,true);
        if ($pos===false) throw new RuntimeException('Запись уже удалена.');
        $before=sps_editor_revision_file($dir.'/txt-'.$old.'.dat');
        $kind=basename($dir);
        if (str_starts_with($kind,'module.')) $kind=substr($kind,7);
        if (!in_array($kind,['newstape','jobs','scientific'],true)) throw new RuntimeException('Неизвестный раздел истории.');
    }
    $oldLine=$pos===false?null:$lines[$pos];
    if ($pos===false) $lines[]=$row;else $lines[$pos]=$row;
    $next=sps_content_index_bytes($lines);
    sps_content_index_decode($next);
    $locks=[];
    try {
        $files=[];$expected=[];
        if ($old!==null && $old!==$id && $dir===sps_module_data($kind)) {
            [$files,$expected]=sps_history_publication_relinks($kind,$old,$id,$locks,$resolve,$pagesLock);
            $bytes=sps_relink_record($bytes,$resolve);
        }
        if ($before!==null) $bytes=sps_history_prepare($kind,$oldLine,$row,sps_article_decode($before),$bytes,$snapshot);
        $files=[$body=>$bytes,$file=>$next]+$files;
        $expected=[$body=>$old===$id?$before:null,$file=>$indexBytes]+$expected;
        require_once dirname(__DIR__,2).'/system/core/catalogs.php';
        $module=basename($dir);
        if (str_starts_with($module,'module.')) $module=substr($module,7);
        $catalogChange=cms_catalog_supported($module)?cms_catalog_change($module,$old,$id,$catalogPost):null;
        sps_history_install($files,$expected,$snapshot,$catalogChange);
        if ($old!==null && $old!==$id && !@cms_record_unlink($dir.'/txt-'.$old.'.dat')) error_log('SPS: deferred cleanup of renamed publication');
    } finally {foreach(array_reverse($locks) as $lock) fclose($lock);}
}

// Legacy lists store HTML attribute values. Canonicalize web and relative video links at both boundaries.
function sps_article_video_field($value) {
    if (!is_string($value)) return null;
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($url==='') return '';
    if (preg_match('~[\x00-\x1f\x7f\\\\<>"\x27^]~',$url)) return null;
    $parts=parse_url($url);
    if ($parts===false || isset($parts['user']) || isset($parts['pass'])) return null;
    if (isset($parts['scheme']) && (!in_array(strtolower($parts['scheme']),['http','https'],true) || empty($parts['host']))) return null;
    if (str_starts_with($url,'//') && empty($parts['host'])) return null;
    return htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
