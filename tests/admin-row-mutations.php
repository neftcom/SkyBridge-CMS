<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-row-mutations.php';
class System {public static function validPath($id) {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
$n=0;
function row_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
function row_reject(callable $run) {try{$run();}catch(RuntimeException|InvalidArgumentException|JsonException $e){row_check(true,'rejected');return;}throw new LogicException('Unsafe action accepted');}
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
    // Publication rename must keep live expert links and showcase choices in the
    // same checked batch as the record. Use fixture HTML without a UI/DOM edit.
    define('DR',$root);
    require_once dirname(__DIR__).'/modules/site-editor/history.php';
    mkdir(DR.'/data/modules/experts',0700,true);mkdir(DR.'/data/modules/sps-expert');
    $expertDir=sps_module_data('experts');$expertIndex=$expertDir.'/list.dat';
    $picks=sps_module_data('sps-expert').'/showcase.dat';
    mkdir(DR.'/data/pages');mkdir(DR.'/data/navigation');
    file_put_contents(DR.'/data/pages/list.dat',json_encode(['other','news','jobs','scientific']));
    foreach (['other'=>'no/module','news'=>'newstape','jobs'=>'jobs','scientific'=>'scientific'] as $slug=>$module) {
        file_put_contents(DR.'/data/pages/cfg_'.$slug.'.dat','Title<||>Title<||><||><||>1<||>'.$module.'<||>0<||>def/template<||>1');
        file_put_contents(DR.'/data/pages/page_'.$slug.'.dat','<p>Other</p>');
    }
    $page=DR.'/data/pages/page_other.dat';$menu=DR.'/data/navigation/links_gorizont.dat';
    foreach (['newstape'=>'news','jobs'=>'jobs','scientific'=>'scientific'] as $kind=>$key) {
        $dir=sps_module_data($kind);mkdir($dir);$index=$dir.'/list.dat';file_put_contents($index,'');
        $old='old';$new='renamed';$from=$key.':'.$old;$to=$key.':'.$new;
        $fields=[$old,'Original','','','','','','','','','','','','',str_repeat('a',32),''];
        $oldRow=implode('^',$fields);$fields[0]=$new;$fields[1]='Updated';$newRow=implode('^',$fields);
        $before=sps_article_bytes(sps_article_empty('<p>Original</p>'));
        $after=sps_article_bytes(sps_article_empty('<p>Updated</p>'));
        $person=['person','Name','Speciality','','','0',$from.','.$key.':older,'.$to.',jobs:unrelated','credentials',''];
        $other=['another','Name','','','','0','scientific:other','',''];
        $raw=implode('^',$person)."\n".implode('^',$other)."\n";
        file_put_contents($expertIndex,$raw);
        $link='/'.$key.'?id-'.$key.'='.$old;
        $renamedLink='/'.$key.'?id-'.$key.'='.$new;
        $pageBytes=sps_article_bytes(array_replace(sps_article_empty('<a href="'.$link.'">Page</a>'),['page_tabs'=>[['id'=>'a','html'=>'<a href="'.$link.'">Tab</a>']]]));
        file_put_contents($page,$pageBytes);
        $menuBytes='http<||>'.$link.'<||>Menu<||>'."\n";file_put_contents($menu,$menuBytes);
        file_put_contents($expertDir.'/cfg-person.dat','profile');file_put_contents($expertDir.'/prev-person.dat','bio');
        file_put_contents($expertDir.'/prev-another.dat','<a href="'.$link.'">Biography</a>');
        $pickState=['jobs'=>'old','scientific'=>'old','inn'=>'1234567890','requisites_file'=>'/files/test.pdf'];
        file_put_contents($picks,json_encode($pickState));
        $lock=sps_storage_lock($dir.'/write.lock',true);
        try {
            sps_article_save_row($dir,$old,null,$oldRow,$before);
            $revision=sps_editor_card_revision('experts','person');
            // Malformed dependent index: no partial rename or snapshot.
            file_put_contents($expertIndex,$raw.implode('^',$person)."\n");
            row_reject(fn()=>sps_article_save_row($dir,$new,$old,$newRow,$after));
            row_check(file_get_contents($index)===$oldRow."\n"&&!file_exists($dir.'/txt-'.$new.'.dat'),'rename rejected intact');
            row_check(file_get_contents($page)===$pageBytes&&file_get_contents($menu)===$menuBytes,'failed rename leaves text references untouched');
            file_put_contents($expertIndex,$raw);
            $pageReader=sps_storage_lock(DR.'/data/pages/write.lock',false);
            try {row_reject(fn()=>sps_article_save_row($dir,$new,$old,$newRow,$after));}
            finally {fclose($pageReader);}
            row_check(file_get_contents($page)===$pageBytes&&file_get_contents($index)===$oldRow."\n",'busy reader rejects direct rename without changes');
            if ($kind!=='newstape') {
                file_put_contents($picks,'broken');
                row_reject(fn()=>sps_article_save_row($dir,$new,$old,$newRow,$after));
                row_check(file_get_contents($expertIndex)===$raw&&file_get_contents($index)===$oldRow."\n",'invalid picks no partial write');
                file_put_contents($picks,json_encode($pickState));
            }
            sps_article_save_row($dir,$new,$old,$newRow,$after);
            $pageRecord=sps_article_read($page);
            row_check(str_contains($pageRecord['source_html'],$renamedLink)&&str_contains($pageRecord['page_tabs'][0]['html'],$renamedLink),'page and tab references updated');
            row_check(str_contains(file_get_contents($menu),$renamedLink)&&str_contains(file_get_contents($expertDir.'/prev-another.dat'),$renamedLink),'menu and biography links updated');
            [, $rows]=sps_content_index_read($expertIndex);$actual=explode('^',$rows[0]);
            $person[6]=$to.','.$key.':older,jobs:unrelated';
            row_check($actual===$person&&$rows[1]===implode('^',$other),'exact expert link update');
            row_check(sps_editor_card_revision('experts','person')!==$revision,'stale expert edit invalidated');
            row_check(file_get_contents($expertDir.'/cfg-person.dat')==='profile'&&file_get_contents($expertDir.'/prev-person.dat')==='bio','other expert data unchanged');
            if ($kind!=='newstape') $pickState[$key]=$new;
            row_check(json_decode(file_get_contents($picks),true)===$pickState,'showcase choice follows rename, other fields retained');
            row_check(!file_exists($dir.'/txt-'.$old.'.dat'),'old body removed');
            $live=sps_history_current($kind,$new);$versions=sps_history_versions($live['history']);
            row_check(count($versions)===1&&$live['article']['source_html']==='<p>Updated</p>','renamed body and history');
            $version=basename($versions[0],'.dat');
            row_check(sps_history_load($live,$version)['row']===$oldRow,'snapshot unchanged');
            sps_history_restore($kind,$new,$live,$version,$live['revision']);
            $restored=sps_history_current($kind,$new);
            row_check($restored['article']['source_html']==='<p>Original</p>'&&$restored['history']===$live['history'],'history restored at current address');
            row_check(str_starts_with($restored['row'],$new.'^')&&file_get_contents($expertIndex)===sps_content_index_bytes($rows),'history restore retains associations');
            [, $current]=sps_content_index_read($index);
            sps_admin_row_apply($kind,$dir,'dell',['row'=>0,'revision'=>sps_admin_row_revision($kind,$dir,'dell',$current,0)]);
            row_check(sps_content_index_read($index)[1]===[]&&!file_exists($dir.'/txt-'.$new.'.dat'),'deleted record absent');
            $entry=sps_content_trash_entries($kind,$dir)['entries'][0];
            row_check(sps_content_trash_restore($kind,$dir,$entry['token'],$entry['revision'])===$new,'restored current address');
            row_check(file_get_contents($expertIndex)===sps_content_index_bytes($rows)&&json_decode(file_get_contents($picks),true)===$pickState,'delete and restore keep associations');
            row_check(sps_history_current($kind,$new)['history']===$live['history'],'trash preserves history lineage');
            // Every dependent lock is released by the rename routine.
            foreach ([$expertDir,dirname($picks)] as $dependent) {
                $f=fopen($dependent.'/write.lock','c');row_check(flock($f,LOCK_EX|LOCK_NB),'dependent lock released');fclose($f);
            }
        } finally {fclose($lock);}
    }
    echo "PASS: $n checked index and row mutation assertions.\n";
} finally {row_clean($root);}
