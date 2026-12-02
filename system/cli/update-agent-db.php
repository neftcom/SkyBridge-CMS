<?php
// This helper is installed in the root-owned agent directory, but always runs
// under the data/DB account. It never accepts commands from the web socket.
if (PHP_SAPI!=='cli'||$argc<3) exit(64);
umask(0077);
function agent_need(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
function agent_path(string $path,bool $exists=true): void {
    agent_need($path!==''&&$path[0]==='/'&&realpath(dirname($path))===dirname($path)&&!is_link($path)&&(!$exists||realpath($path)===$path),'Invalid storage path');
}
function agent_database(string $path,bool $create=false): void {
    agent_path($path,!$create);
    if (file_exists($path)) agent_need(is_file($path)&&(fileperms($path)&0777)===0600,'Unprotected database');
    else agent_need($create,'Database missing');
}
function agent_check(SQLite3 $db): void {
    agent_need($db->querySingle('PRAGMA integrity_check')==='ok','SQLite integrity check');
    $result=$db->query('PRAGMA foreign_key_check');
    agent_need($result!==false&&$result->fetchArray(SQLITE3_NUM)===false,'SQLite foreign keys');$result->finalize();
}
function agent_backup(string $from,string $to): void {
    agent_database($from);agent_database($to,true);
    $source=new SQLite3($from,SQLITE3_OPEN_READONLY);
    try {
        $dest=new SQLite3($to,SQLITE3_OPEN_READWRITE|SQLITE3_OPEN_CREATE);
        try {agent_need($source->backup($dest),'SQLite backup failed');agent_check($dest);}
        finally {$dest->close();}
    } finally {$source->close();}
    agent_database($to);
}
function agent_json(string $path): array {
    agent_path($path,false);
    if (!is_file($path)) return [];
    agent_need(realpath($path)===$path&&(fileperms($path)&0077)===0,'Invalid maintenance record');
    $r=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    agent_need(is_array($r),'Invalid maintenance record');return $r;
}
function agent_idle(string $site,string $extra): array {
    $paths=array_unique([$site.'/data/private/folder-deployment',dirname($site).'/.skybridge-'.basename($site),$extra]);$dirs=[];
    foreach($paths as $dir) {
        if ($dir===''||(!file_exists($dir)&&!is_link($dir))) continue;
        agent_need(realpath($dir)===$dir&&is_dir($dir)&&(fileperms($dir)&0077)===0,'Invalid maintenance directory');
        if (!is_file($dir.'/deployment.json')) continue;
        agent_need((agent_json($dir.'/deployment.json')['site']??null)===$site,'Maintenance deployment mismatch');
        $phase=agent_json($dir.'/update.json')['phase']??'';$job=agent_json($dir.'/folder-job.json')['phase']??'';
        agent_need(!file_exists($dir.'/update-request.json')&&!in_array($phase,['switching','trial','reverting','accepting','ready'],true)&&in_array($job,['','done','reverted'],true),'Another update is pending');
        $dirs[]=$dir;
    }
    return $dirs;
}
function agent_save(string $path,array $value): void {
    agent_path($path,false);$tmp=tempnam(dirname($path),'.agent-');agent_need($tmp!==false,'Cannot stage state');
    try {
        $f=fopen($tmp,'wb');$raw=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        try {agent_need(fwrite($f,$raw)===strlen($raw)&&fflush($f)&&fsync($f),'Cannot sync state');} finally {fclose($f);}
        agent_need(chmod($tmp,0600)&&rename($tmp,$path),'Cannot publish state');
    } finally {if (is_file($tmp)) unlink($tmp);}
}
try {
    $op=$argv[1];$site=$argv[2];agent_need(realpath($site)===$site&&is_dir($site),'Invalid site');
    $db=$site.'/data/private/core/site.sqlite3';
    if ($op==='snapshot'&&$argc===3) {
        agent_database($db);$tmp=tempnam(dirname($db),'.agent-db-');agent_need($tmp!==false,'Cannot stage snapshot');
        try {agent_backup($db,$tmp);agent_need(readfile($tmp)===filesize($tmp),'Cannot stream snapshot');} finally {unlink($tmp);}
    } elseif ($op==='restore'&&$argc===4&&preg_match('/^[a-f0-9]{64}$/D',$argv[3])) {
        agent_database($db,true);$tmp=tempnam(dirname($db),'.agent-db-');agent_need($tmp!==false,'Cannot stage restore');
        try {
            $out=fopen($tmp,'wb');try {agent_need(stream_copy_to_stream(STDIN,$out)!==false&&fflush($out)&&fsync($out),'Cannot receive snapshot');} finally {fclose($out);}
            agent_need(hash_equals($argv[3],hash_file('sha256',$tmp)),'Restore digest mismatch');agent_backup($tmp,$db);
        } finally {unlink($tmp);}
    } elseif ($op==='protected'&&$argc===3) {
        $hashes=[];foreach(['data/.htaccess','data/layout.json'] as $name) {agent_path($site.'/'.$name);$hashes[$name]=hash_file('sha256',$site.'/'.$name);}
        echo json_encode($hashes,JSON_THROW_ON_ERROR);
    } elseif ($op==='idle'&&$argc===4) {agent_idle($site,$argv[3]);}
    elseif ($op==='baseline'&&$argc===4) {
        $value=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        agent_need(is_array($value)&&isset($value['files'],$value['sha']),'Invalid baseline');
        foreach(agent_idle($site,$argv[3]) as $dir) {
            agent_save($dir.'/folder-baseline.json',['files'=>$value['files']]);
            if (is_file($dir.'/baseline.json')) agent_save($dir.'/baseline.json',$value);
        }
    } else throw new RuntimeException('Invalid helper request');
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage()."\n");exit(1);}
