<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-row-mutations.php';
class System {public static function validPath($id) {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
$n=0;
function row_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
function row_reject(callable $run) {try{$run();}catch(RuntimeException|InvalidArgumentException $e){row_check(true,'rejected');return;}throw new LogicException('Unsafe action accepted');}
function row_clean($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f){if($f->isDir()&&!$f->isLink())row_clean($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
$root=sys_get_temp_dir().'/sps-row-'.bin2hex(random_bytes(8));mkdir($root,0700);
try {
    row_check(sps_content_index_decode('')===[],'empty list');
    row_check(sps_content_index_decode("a^One\r\nb^Two\n")===['a^One','b^Two'],'mixed line endings');
    foreach (["a^One\na^Two\n","a^One\n\nb^Two\n","../a^One\n","a^Bad\x00\n"] as $raw) row_reject(fn()=>sps_content_index_decode($raw));
    row_reject(fn()=>sps_content_index_decode("a^Extra\n",true));
    foreach (['newstape','jobs','scientific','events','advantages','documents','experts','gratitude'] as $kind) {
        $dir=$root.'/'.$kind;mkdir($dir);$index=$dir.'/list.dat';
        $rows=$kind==='events'?['a','b','c']:['a^First^^','b^Second^^','c^Third^^'];
        $raw=implode("\r\n",$rows)."\r\n";file_put_contents($index,$raw);
        $names=sps_content_record_files($kind,'b');
        foreach ($names as $name) file_put_contents($dir.'/'.$name,'original');
        $lock=sps_storage_lock($dir.'/write.lock',true);
        try {
            $token=sps_admin_row_revision($kind,$dir,'dell',$rows,1);
            $post=['row'=>'1','revision'=>$token];
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',['row'=>1,'revision'=>hash('sha256',$rows[1])]));
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',['row'=>[],'revision'=>$token]));
            row_check(file_get_contents($index)===$raw,'invalid request unchanged');
            if ($names) {
                $path=$dir.'/'.$names[0];file_put_contents($path,'changed');
                row_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',$post));
                row_check(file_get_contents($index)===$raw&&file_get_contents($path)==='changed','body conflict unchanged');
                file_put_contents($path,'original');
            }
            $up=sps_admin_row_revision($kind,$dir,'up_link',$rows,1);
            $neighbor=sps_admin_row_neighbor($kind,'up_link',1);
            $changed=$rows;$changed[$neighbor]=$kind==='events'?'d':'d^Different^^';
            file_put_contents($index,sps_content_index_bytes($changed));
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'up_link',['row'=>1,'revision'=>$up]));
            row_check(file_get_contents($index)===sps_content_index_bytes($changed),'stale neighbor unchanged');
            file_put_contents($index,$raw);
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'down_link',['row'=>1,'revision'=>$up]));
            sps_admin_row_apply($kind,$dir,'up_link',['row'=>1,'revision'=>$up]);
            [, $ordered]=sps_content_index_read($index,$kind==='events');
            row_check($ordered[$neighbor]===$rows[1]&&$ordered[1]===$rows[$neighbor],'correct move');
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',$post));
            $duplicate=$ordered;$duplicate[]=$ordered[$neighbor];file_put_contents($index,sps_content_index_bytes($duplicate));
            $bad=file_get_contents($index);
            row_reject(fn()=>sps_admin_row_apply($kind,$dir,'dell',['row'=>$neighbor,'revision'=>$token]));
            row_check(file_get_contents($index)===$bad,'duplicate index unchanged');
            file_put_contents($index,sps_content_index_bytes($ordered));
            $fresh=sps_admin_row_revision($kind,$dir,'dell',$ordered,$neighbor);
            sps_admin_row_apply($kind,$dir,'dell',['row'=>$neighbor,'revision'=>$fresh]);
            [, $remaining]=sps_content_index_read($index,$kind==='events');
            row_check(count($remaining)===2&&!in_array($rows[1],$remaining,true),'fresh deletion');
            foreach ($names as $name) row_check(!file_exists($dir.'/'.$name),'body cleanup');
            $entries=glob($dir.'/trash/*.json');row_check(count($entries)===1,'snapshot');
            $entry=sps_content_trash_read($kind,$dir,basename($entries[0],'.json'));
            $json=file_get_contents($entries[0]);$data=json_decode($json,true,64,JSON_THROW_ON_ERROR);
            row_check(!isset($data['references']),'no second copy of body');
            $data['token']='wrong';$data['path']='/outside';$data['revision']='wrong';$data['references']='legacy field';
            $legacy=json_encode($data,JSON_THROW_ON_ERROR);
            $decoded=sps_content_trash_decode($kind,$entry['token'],$legacy);
            row_check($decoded['token']===$entry['token']&&$decoded['revision']===hash('sha256',$legacy)&&!isset($decoded['path']),'legacy and untrusted metadata');
            row_check(count(sps_content_trash_entries($kind,$dir)['entries'])===1,'shared list');
            row_reject(fn()=>sps_content_trash_restore($kind,$dir,$entry['token'],'stale'));
            if ($names) {
                $path=$dir.'/'.$names[0];file_put_contents($path,'occupied');
                row_reject(fn()=>sps_content_trash_restore($kind,$dir,$entry['token'],$entry['revision']));
                row_check(file_get_contents($path)==='occupied','no overwrite');
                // Simulate interruption after index removal but before body cleanup.
                file_put_contents($path,'original');
                $bad=$data;$bad['files'][$names[0]]['sha256']=str_repeat('0',64);
                row_reject(fn()=>sps_content_trash_decode($kind,$entry['token'],json_encode($bad,JSON_THROW_ON_ERROR)));
            }
            if ($kind==='newstape') {
                $saved=array_pad(explode('^',$entry['row']),16,'');
                $saved[14]=str_repeat('a',32);$saved[15]=str_repeat('b',64);
                $news=$data;$news['row']=implode('^',$saved);
                file_put_contents($entries[0],json_encode($news,JSON_THROW_ON_ERROR));
                $newsEntry=sps_content_trash_read($kind,$dir,$entry['token']);
                $live=$saved;$live[0]='different';
                file_put_contents($index,sps_content_index_bytes(array_merge($remaining,[implode('^',$live)])));
                row_reject(fn()=>sps_content_trash_restore($kind,$dir,$entry['token'],$newsEntry['revision']));
                $live[14]=str_repeat('c',32);
                file_put_contents($index,sps_content_index_bytes(array_merge($remaining,[implode('^',$live)])));
                row_reject(fn()=>sps_content_trash_restore($kind,$dir,$entry['token'],$newsEntry['revision']));
                file_put_contents($entries[0],$json);file_put_contents($index,sps_content_index_bytes($remaining));
            }
            row_check(sps_content_trash_restore($kind,$dir,$entry['token'],$entry['revision'])==='b','restore');
            row_check(sps_content_trash_entries($kind,$dir)['entries']===[],'snapshot removed');
            [, $restored]=sps_content_index_read($index,$kind==='events');
            row_check($restored===$ordered,'original order');
            foreach($names as $name) row_check(file_get_contents($dir.'/'.$name)==='original','exact body restore');
        } finally {fclose($lock);}
    }
    $dir=$root.'/visibility';mkdir($dir);$index=$dir.'/list.dat';$rows=['a^Doc^file^company^'];
    file_put_contents($index,sps_content_index_bytes($rows));file_put_contents($dir.'/txt-a.dat','old');
    $token=sps_admin_row_revision('documents',$dir,'visibility',$rows,0);
    file_put_contents($dir.'/txt-a.dat','new');
    row_reject(fn()=>sps_admin_row_apply('documents',$dir,'visibility',['row'=>0,'revision'=>$token,'content_visibility'=>'hidden']));
    $token=sps_admin_row_revision('documents',$dir,'visibility',$rows,0);
    sps_admin_row_apply('documents',$dir,'visibility',['row'=>0,'revision'=>$token,'content_visibility'=>'hidden']);
    [, $next]=sps_content_index_read($index);row_check(!sps_content_row_public('documents',explode('^',$next[0])),'visibility applied');
    echo "PASS: $n checked index and row mutation assertions.\n";
} finally {row_clean($root);}
