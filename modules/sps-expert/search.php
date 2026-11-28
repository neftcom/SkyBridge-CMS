<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once __DIR__.'/sections.php';
require_once dirname(__DIR__,2).'/system/public-search.php';
require_once dirname(__DIR__,2).'/system/storage/pdf-search.php';
require_once dirname(__DIR__,2).'/system/storage/media-access.php';
require_once dirname(__DIR__,2).'/system/storage/media-aliases.php';
require_once dirname(__DIR__).'/newstape/attachments.php';
require_once dirname(__DIR__).'/experts/profile.php';

// Add only a file reachable from currently visible material. Do not crawl
// the media directory on public requests or include unreferenced uploads.
function sps_search_add_document(array &$docs,$reference,string $title='',string $description='',bool $explicit=false): void {
    if (!is_string($reference) || $reference==='') return;
    $relative=sps_media_ref_path($reference);
    if ($relative==='') return;
    try {
        $relative=sps_media_alias_target(DR,$relative);
        if (!$explicit && strtolower(pathinfo($relative,PATHINFO_EXTENSION))!=='pdf') return;
        $path=sps_data_path('media/'.$relative);
        if (!cms_record_is_file($path) || realpath($path)!==$path) return;
        $url='/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
    } catch(Throwable $error) {return;}
    if (isset($docs[$relative]) && (!$explicit || !empty($docs[$relative]['explicit']))) return;
    $filename=basename($relative);
    $docs[$relative]=['kind'=>'document','url'=>$url,'title'=>$title!==''?$title:$filename,
        'summary'=>$description,'text'=>'','explicit'=>$explicit,'relative'=>$relative];
}
function sps_search_html_documents(array &$docs,string $html,string $title): void {
    foreach (sps_media_html_paths($html) as $relative) {
        if (strtolower(pathinfo($relative,PATHINFO_EXTENSION))!=='pdf') continue;
        $url='/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
        sps_search_add_document($docs,$url,'',$title);
    }
}
function sps_search_page_parts($page,array $record): iterable {
    $tabs=sps_site_public_tabs($page->id,$record);
    if ($tabs) {
        foreach($tabs as $i=>$tab) yield [
            'url'=>sps_site_page_path($page->id).($i?'?tab='.rawurlencode($tab['id']):''),
            'title'=>sps_text($page->name).' · '.$tab['title'],'html'=>$tab['html'],
            'legacy'=>!sps_site_theme_minimal() && (($page->id==='company' && $tab['id']==='services') || $page->id==='services'),
            'blocks'=>$tab['blocks'] ?? []
        ];
    } else yield ['url'=>sps_site_page_path($page->id),'title'=>sps_text($page->name),
        'html'=>sps_article_html($record),'legacy'=>!sps_site_theme_minimal() && in_array($page->id,['company','services'],true),'blocks'=>$record['page_blocks'] ?? []];
}
function sps_search_public_items(string $kind='all'): iterable {
    $wantDocs=in_array($kind,['all','document'],true);
    $docs=[];$groups=[];$presentation=false;$sections=sps_sections();$origin=sps_origin();
    foreach ($sections as $id=>$page) {
        if (!in_array($page->template,['def/template','sps-expert','sps-expert.home','sps-expert.contacts','base-minimal','base-minimal.contacts'],true)) continue;
        if (in_array($kind,['all','page','document'],true)) {
            $record=sps_article_read(sps_data_path('pages/page_'.$id.'.dat'));
            foreach (sps_search_page_parts($page,$record) as $part) {
                if ($id==='services' && ($record['page_view'] ?? '')==='simple' && in_array('competencies',$part['blocks'],true)) {
                    $html=sps_competence_services_html($part['html'],sps_competence_catalog());
                } elseif (in_array('competencies',$part['blocks'],true)) {
                    $extra=sps_competence_missing_html($part['html'],sps_competence_catalog(),$part['legacy'],$html);
                    $html.=$extra;
                } else $html=sps_competence_public_html($part['html'],$part['legacy']);
                if (in_array('services-detail',$part['blocks'],true)) $html.="\n".sps_site_services_detail();
                if ($wantDocs) {
                    sps_search_html_documents($docs,$html,$part['title']);
                    foreach ($part['blocks'] as $block) if (str_starts_with($block,'docs-')) {
                        $group=substr($block,5);
                        if ($group==='presentation') {
                            $group='council';
                            if (sps_site_doc_group_public($group)) $presentation=true;
                        }
                        if (sps_site_doc_group_public($group)) $groups[$group]=true;
                    }
                }
                if ($kind!=='document') yield ['kind'=>'page','url'=>$part['url'],'title'=>$part['title'],'text'=>sps_search_plain($html)];
            }
            if ($wantDocs && $page->module==='documents' && sps_site_doc_group_public('company')) $groups['company']=true;
        }
        $type=array_search($page->module,sps_feed_modules(),true);
        if ($page->module==='experts') $type='experts';
        if ($type===false || !in_array($kind,['all','document',$type],true)) continue;
        $rows=sps_site_rows($page->module);$dir=sps_module_data($page->module);
        foreach (sps_records($page,false,null,$rows) as $item) {
            $recordId=$item['id'];$row=$rows[$recordId] ?? null;
            if (!$row) continue;
            $title=$item['title'];$summary='';$refs=[];
            if ($type==='events') {
                $fields=$item['event'];
                $html=cms_record_contents($dir.'/content_'.$recordId.'.dat');
                $refs=[$fields['link_file'],$fields['link_source']];
            } elseif ($type==='experts') {
                if (in_array($recordId,['lukyanov-aleksandr-sergeevich','mityashin-vyacheslav-aleksandrovich'],true)) continue;
                $cfg=sps_fields($dir.'/cfg-'.$recordId.'.dat',['cfg_file'])['cfg_file'] ?? [];
                $title=sps_text($cfg[1] ?? $title);$summary=sps_text($cfg[2] ?? '');
                $html=cms_record_contents($dir.'/prev-'.$recordId.'.dat');
                if (($cfg[8] ?? '')==='1') foreach ([4,9,5] as $key) $summary.=' '.sps_text($cfg[$key] ?? '');
                if ($wantDocs) {
                    $credentials=[];
                    foreach (sps_expert_public_documents($row,$cfg) as $doc) {
                        $label=sps_text($doc['title'] ?? '');
                        $details=trim(sps_text($doc['number'] ?? '').' '.sps_text($doc['period'] ?? ''));
                        $credentials[]=trim($label.' '.$details);
                        sps_search_add_document($docs,$doc['file'] ?? '',$label,trim($title.' · '.$details),true);
                    }
                    // The documents tab exposes the public credential metadata
                    // even when a scan has not been uploaded.
                    if ($credentials) yield ['kind'=>'document','url'=>substr($item['url'],strlen($origin)).'/documents',
                        'title'=>'Документы · '.$title,'text'=>implode(' · ',$credentials)];
                }
            } else {
                $article=sps_article_read($dir.'/txt-'.$recordId.'.dat');
                $view=sps_article_public_view($article,null,false);$html=$view['html'];$summary=$view['summary'];
                if ($type!=='jobs') $refs[]=$row[3] ?? '';
                if ($type==='news') $refs=array_merge($refs,[$row[6] ?? ''],sps_news_attachments_from_row($row));
            }
            if (!is_string($html)) continue;
            if (in_array($type,['events','experts'],true)) $html=sps_competence_public_html($html);
            if ($wantDocs) {
                sps_search_html_documents($docs,$html,$title);
                foreach($refs as $reference) sps_search_add_document($docs,$reference,'',$title);
            }
            if ($kind!=='document') yield ['kind'=>$type,'url'=>substr($item['url'],strlen($origin)),
                'title'=>$title,'summary'=>$summary,'text'=>sps_search_plain($html)];
        }
    }
    // Publications now have canonical public block placements.
    require_once dirname(__DIR__).'/publication/block-model.php';
    foreach(sps_feed_modules() as $type=>$module) {
        if (!in_array($kind,['all','document',$type],true)||!($page=sps_feed_section($module))) continue;
        foreach(sps_site_rows($module) as $row) {
            if (!($item=cms_material_item($module,$row,true))) continue;
            $href=cms_material_href(sps_site_page_path($page->id),$page->publicationBlock,$item['id']);
            if ($kind!=='document') yield ['kind'=>$type,'url'=>$href,'title'=>$item['title'],'summary'=>$item['summary'],'text'=>sps_search_plain($item['body'])];
            if ($wantDocs) {
                sps_search_html_documents($docs,$item['body'],$item['title']);
                foreach($item['files'] as $file) sps_search_add_document($docs,$file['url'],$file['label'],$item['title']);
            }
        }
    }
    foreach(['documents','advantages','gratitude'] as $module) {
        $placed=sps_material_placement_pages($module);if (!$placed) continue;$page=$placed[0];
        foreach(sps_site_rows($module) as $row) {
            if (!($item=cms_material_item($module,$row,true))) continue;
            if (in_array($kind,['all','page'],true)) yield ['kind'=>'page','url'=>cms_material_href(sps_site_page_path($page->id),$page->publicationBlock,$item['id']),'title'=>$item['title'],'text'=>sps_search_plain($item['body'])];
            if ($wantDocs) {
                sps_search_html_documents($docs,$item['body'],$item['title']);
                foreach($item['files'] as $file) sps_search_add_document($docs,$file['url'],$file['label'],$item['title'],true);
            }
        }
    }
    if (!$wantDocs) return;
    if ($groups) foreach(sps_site_rows('documents') as $row) {
        if (!sps_content_row_public('documents',$row) || !isset($groups[sps_site_doc_group($row)])) continue;
        $path=sps_data_path('modules/documents/txt-'.$row[0].'.dat');
        $html=cms_record_is_file($path)?sps_document_description_html(cms_record_contents($path),$row[1]):'';
        $body=sps_search_plain($html);
        sps_search_add_document($docs,$row[2] ?? '',sps_text($row[1]),$body,true);
        sps_search_html_documents($docs,$html,sps_text($row[1]));
    }
    foreach (sps_storage_json_read(sps_data_path('modules/snippets/snippets.dat')) as $snippet) {
        if (($snippet['id'] ?? '')==='presentation' && $presentation)
            sps_search_add_document($docs,$snippet['snippet'] ?? '','Презентация компании','',true);
        if (($snippet['id'] ?? '')==='referencing' && sps_feed_section('jobs'))
            sps_search_add_document($docs,$snippet['snippet'] ?? '','Референс-лист','',true);
    }
    if (isset($sections['contacts']))
        sps_search_add_document($docs,sps_site_picks()['requisites_file'] ?? '','Справка с реквизитами','',true);
    // Recheck the whole result set before reading any cached PDF text.
    $access=sps_media_access_many(DR,array_keys($docs));
    foreach ($docs as $relative=>$doc) {
        if (!$access[$relative]['allowed']) continue;
        $text=strtolower(pathinfo($relative,PATHINFO_EXTENSION))==='pdf'?sps_pdf_search_read(DR,$relative):'';
        $doc['text']=$text;$doc['pdf_text']=$text!=='';
        yield $doc;
    }
}
