<?php
require dirname(__DIR__).'/system/editor-revision.php';
class System {
    public static function validPath($id) {return is_string($id) && preg_match('/^[a-zA-Z0-9]+([._-][a-zA-Z0-9]+)*$/D',$id)===1;}
}
$root=sys_get_temp_dir().'/sps-revision-'.bin2hex(random_bytes(8));
function sps_data_root() {global $root;return $root;}
function check($ok) {if (!$ok) throw new LogicException('Revision assertion failed');}
function rejected(callable $run) {try {$run();} catch (RuntimeException $e) {return;} throw new LogicException('Stale or invalid revision accepted');}
function cleanup($dir) {foreach (scandir($dir) as $name) {if ($name==='.' || $name==='..') continue;$path=$dir.'/'.$name;if (is_dir($path) && !is_link($path)) cleanup($path);else unlink($path);}rmdir($dir);}
mkdir($root,0700);mkdir($root.'/modules');
try {
    check(sps_editor_revision_hash('ab','c')!==sps_editor_revision_hash('a','bc'));
    foreach (['newstape','jobs','scientific','events'] as $kind) {
        $dir=$root.'/modules/'.$kind;mkdir($dir);
        $events=$kind==='events';$row=$events?'first':'first^title^photo';$other=$events?'second':'second^other';
        $body=$dir.'/'.($events?'content_first':'txt-first').'.dat';
        file_put_contents($dir.'/list.dat',$row."\r\n".$other."\r\n");file_put_contents($body,'original');
        if ($events) file_put_contents($dir.'/cfg_first.dat','metadata');
        $token=sps_editor_publication_revision($kind,'first');
        check(strlen($token)===64);sps_editor_revision_require($token,$token);
        check(str_contains(sps_editor_publication_revision_input($kind,'first'),$token));
        foreach ([null,'',[],str_repeat('0',64)] as $bad) rejected(fn()=>sps_editor_revision_require($token,$bad));
        file_put_contents($dir.'/list.dat',$other."\n".$row."\n");
        check(sps_editor_publication_revision($kind,'first')===$token);
        if ($events) file_put_contents($dir.'/cfg_first.dat','changed metadata');
        else file_put_contents($dir.'/list.dat',$other."\n".'first^changed title^photo'."\n");
        $next=sps_editor_publication_revision($kind,'first');check($next!==$token);
        rejected(fn()=>sps_editor_revision_require($next,$token));
        file_put_contents($body,'changed text');check(sps_editor_publication_revision($kind,'first')!==$next);
        file_put_contents($dir.'/list.dat',$row."\n".$row."\n");rejected(fn()=>sps_editor_publication_revision($kind,'first'));
        file_put_contents($dir.'/list.dat',$other."\n");rejected(fn()=>sps_editor_publication_revision($kind,'first'));
        rejected(fn()=>sps_editor_publication_revision($kind,'../outside'));
        file_put_contents($dir.'/list.dat',$row."\n");unlink($body);rejected(fn()=>sps_editor_publication_revision($kind,'first'));
    }
    foreach (['advantages','documents','gratitude','experts'] as $kind) {
        $dir=$root.'/modules/'.$kind;mkdir($dir);
        $row=$kind==='documents'?'first^Title^file^company^':'first^Title^image^';
        file_put_contents($dir.'/list.dat',$row."\nsecond^Other^\n");
        if ($kind==='documents') file_put_contents($dir.'/txt-first.dat','body');
        if ($kind==='experts') {file_put_contents($dir.'/cfg-first.dat','profile');file_put_contents($dir.'/prev-first.dat','bio');}
        $token=sps_editor_card_revision($kind,'first');
        check(str_contains(sps_editor_card_revision_input($kind,'first'),$token));
        file_put_contents($dir.'/list.dat',"second^Other^\n".$row."\n");
        check(sps_editor_card_revision($kind,'first')===$token);
        file_put_contents($dir.'/list.dat',$row."hidden^\n");
        $new=sps_editor_card_revision($kind,'first');
        check($new!==$token);
        rejected(fn()=>sps_editor_revision_require($new,$token));
        if ($kind==='documents') {
            file_put_contents($dir.'/txt-first.dat','changed body');
            check(sps_editor_card_revision($kind,'first')!==$new);
        }
        if ($kind==='experts') {
            file_put_contents($dir.'/prev-first.dat','changed bio');
            check(sps_editor_card_revision($kind,'first')!==$new);
            unlink($dir.'/cfg-first.dat');
            rejected(fn()=>sps_editor_card_revision($kind,'first'));
        }
        file_put_contents($dir.'/list.dat',"second^Other^\n");
        rejected(fn()=>sps_editor_card_revision($kind,'first'));
    }
    rejected(fn()=>sps_editor_publication_revision('unknown','first'));
    echo "PASS: framed hash, four publication types and four catalog types, metadata/body conflicts, missing/invalid tokens, reordering, deletion and duplicate IDs.\n";
} finally {cleanup($root);}
