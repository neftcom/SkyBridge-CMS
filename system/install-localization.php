<?php
require_once __DIR__.'/core/translation-records.php';

// Setup translations are persisted through the ordinary versioned page writer.
// They are never substituted from a theme manifest during public rendering.
function sps_install_page_titles_inside(PDO $db,string $uid,string $language,array $titles): void {
    foreach($titles as $lang=>$title) if ($lang!==$language) {
        cms_translation_record_write_inside($db,'page',$uid,$lang,[
            'title'=>cms_plain_text($title,4096),'summary'=>'','body'=>''
        ],0);
    }
}

// Only fresh, matching starter pages are eligible. Manual names, altered
// routes and separately configured hosts must keep the owner's own labels.
function sps_install_section_translations_inside(PDO $db,string $language,array $setup): void {
    if (!$db->inTransaction()) throw new LogicException('Installation transaction required.');
    foreach($setup['profiles'] as $preset=>$profile) {
        $title=$profile['titles'][$language]??null;
        $row=cms_query($db,'SELECT p.uid,p.name,p.title FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
            WHERE s.preset=? AND s.route_path=? AND s.host_origin IS NULL',[$preset,$profile['address']])->fetch();
        if ($row && $title!==null && $row['name']===cms_h($title) && $row['title']===cms_h($title))
            sps_install_page_titles_inside($db,$row['uid'],$language,$profile['titles']);
    }
    foreach($setup['module_pages'] as $entry) {
        $title=$entry['titles'][$language]??$entry['titles']['en']??null;
        $row=cms_query($db,'SELECT p.uid,p.name,p.title FROM core_pages p JOIN core_page_blocks b ON b.page_uid=p.uid
            WHERE p.slug=? AND b.module_id=?',[$entry['slug'],$entry['module']])->fetch();
        if ($row && $title!==null && $row['name']===cms_h($title) && $row['title']===cms_h($title))
            sps_install_page_titles_inside($db,$row['uid'],isset($entry['titles'][$language])?$language:'en',$entry['titles']);
    }
}

// A preconfigured landing page may already contain editorial work.
function sps_install_home_language(PDO $db,string $language,array $setup): void {
    $seed=cms_page_seed();
    $title=cms_t('settings_homepage',$language);
    $body=json_decode($seed['body_json'],true,32,JSON_THROW_ON_ERROR);
    $body['source_html']='<p>'.cms_h($setup['home'][$language]??$setup['home']['en']).'</p>';
    cms_revision_record_reserve_inside($db,'page');
    $old=cms_page_edit_snapshot($db,$seed['slug']);
    if ($old!==null&&$old['uid']===$seed['uid']&&(int)$old['revision']===1&&$old['name']===$seed['name']&&$old['title']===$seed['title']&&$old['body_json']===$seed['body_json']) {
        cms_page_store_document_inside($db,$seed['uid'],1,['name'=>cms_h($title),'title'=>cms_h($title),'body_json'=>json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'modified'=>time()],$old);
        foreach($setup['home'] as $lang=>$translation) if ($lang!==$language) {
            cms_translation_record_write_inside($db,'page',$seed['uid'],$lang,[
                'title'=>cms_t('settings_homepage',$lang),'summary'=>'','body'=>$translation
            ],0);
        }
    }
}

