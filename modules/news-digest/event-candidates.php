<?php
require_once __DIR__.'/model.php';
require_once dirname(__DIR__).'/events/record.php';
function sps_digest_event_key(string $url): string {
    return rtrim(explode('#',trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8')),2)[0],'/');
}
function sps_digest_event_published(): array {
    $dir=sps_module_data('events');$out=[];
    foreach (is_file($dir.'/list.dat')?(file($dir.'/list.dat',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: []):[] as $id) {
        if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) continue;
        $event=sps_event_fields($dir.'/cfg_'.$id.'.dat');
        $url=sps_digest_event_key($event['link_source']);
        if ($url!=='') $out[$url]=$id;
    }
    return $out;
}
function sps_digest_event_candidates(?array $state=null): array {
    $state ??= sps_digest_read();$published=sps_digest_event_published();
    $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    $out=[];
    foreach ($state['items'] as $id=>$item) {
        if (($item['kind'] ?? '')!=='event' || !empty($item['dismissed']) || isset($published[sps_digest_event_key($item['url'])])) continue;
        $date=$item['event_date'] ?? '';
        if ($date!=='' && $date<$today) continue;
        $out[$id]=$item;
    }
    return $out;
}
function sps_digest_event_candidate($id): array {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new InvalidArgumentException('Неизвестный анонс.');
    $item=sps_digest_event_candidates()[$id] ?? null;
    if (!$item) throw new RuntimeException('Анонс уже опубликован, прошел или недоступен.');
    return $item;
}
