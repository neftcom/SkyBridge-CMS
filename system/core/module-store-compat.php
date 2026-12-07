<?php
// Internal companion of module-store.php; loaded by its existing entry.
function cms_store_exists(array $a): bool {
    cms_store_assert_clean($a);
    if (in_array($a['space'],['pages','navigation'],true)) return cms_store_read($a)!==null;
    if (cms_store_default($a)!==null) return true;
    $db=cms_store_db($a['site']);
    if ($a['space']==='history') return $db!==null&&cms_history_time($db,...cms_history_logical_identity($a['key']))!==false;
    if (!$db||!($tables=cms_store_tables($db,$a))) return false;
    [$records]=$tables;
    return cms_query($db,'SELECT 1 FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn()!==false;
}
function cms_store_time(array $a): int|false {
    cms_store_assert_clean($a);
    if (in_array($a['space'],['pages','navigation'],true)) return cms_store_read($a)!==null?0:false;$db=cms_store_db($a['site']);
    if ($a['space']==='history') return $db?cms_history_time($db,...cms_history_logical_identity($a['key'])):false;
    $tables=$db?cms_store_tables($db,$a):null;$records=$tables[0]??null;
    $value=$records!==null?cms_query($db,'SELECT updated_at FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn():false;
    return $value!==false?(int)$value:(cms_store_default($a)!==null?0:false);
}
function cms_store_glob(string $pattern,int $flags=0): array|false {
    $dir=dirname($pattern);
    $probe=str_ends_with($dir,'/private/editor-drafts')?str_repeat('0',64).'.json':
        (str_contains($dir,'/data/history/template/')?str_repeat('0',64).'.dat':
        ((str_contains($dir,'/data/history/material/')||str_contains($dir,'/data/history/translation/'))?'1.dat':
        (str_contains($dir,'/data/history/')?'00000000-000000-000000-00000000.dat':'probe.dat')));
    $a=cms_store_address($dir.'/'.$probe);
    if ($a===null) return glob($pattern,$flags);
    if ($a['space']==='navigation') {
        require_once __DIR__.'/navigation.php';
        $out=[];foreach(cms_nav_record_keys($a['site']) as $key) if (fnmatch(basename($pattern),$key)) $out[]=$dir.'/'.$key;
        return $out;
    }
    if ($flags&~(GLOB_NOSORT|GLOB_NOCHECK)) throw new InvalidArgumentException('Unsupported record enumeration flag.');
    $out=[];$name=basename($pattern);$prefix=dirname($a['key']);$prefix=$prefix==='.'?'':$prefix.'/';
    $db=cms_store_db($a['site']);
    if ($a['space']==='history') {
        [$kind,$subject]=cms_history_logical_identity($a['key']);
        if ($db) foreach(cms_history_list($db,$kind,$subject) as $row) {
            $tail=$row['version'].'.dat';if (fnmatch($name,$tail)) $out[]=$dir.'/'.$tail;
        }
    } elseif ($db&&($tables=cms_store_tables($db,$a))) {
        [$records]=$tables;
        foreach(cms_query($db,'SELECT record_key FROM '.$records.' WHERE space=? AND substr(record_key,1,?)=? ORDER BY record_key',[$a['space'],strlen($prefix),$prefix]) as $row) {
            $tail=substr($row['record_key'],strlen($prefix));
            if (!str_contains($tail,'/')&&fnmatch($name,$tail)) $out[]=$dir.'/'.$tail;
        }
    }
    if (str_starts_with($a['space'],'module:')) {
        $p=substr($a['space'],7).'/'.$prefix;
        foreach(cms_store_defaults() as $key=>$v) if (str_starts_with($key,$p)) {
            $tail=substr($key,strlen($p));$path=$dir.'/'.$tail;
            if (!str_contains($tail,'/')&&fnmatch($name,$tail)&&!in_array($path,$out,true)) $out[]=$path;
        }
    }
    if (!($flags&GLOB_NOSORT)) sort($out,SORT_STRING);
    return !$out&&($flags&GLOB_NOCHECK)?[$pattern]:$out;
}
function cms_record_exists($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?file_exists($path):cms_store_exists($a);
}
function cms_record_is_file($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?is_file($path):cms_store_exists($a);
}
function cms_record_contents($path,...$args): string|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return file_get_contents($path,...$args);
    $v=cms_store_read($a);
    if ($v===null) return false;
    if (isset($args[2])||isset($args[3])) return isset($args[3])?substr($v,(int)($args[2]??0),(int)$args[3]):substr($v,(int)$args[2]);
    return $v;
}
function cms_record_size($path): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return filesize($path);
    $v=cms_store_read($a);return $v===null?false:strlen($v);
}
function cms_record_time($path): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?filemtime($path):cms_store_time($a);
}
function cms_record_unlink($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?unlink($path):cms_store_delete($a);
}
function cms_record_lines($path,int $flags=0,$context=null): array|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return $context===null?file($path,$flags):file($path,$flags,$context);
    $raw=cms_store_read($a);if ($raw===null) return false;
    if ($raw==='') return [];
    $lines=explode("\n",$raw);$last=array_pop($lines);$out=[];
    foreach($lines as $line) {
        if (($flags&FILE_SKIP_EMPTY_LINES)&&rtrim($line,"\r")==='') continue;
        $out[]=($flags&FILE_IGNORE_NEW_LINES)?rtrim($line,"\r"):$line."\n";
    }
    if ($last!=='') $out[]=($flags&FILE_IGNORE_NEW_LINES)?rtrim($last,"\r"):$last;
    return $out;
}
function cms_record_put_contents($path,$data,int $flags=0,$context=null): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return $context===null?file_put_contents($path,$data,$flags):file_put_contents($path,$data,$flags,$context);
    if (!is_string($data)) throw new InvalidArgumentException('Invalid logical record content.');
    $db=cms_store_db($a['site'],true);
    $write=static function(PDO $db) use($a,$data,$flags) {
        $bytes=($flags&FILE_APPEND)?(cms_store_read($a)??'').$data:$data;
        cms_store_write_inside($db,$a,$bytes);return strlen($data);
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
