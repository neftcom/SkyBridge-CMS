<?php
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));require DR.'/system/core/locale.php';
$_GET=['lang'=>$argv[1]??'en'];
$edition=['id'=>1,'kind'=>'original','language'=>'sa-deva','title'=>'Original <unsafe>','bibliography'=>'Fixture provenance','date_note'=>'','contributor'=>'','license'=>'Fixture license','attribution'=>'Author','source_url'=>''];
$section=['id'=>3,'label'=>'Folio 1r','reference'=>'f.1r','url'=>'/library?tls_7=3'];
$file=['url'=>'/files/'.str_repeat('a',32).'.png?file_version=1&file_sha256='.str_repeat('b',64),'name'=>'Scan.png','mime'=>'image/png','version'=>1];
$reading=['edition'=>$edition,'section'=>$section,'url'=>'/library?tls_7=3','relation'=>'selected','text'=>'ज्योतिषम्','files'=>[$file],'unavailable_files'=>0,'citation'=>'E1:2 / S3:1'];
$translation=array_replace($reading,['edition'=>array_replace($edition,['id'=>2,'kind'=>'translation','language'=>'ru','title'=>'Translation']),'relation'=>'partial','text'=>'<script>window.injected=true</script> '.str_repeat('long_word_',90),'files'=>[]]);
$latin=array_replace($reading,['edition'=>array_replace($edition,['id'=>4,'kind'=>'transliteration','language'=>'sa-latn','title'=>'IAST']),'relation'=>'exact','text'=>'jyotiṣam','files'=>[]]);
$block=['id'=>7,'data'=>['mode'=>'reader','catalog_url'=>'/library','work_url'=>'/library?tlw_7=1','edition_url'=>'/library?tle_7=1','work'=>['id'=>1,'title'=>'Manuscript'],'edition'=>$edition,'breadcrumbs'=>[$section],'collection'=>'','q'=>'','search_path'=>'/library','sections'=>[],'readings'=>[$reading,$translation,$latin],'compare_previous'=>null,'compare_next'=>null]];
echo '<section class="cms-block text-library">';require DR.'/templates/base-minimal/modules/text-library/reader.php';echo '</section>';
