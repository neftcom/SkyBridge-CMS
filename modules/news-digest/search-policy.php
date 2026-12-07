<?php
// Automatic collection policy, independent of published thematic catalogs.
require_once dirname(__DIR__,2).'/system/core/search-text.php';
function sps_digest_section_keys(): array {
    return ['gost','sp','minstroy','rostechnadzor','rosstandart','regulation','law','science','events','other'];
}
function sps_digest_sections_labels(?string $locale=null): array {
    require_once dirname(__DIR__,2).'/system/core/locale.php';
    $locale??=cms_ui_locale();$out=[];
    foreach(sps_digest_section_keys() as $key) $out[$key]=cms_mt('news-digest','section_'.$key,'',$locale);
    return $out;
}
function sps_digest_policy(array $state): array {
    $default=['sections'=>array_fill_keys(sps_digest_section_keys(),true),
        'include'=>[],'exclude'=>[],'mode'=>'any'];
    $p=$state['search_policy'] ?? $default;
    if (!is_array($p)) throw new RuntimeException('Повреждены настройки поиска.');
    $p+=$default;
    if (!is_array($p['sections']) || !is_array($p['include']) || !is_array($p['exclude']) || !in_array($p['mode'],['any','all'],true))
        throw new RuntimeException('Повреждены правила поиска.');
    return $p;
}
function sps_digest_words($raw): array {
    if (!is_string($raw) || strlen($raw)>32000 || !preg_match('//u',$raw)) throw new InvalidArgumentException('Проверьте ключевые слова.');
    $out=[];
    foreach (preg_split('/[\r\n;]+/u',$raw) as $line) {
        $line=trim(sps_search_fold($line));
        if ($line==='') continue;
        if (!preg_match('/^[\p{L}\p{N}\p{M}]+\*?(?:[\s-]+[\p{L}\p{N}\p{M}]+\*?)*$/uD',$line)) throw new InvalidArgumentException('Ключевые слова: слова или фразы; * только в конце слова.');
        $out[$line]=$line;
    }
    return array_values($out);
}
function sps_digest_policy_input(array $post): array {
    $sections=array_fill_keys(sps_digest_section_keys(),false);
    $input=$post['sections'] ?? [];
    if (!is_array($input)) throw new InvalidArgumentException('Проверьте разделы.');
    foreach ($input as $id) {
        if (!is_string($id) || !array_key_exists($id,$sections)) throw new InvalidArgumentException('Неизвестный раздел.');
        $sections[$id]=true;
    }
    $mode=$post['keyword_mode'] ?? 'any';
    if (!in_array($mode,['any','all'],true)) throw new InvalidArgumentException('Проверьте режим поиска.');
    return ['sections'=>$sections,'include'=>sps_digest_words($post['include_words'] ?? ''),
        'exclude'=>sps_digest_words($post['exclude_words'] ?? ''),'mode'=>$mode];
}
function sps_digest_word_matches(string $text,string $word): bool {
    $word=sps_search_fold($word);
    $parts=preg_split('/[\s-]+/u',$word,-1,PREG_SPLIT_NO_EMPTY);$regex=[];
    foreach ($parts as $part) {
        $prefix=str_ends_with($part,'*');$regex[]=preg_quote($prefix?substr($part,0,-1):$part,'~').($prefix?'[\p{L}\p{N}\p{M}]*':'');
    }
    return $regex && preg_match('~(?<![\p{L}\p{N}\p{M}])'.implode('[\s\p{Pd}]+',$regex).'(?![\p{L}\p{N}\p{M}])~u',$text)===1;
}
function sps_digest_section_url(string $url): ?string {
    $p=parse_url($url);if (!is_array($p)) return null;
    $host=strtolower($p['host'] ?? '');$path=strtolower($p['path'] ?? '');
    if ($host==='protect.gost.ru' && preg_match('~^/(gost|sp)(?:/|$)~',$path,$m)) return $m[1];
    if (in_array($host,['minstroyrf.gov.ru','www.minstroyrf.gov.ru'],true)) return 'minstroy';
    if (in_array($host,['gosnadzor.ru','www.gosnadzor.ru'],true)) return 'rostechnadzor';
    if (in_array($host,['rst.gov.ru','www.rst.gov.ru','gost.ru','www.gost.ru'],true)) return 'rosstandart';
    if ($host==='regulation.gov.ru') return 'regulation';
    if ($host==='publication.pravo.gov.ru') return 'law';
    if (in_array($host,['mdpi.com','www.mdpi.com','doi.org','api.crossref.org'],true)) return 'science';
    return null;
}
function sps_digest_item_sections(array $item): array {
    if (($item['kind'] ?? '')==='event') return ['events'];
    $url=sps_digest_section_url((string)($item['url'] ?? ''));
    if (in_array($url,['gost','sp'],true)) return [$url];
    $title=(string)($item['title'] ?? '');$sections=[];
    if (preg_match('/(?<![\p{L}\p{N}\p{M}])ГОСТ(?:\s*Р)?(?=[\s\d.,:;()\-–—]|$)|государственн\p{L}*\s+стандарт\p{L}*/iu',$title)) $sections[]='gost';
    if (preg_match('/(?<![\p{L}\p{N}\p{M}])СП(?=\s*(?:\d|[«"])|$)|свод\p{L}*\s+правил/iu',$title)) $sections[]='sp';
    $excerpt=(string)($item['excerpt'] ?? '');
    if (preg_match('/(?:изменени\p{L}*|поправк\p{L}*|утверждени\p{L}*|введени\p{L}*)[^.!?\n]{0,80}ГОСТ(?:\s*Р)?\s*\d/iu',$excerpt)) $sections[]='gost';
    if (preg_match('/(?:изменени\p{L}*|поправк\p{L}*|утверждени\p{L}*|введени\p{L}*)[^.!?\n]{0,80}(?<![\p{L}])СП\s*\d/iu',$excerpt)) $sections[]='sp';
    if ($sections) return array_values(array_unique($sections));
    if (preg_match('/Ростехнадзор|Федеральн\p{L}*\s+служб\p{L}*\s+по\s+экологическому,\s*технологическому\s+и\s+атомному\s+надзору/iu',$title)) return ['rostechnadzor'];
    if (preg_match('/Минстрой|Министерств\p{L}*\s+строительства\s+и\s+жилищно-коммунального\s+хозяйства/iu',$title)) return ['minstroy'];
    if (preg_match('/Росстандарт|Федеральн\p{L}*\s+агентств\p{L}*\s+по\s+техническому\s+регулированию\s+и\s+метрологии/iu',$title)) return ['rosstandart'];
    return [$url ?? sps_digest_section_url((string)($item['source'] ?? '')) ?? 'other'];
}
// A disabled source remains configured. This is not a revocation of content rights.
function sps_digest_source_disabled(array $state,string $source): bool {
    return in_array($source,$state['disabled_sources'] ?? [],true);
}
function sps_digest_source_active(array $state,string $source,string $type='auto'): bool {
    if (sps_digest_source_disabled($state,$source)) return false;
    $sections=sps_digest_policy($state)['sections'];
    if (!in_array(true,$sections,true)) return false;
    if ($type==='event') return !empty($sections['events']);
    if (rtrim($source,'/')==='https://protect.gost.ru') return !empty($sections['gost']) || !empty($sections['sp']);
    $key=sps_digest_section_url($source);
    if (in_array($key,['law','regulation'],true)) {
        foreach (['gost','sp','minstroy','rostechnadzor','rosstandart',$key] as $section) if (!empty($sections[$section])) return true;
        return false;
    }
    return !in_array($key,['gost','sp','science','minstroy','rostechnadzor','rosstandart'],true) || !empty($sections[$key]);
}
function sps_digest_telegram_source_active(array $state,string $id,string $username): bool {
    return !sps_digest_source_disabled($state,$id) && !sps_digest_source_disabled($state,'@'.strtolower($username));
}
// Stable issue identity for data and policy; localized text only at presentation.
function sps_digest_filter_issue(array $item,array $state): ?array {
    if (sps_digest_manual($item)) return null;
    $source=(string)($item['source'] ?? '');
    if (sps_digest_source_disabled($state,$source)) return ['probe_disabled'];
    if ($source!=='' && in_array($source,$state['sources'] ?? [],true) && !sps_digest_source_active($state,$source,$state['source_types'][$source] ?? 'auto'))
        return ['filter_source_section'];
    if (str_starts_with($item['kind'] ?? '','telegram-')) {
        $channel=(string)($item['telegram_channel_id'] ?? '');
        if (!sps_digest_telegram_source_active($state,$channel,basename($source)) || sps_digest_source_disabled($state,(string)($item['telegram_context'] ?? '')) || sps_digest_source_disabled($state,(string)($item['telegram_editor_id'] ?? ''))) return ['filter_telegram_disabled'];
    }
    $p=sps_digest_policy($state);
    foreach (sps_digest_item_sections($item) as $section) if (empty($p['sections'][$section])) return ['filter_section',$section];
    if (($item['kind'] ?? '')==='event' || ($item['kind'] ?? '')==='telegram-reference') return null;
    $title=trim(sps_search_fold((string)($item['title'] ?? '')));
    if ($title==='' || preg_match('/^(?:тест|test|проверка|test post)[\s.!?]*$/uD',$title)) return ['filter_service'];
    // Section and service-record rules still apply. With no keyword rules
    // the body cannot change the outcome, so do not fold it.
    if(!$p['exclude']&&!$p['include']) return null;
    $excerpt=(string)($item['excerpt'] ?? '');$body=(string)($item['source_text'] ?? '');
    // Project portal metadata describes the procedure, not the regulated subject.
    if (sps_digest_section_url($source)==='regulation') {
        if (preg_match('/^\s*ID проекта:/iu',$excerpt)) $excerpt='';
        if (preg_match('/^\s*ID проекта:/iu',$body)) $body='';
    }
    $text=sps_search_fold(implode(' ',[$title,$excerpt,$body]));
    foreach ($p['exclude'] as $word) if (sps_digest_word_matches($text,$word)) return ['filter_excluded_word',$word];
    if (!$p['include']) return null;
    $hits=0;foreach ($p['include'] as $word) if (sps_digest_word_matches($text,$word)) ++$hits;
    return (($p['mode']==='all' && $hits!==count($p['include'])) || !$hits)?['filter_missing_words']:null;
}
function sps_digest_filter_issue_text(array $issue,?string $locale=null): string {
    require_once dirname(__DIR__,2).'/system/core/locale.php';
    $locale??=cms_ui_locale();$key=$issue[0];
    $text=cms_mt('news-digest',$key,'',$locale);
    if($key==='filter_section') return sprintf($text,sps_digest_sections_labels($locale)[$issue[1]]??$issue[1]);
    if($key==='filter_excluded_word') return sprintf($text,$issue[1]);
    return $text;
}
function sps_digest_filter_reason(array $item,array $state,?string $locale=null): string {
    $issue=sps_digest_filter_issue($item,$state);
    return $issue===null?'':sps_digest_filter_issue_text($issue,$locale);
}
function sps_digest_policy_revision(array $state): string {
    return hash('sha256',serialize([sps_digest_policy($state),$state['disabled_sources'] ?? [],$state['sources'] ?? [],$state['telegram_channels'] ?? [],$state['telegram_groups'] ?? [],$state['telegram_editors'] ?? [],$state['source_types'] ?? []]));
}
function sps_digest_active_source_lines(array $state): array {
    $out=[];
    foreach ($state['sources'] as $url) if (sps_digest_source_active($state,$url,$state['source_types'][$url] ?? 'auto')) $out[]=($state['source_types'][$url] ?? 'auto').' '.$url;
    foreach ($state['telegram_channels'] ?? [] as $channel) if (!sps_digest_source_disabled($state,$channel)) $out[]='telegram '.$channel;
    return $out;
}
