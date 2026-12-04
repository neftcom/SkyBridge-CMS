<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/file-identity.php';
require_once dirname(__DIR__).'/system/storage/file-disk.php';
$n=0;
function fi_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function fi_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException $e){fi_check(true,'rejected');return;}throw new LogicException('Invalid resource operation accepted.');}
// Differential checks of all three pre-existing name policies. Managed path
// syntax additionally rejects invalid UTF-8 and service locks consistently.
foreach(['',' ','.','..','.hidden','a','a.txt','a.lock','X.LOCK','a:b','a&b',"a'b",'a%','a#','a?','a<','a>','a"',"a\0b","a\nb","a\x7fb","a\\b","\xff",'a/b','a//b','/a','a/','a/.b','a/../b','a/b.lock','a/b.txt','имя','😀','Отчет 1.txt','a/б в.txt'] as $name) {
    $logical=trim($name)!==''&&!in_array($name,['.','..'],true)&&preg_match('//u',$name)===1&&!preg_match('~[/\\\\\x00-\x1f\x7f]~',$name);
    fi_check(cms_file_name_valid($name)===$logical,'logical name equivalence');
    $public=$name!==''&&preg_match('//u',$name)===1&&!preg_match('~(?:^|/)\.|//|^/|/$|[\x00-\x1f\x7f\\\\:%?#<>"]~D',$name);
    fi_check(cms_file_relative_valid($name,'media-public')===$public,'public path equivalence');
    $admin=$name!==''&&preg_match('//u',$name)===1&&!preg_match('~/(?:\.|[^/]*[\x00-\x1f\x7f<>"\x27&\\\\?#%])~','/'.$name)&&!str_contains('/'.$name,'//')&&!str_ends_with($name,'/')&&!preg_match('~(?:^|/)[^/]+\.lock(?:/|$)~i',$name);
    fi_check(cms_file_relative_valid($name,'media-admin')===$admin,'managed path equivalence');
}
foreach(['media-public','media-admin'] as $profile) fi_check(cms_file_relative_valid('',$profile,true)&&!cms_file_relative_valid('',$profile),'explicit root');
foreach(['/files/a%20b.pdf'=>'a b.pdf','/files/%D0%B0.pdf'=>'а.pdf','/files/folder%2Fa.pdf'=>'folder/a.pdf','/files/a%2Bb.txt'=>'a+b.txt','/files/a%26b.txt'=>'a&b.txt'] as $url=>$name) {
    fi_check(cms_file_url_relative($url,'/files/','media-public')===$name,'decoded identity');
    fi_check(cms_file_url_relative(cms_file_url_path('/files/',$name,'media-public'),'/files/','media-public')===$name,'roundtrip');
}
foreach(['/files/','/files/../a','/files/%2e%2e/a','/files/%2Fa','/files/a%00','/files/a%25','/files/a%5c','/files/a%3f','/files/a%ff','/files/a%2','/files/a?x=1','https://example.test/files/a'] as $url) fi_reject(fn()=>cms_file_url_relative($url,'/files/','media-public'));
fi_check(cms_file_url_relative('/files/a.pdf?variant=thumb#view','/files/','media-public',true)==='a.pdf','view suffix');
fi_check(cms_file_id128(str_repeat('a',32))===str_repeat('a',32)&&cms_file_id128('',true)==='','opaque identities');
foreach(['','A'.str_repeat('a',31),'../x',str_repeat('a',33),null,[]] as $id) fi_reject(fn()=>cms_file_id128($id));
$root=sys_get_temp_dir().'/cms-disk-'.bin2hex(random_bytes(12));mkdir($root,0700);
try {
    fi_check(cms_file_relative_to_root($root,$root,true)===''&&cms_file_relative_to_root($root,$root.'/a')==='a','root projection');
    foreach([$root,$root.'/', $root.'-other/a','relative'] as $path) fi_reject(fn()=>cms_file_relative_to_root($root,$path));
    cms_file_disk_create_directory($root.'/a',0700);cms_file_disk_create_directory($root.'/b',0700);
    fi_check(cms_file_disk_kind($root.'/a')==='directory','directory created');
    cms_file_disk_create_empty($root.'/a/file',0640);
    fi_check(cms_file_disk_kind($root.'/a/file')==='file'&&filesize($root.'/a/file')===0&&(fileperms($root.'/a/file')&0777)===0640,'exclusive empty file');
    file_put_contents($root.'/a/file','payload');
    fi_reject(fn()=>cms_file_disk_create_empty($root.'/a/file',0644));
    fi_check(file_get_contents($root.'/a/file')==='payload','existing file not truncated');
    cms_file_disk_link($root.'/a/file',$root.'/b/copy');
    fi_check(file_get_contents($root.'/b/copy')==='payload'&&file_exists($root.'/a/file'),'stage remains');
    fi_reject(fn()=>cms_file_disk_move($root.'/a/file',$root.'/b/copy','file'));
    fi_check(file_get_contents($root.'/a/file')==='payload'&&file_get_contents($root.'/b/copy')==='payload','collision preserves both');
    cms_file_disk_move($root.'/a/file',$root.'/b/moved','file');
    fi_check(!file_exists($root.'/a/file')&&file_get_contents($root.'/b/moved')==='payload','file move');
    cms_file_disk_create_directory($root.'/reserved',0700);
    cms_file_disk_move($root.'/b/copy',$root.'/reserved/payload','file',true);
    fi_check(!file_exists($root.'/b/copy')&&file_get_contents($root.'/reserved/payload')==='payload','reserved atomic file move');
    fi_reject(fn()=>cms_file_disk_move($root.'/b/moved',$root.'/reserved/payload','file',true));
    fi_check(file_get_contents($root.'/b/moved')==='payload','reserved collision preserves source');
    cms_file_disk_move($root.'/b',$root.'/renamed','directory');
    fi_check(!file_exists($root.'/b')&&file_get_contents($root.'/renamed/moved')==='payload','directory move');
    symlink($root.'/renamed',$root.'/alias');symlink($root.'/renamed/moved',$root.'/link');symlink($root.'/missing',$root.'/dangling');
    fi_check(cms_file_disk_kind($root.'/alias')===null&&cms_file_disk_kind($root.'/link')===null,'symlinks are not resources');
    fi_reject(fn()=>cms_file_disk_create_empty($root.'/alias/new',0644));
    fi_reject(fn()=>cms_file_disk_link($root.'/link',$root.'/new'));
    fi_reject(fn()=>cms_file_disk_link($root.'/renamed/moved',$root.'/dangling'));
    fi_reject(fn()=>cms_file_disk_move($root.'/renamed',$root.'/a','directory'));
    fi_reject(fn()=>cms_file_disk_move($root.'/renamed',$root.'/renamed/child','directory'));
    fi_reject(fn()=>cms_file_disk_move($root.'/renamed/moved',$root.'/new','directory'));
    fi_check(file_get_contents($root.'/renamed/moved')==='payload'&&!file_exists($root.'/renamed/new'),'rejected moves preserve source');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
}
echo "PASS: $n shared identity, canonical URL and disk lifecycle checks.\n";
