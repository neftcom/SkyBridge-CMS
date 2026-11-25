<?php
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
        if (!is_file($path) || realpath($path)!==$path || !sps_media_access(DR,$relative)['allowed']) return;
        $url='/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
    } catch(Throwable $error) {return;}
    if (isset($docs[$relative]) && (!$explicit || !empty($docs[$relative]['explicit']))) return;
    $filename=basename($relative);
    $docs[$relative]=['kind'=>'document','url'=>$url,'title'=>$title!==''?$title:$filename,
        'summary'=>$description,'text'=>'','explicit'=>$explicit,'relative'=>$relative];
}
function sps_search_html_documents(array &$docs,string $html,string $title): void {
    $html=preg_replace('~<!--.*?-->|<(?:script|style|template)\b[^>]*>.*?</(?:script|style|template)\s*>~is','',$html) ?? '';
    $tokens=<<<'REGEX'
~<a(?=\s|>)(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attrs=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    preg_match_all($tokens,$html,$links);
    foreach ($links[0] as $link) {
        preg_match_all($attrs,$link,$matches,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
        foreach($matches as $a) if (strtolower($a[1])==='href')
            sps_search_add_document($docs,$a[2] ?? $a[3] ?? $a[4] ?? '', '',$title);
    }
}
function sps_search_doc_group_allowed(string $group): bool {
    if (!Module::isIntegrationPage('documents')) return false;
    return match($group) {
        'company'=>sps_site_page_public('company') || sps_site_page_public('documents'),
        'council'=>sps_site_page_public('company'),
        'laboratory','expertise'=>sps_site_page_public($group),
        default=>false
    };
}
function sps_search_page_parts($page,array $record): iterable {
    $tabs=sps_site_tabs($page->id,$record);
    if ($tabs) {
        foreach($tabs as $i=>$tab) yield [
            'url'=>sps_site_page_path($page->id).($i?'?tab='.rawurlencode($tab['id']):''),
            'title'=>sps_text($page->name).' · '.$tab['title'],'html'=>$tab['html'],
            'legacy'=>($page->id==='company' && $tab['id']==='services') || $page->id==='services',
            'blocks'=>$tab['blocks'] ?? []
        ];
    } else yield ['url'=>sps_site_page_path($page->id),'title'=>sps_text($page->name),
        'html'=>sps_article_html($record),'legacy'=>in_array($page->id,['company','services'],true),'blocks'=>$record['page_blocks'] ?? []];
}
function sps_search_public_items(string $kind='all'): iterable {
    $wantDocs=in_array($kind,['all','document'],true);
    $docs=[];$groups=[];$sections=sps_sections();$origin=sps_origin();
    foreach ($sections as $id=>$page) {
        if (!in_array($page->template,['def/template','sps-expert','sps-expert.home','sps-expert.contacts'],true)) continue;
        if ($page->module!=='no/module' && !Module::isIntegrationPage($page->module)) continue;
        if (in_array($kind,['all','page','document'],true)) {
            $record=sps_article_read(sps_data_path('pages/page_'.$id.'.dat'));
            foreach (sps_search_page_parts($page,$record) as $part) {
                $html=sps_competence_public_html($part['html'],$part['legacy']);
                if (in_array('competencies',$part['blocks'],true))
                    $html.=sps_competence_missing_html($part['html'],sps_competence_catalog(),$part['legacy']);
                if ($wantDocs) {
                    sps_search_html_documents($docs,$html,$part['title']);
                    foreach ($part['blocks'] as $block) if (str_starts_with($block,'docs-')) {
                        $group=substr($block,5);if ($group==='presentation') $group='council';
                        if (sps_search_doc_group_allowed($group)) $groups[$group]=true;
                    }
                }
                if ($kind!=='document') yield ['kind'=>'page','url'=>$part['url'],'title'=>$part['title'],'text'=>sps_search_plain($html)];
            }
            if ($wantDocs && $page->module==='documents' && sps_search_doc_group_allowed('company')) $groups['company']=true;
        }
        $type=array_search($page->module,sps_feed_modules(),true);
        if ($page->module==='experts') $type='experts';
        if ($type===false || !in_array($kind,['all','document',$type],true)) continue;
        $rows=sps_site_rows($page->module);$dir=sps_module_data($page->module);
        foreach (sps_records($page) as $item) {
            $recordId=$item['id'];$row=$rows[$recordId] ?? null;
            if (!$row) continue;
            $title=$item['title'];$summary='';$refs=[];
            if ($type==='events') {
                $fields=sps_event_fields($dir.'/cfg_'.$recordId.'.dat');
                $html=file_get_contents($dir.'/content_'.$recordId.'.dat');
                $refs=[$fields['link_file'],$fields['link_source']];
            } elseif ($type==='experts') {
                if (in_array($recordId,['lukyanov-aleksandr-sergeevich','mityashin-vyacheslav-aleksandrovich'],true)) continue;
                $cfg=sps_fields($dir.'/cfg-'.$recordId.'.dat',['cfg_file'])['cfg_file'] ?? [];
                $title=sps_text($cfg[1] ?? $title);$summary=sps_text($cfg[2] ?? '');
                $html=file_get_contents($dir.'/prev-'.$recordId.'.dat');
                if (($cfg[8] ?? '')==='1') foreach ([4,9,5] as $key) $summary.=' '.sps_text($cfg[$key] ?? '');
                if ($wantDocs) foreach(sps_expert_public_documents($row,$cfg) as $doc)
                    if (($doc['visible'] ?? false)===true)
                        sps_search_add_document($docs,$doc['file'] ?? '',sps_text($doc['title'] ?? ''),$title.' · '.sps_text($doc['number'] ?? ''),true);
            } else {
                $article=sps_article_read($dir.'/txt-'.$recordId.'.dat');
                $html=sps_article_html($article);$summary=$article['summary'];
                if ($type!=='jobs') $refs[]=$row[3] ?? '';
                if ($type==='news') $refs=array_merge($refs,[$row[6] ?? ''],sps_news_attachments_from_row($row));
            }
            if (!is_string($html)) continue;
            if ($wantDocs) {
                sps_search_html_documents($docs,$html,$title);
                foreach($refs as $reference) sps_search_add_document($docs,$reference,'',$title);
            }
            if ($kind!=='document') yield ['kind'=>$type,'url'=>substr($item['url'],strlen($origin)),
                'title'=>$title,'summary'=>$summary,'text'=>sps_search_plain($html)];
        }
    }
    if (!$wantDocs) return;
    if ($groups) foreach(sps_site_rows('documents') as $row) {
        if (!sps_content_row_public('documents',$row) || !isset($groups[sps_site_doc_group($row)])) continue;
        $path=sps_data_path('modules/documents/txt-'.$row[0].'.dat');
        $body=is_file($path)?sps_search_plain(file_get_contents($path)):'';
        sps_search_add_document($docs,$row[2] ?? '',sps_text($row[1]),$body,true);
    }
    foreach (sps_storage_json_read(sps_data_path('modules/snippets/snippets.dat')) as $snippet) {
        if (($snippet['id'] ?? '')==='presentation' && isset($groups['council']))
            sps_search_add_document($docs,$snippet['snippet'] ?? '','Презентация компании','',true);
        if (($snippet['id'] ?? '')==='referencing' && sps_feed_section('jobs'))
            sps_search_add_document($docs,$snippet['snippet'] ?? '','Референс-лист','',true);
    }
    if (isset($sections['contacts']))
        sps_search_add_document($docs,sps_site_picks()['requisites_file'] ?? '','Справка с реквизитами','',true);
    foreach ($docs as $relative=>$doc) {
        // Recheck after collecting. Cache contents can never grant access.
        if (!sps_media_access(DR,$relative)['allowed']) continue;
        $text=sps_pdf_search_read(DR,$relative);
        $doc['text']=$text;$doc['pdf_text']=$text!=='';
        yield $doc;
    }
}
