<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];$_COOKIE=[];
require DR.'/system/core/content.php';
require DR.'/templates/base-minimal/components/field-control.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|DomainException $e){ck(true,'reject');return;}throw new LogicException('Expected rejection');}
$public='c-'.str_repeat('a',32);$hidden='c-'.str_repeat('b',32);
$fields=[];
foreach(['attachment'=>'file','photo'=>'image','link'=>'reference','links'=>'references','caption'=>'text'] as $name=>$kind)
    $fields[$name]=['field_type'=>$kind,'title'=>$name,'archived'=>0,'public'=>1,'author_input'=>1,'reply_input'=>1,'required'=>0];
$fields['private']=array_replace($fields['link'],['public'=>0]);$fields['retired']=array_replace($fields['photo'],['archived'=>1]);
$fields['attachment']['reply_input']=2;
$author=cms_content_author_fields($fields);$reply=cms_content_author_fields($fields,true);
ck(array_keys($author)===['attachment','photo','link','links','caption'],'author can input public media and links');
ck(array_keys($reply)===array_keys($author)&&$reply['attachment']['required']===1,'same reply schema and separate required mode');
ck(array_keys(cms_content_scoped_fields($fields))===['caption'],'delegated editor rights not extended');
$lookups=[];$lookup=static function($ids) use($public,&$lookups) {$lookups[]=$ids;return array_intersect_key([$public=>true],array_fill_keys($ids,true));};
$seen=[];$media=static function($paths) use(&$seen){$seen=$paths;return ['/files/public.pdf'=>true,'/files/photo.png'=>true,'/files/private.pdf'=>false];};
$check=static fn($values)=>cms_content_author_check_targets($author,$values,$lookup,$media);
$check(['link'=>$public,'links'=>$public,'attachment'=>'/files/public.pdf','photo'=>'/files/photo.png','caption'=>'text']);
ck($seen===['/files/public.pdf','/files/photo.png'],'batch of canonical media identities');
ck($lookups===[[$public]],'one lookup for repeated reference across two fields');
foreach([['link'=>$hidden],['links'=>$public."\n".$hidden],['attachment'=>'/files/private.pdf'],['attachment'=>'/files/unclaimed.pdf'],['photo'=>'/files/../secret.png'],['photo'=>'https://example.test/a.png'],['link'=>'invalid'],['links'=>$public."\n".$public]] as $bad) reject(fn()=>$check($bad));
$check(['caption'=>'unrelated']);ck(true,'scalar input unaffected');
$html=cms_content_author_controls($reply,'en',true);
ck(str_contains($html,'name="values[attachment]" type="text"')&&str_contains($html,'placeholder="/files/example.pdf"'),'common file field and expected format');
ck(str_contains($html,'name="values[photo]" type="text"')&&str_contains($html,'placeholder="/files/example.png"'),'common image field');
ck(str_contains($html,'<textarea name="values[links]" rows="3"')&&str_contains($html,'name="values[link]" type="text"'),'single and multiple relationship fields');
ck(!str_contains($html,'values[private]')&&!str_contains($html,'values[retired]'),'hidden fields not exposed');
ck(str_contains($html,cms_t('author_public_file_hint','en'))&&str_contains($html,cms_t('author_public_reference_hint','en')),'localized hints');
ck(!str_contains($html,'/vid/')&&!str_contains($html,'type="file"'),'no administrator endpoint or upload grant');
echo "PASS: $n author field, shared rendering and public target gate checks (mock availability).\n";
