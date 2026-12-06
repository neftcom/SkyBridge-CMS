<?php
require_once __DIR__.'/feeds.php';

// Plain input is editorial evidence, not instructions to the model.
function sps_digest_manual_text(string $text,int $limit=12000,bool $truncate=false): string {
    if (!preg_match('//u',$text) || str_contains($text,"\0")) throw new InvalidArgumentException('Требуется текст UTF-8.');
    $text=trim(preg_replace('/[\p{Z}\s]+/u',' ',$text) ?? '');
    if (preg_match('/^(.{'.$limit.'}).+/usD',$text,$m)) {
        if (!$truncate) throw new InvalidArgumentException('Текст слишком велик. Передайте до '.$limit.' символов за один материал.');
        return $m[1];
    }
    return $text;
}
function sps_digest_manual_extract(array $response): array {
    $raw=$response['body'] ?? '';
    $type=strtolower((string)($response['type'] ?? ''));
    if (!is_string($raw) || strlen($raw)>2097152 || str_contains($raw,"\0"))
        throw new RuntimeException('Недопустимый ответ источника.');
    if (preg_match('/charset\s*=\s*["\x27]?([a-z0-9_-]+)/i',$type,$match) &&
        !in_array(strtolower($match[1]),['utf-8','utf8','us-ascii'],true)) {
        if (!function_exists('iconv')) throw new RuntimeException('Для преобразования кодировки требуется PHP iconv.');
        $converted=@iconv($match[1],'UTF-8',$raw);
        if ($converted===false) throw new RuntimeException('Не удалось определить кодировку. Вставьте текст вручную.');
        $raw=$converted;
    }
    if (!preg_match('//u',$raw)) throw new RuntimeException('Не удалось прочитать кодировку. Вставьте текст вручную.');
    if (str_starts_with($type,'text/plain')) return ['title'=>'','text'=>sps_digest_manual_text($raw,12000,true)];
    if ($type!=='' && !str_starts_with($type,'text/html') && !str_starts_with($type,'application/xhtml+xml'))
        throw new RuntimeException('Ссылка должна вести на HTML-страницу или обычный текст. Вставьте текст вручную.');
    if (!class_exists('DOMDocument')) throw new RuntimeException('Для чтения сайтов требуется PHP DOM.');
    $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);
    try {$ok=$doc->loadHTML('<?xml encoding="UTF-8">'.$raw,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
    finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
    if (!$ok) throw new RuntimeException('Не удалось разобрать страницу. Вставьте текст вручную.');
    $xp=new DOMXPath($doc);
    $title=trim($xp->evaluate('string((//meta[@property="og:title"]/@content)[1])')) ?: trim($xp->evaluate('string((//h1)[1])')) ?: trim($xp->evaluate('string((//title)[1])'));
    foreach (iterator_to_array($xp->query('//script|//style|//noscript|//nav|//header|//footer|//aside|//form|//iframe|//svg|//template|//*[@hidden]|//*[@aria-hidden="true"]')) as $node)
        if ($node->parentNode) $node->parentNode->removeChild($node);
    $root=$xp->query('(//article)[1]')->item(0) ?: $xp->query('(//main)[1]')->item(0) ?: $xp->query('//body')->item(0);
    if (!$root) throw new RuntimeException('Текст страницы не найден.');
    $paragraphs=[];
    foreach ($xp->query('.//p|.//h2|.//h3|.//li|.//blockquote',$root) as $node) {
        if ($node instanceof DOMElement && $node->getElementsByTagName('p')->length>0 && $node->tagName!=='p') continue;
        $text=trim($node->textContent);
        if ($text!=='') $paragraphs[]=$text;
    }
    $text=sps_digest_manual_text($paragraphs?implode("\n",$paragraphs):$root->textContent,12000,true);
    if (strlen($text)<80) throw new RuntimeException('На странице недостаточно доступного текста. Вставьте его вручную.');
    return ['title'=>sps_digest_manual_text($title,240,true),'text'=>$text];
}
// Store evidence before calling AI. Manual records use the existing review queue and
// publication receipt; text-only material never receives a fabricated external URL.
function sps_digest_manual_import(array $post,?callable $fetch=null): string {
    if (($post['manual_confirmed'] ?? '')!=='1') throw new InvalidArgumentException('Подтвердите право передачи текста подключенной модели.');
    foreach (['manual_url','manual_text','manual_title'] as $key)
        if (!is_string($post[$key] ?? '')) throw new InvalidArgumentException('Некорректное поле источника.');
    $url=trim($post['manual_url'] ?? '');$submitted=$url;
    $raw=$post['manual_text'] ?? '';
    if (strlen($raw)>48000 || strlen($url)>2048 || strlen($post['manual_title'] ?? '')>1000)
        throw new InvalidArgumentException('Слишком большой материал.');
    if ($url!=='') {
        $url=sps_digest_url($url);
        if ($url==='' || sps_digest_telegram_url($url)) throw new InvalidArgumentException('Укажите обычный HTTP(S)-источник; Telegram импортируется через разрешенные каналы.');
        $url=explode('#',$url,2)[0];$submitted=$url;
    }
    $text=sps_digest_manual_text($raw);
    $title=sps_digest_manual_text($post['manual_title'] ?? '',240);
    $kind='manual-text';
    if ($text==='') {
        if ($url==='') throw new InvalidArgumentException('Вставьте текст или адрес страницы.');
        $url=sps_digest_source_url($url);
        $response=($fetch ?? static fn($u)=>sps_digest_fetch_document($u,true))($url);
        $final=sps_digest_source_url($response['url'] ?? '');
        if (sps_digest_telegram_url($final)) throw new RuntimeException('Недопустимое перенаправление источника.');
        $extracted=sps_digest_manual_extract($response);
        $text=$extracted['text'];$title=$title ?: $extracted['title'];$url=explode('#',$final,2)[0];$kind='manual-web';
    }
    if ($text==='') throw new InvalidArgumentException('Не найден текст для проекта новости.');
    if ($title==='') $title=sps_digest_manual_text($text,120,true);
    $id=hash('sha256',$url!==''?$url:"manual-text\0".$text);
    $entry=['url'=>$url,'source'=>$url,'submitted_url'=>$submitted,'title'=>$title,'date'=>'','kind'=>$kind,
        'excerpt'=>sps_digest_manual_text($text,2400,true),'source_text'=>$text,'editor_confirmed'=>true];
    return sps_digest_change(static function (&$state) use($entry,$id) {
        $old=$state['items'][$id] ?? null;
        if (isset(sps_digest_receipts(null,[$id])[$id])||sps_digest_alias_receipt($entry,sps_digest_receipt_aliases(null,sps_digest_alias_hashes([$entry]))))
            throw new RuntimeException('Из этого источника уже опубликована новость.');
        if ($old && !sps_digest_ai_allowed($old,$state)) throw new RuntimeException('Источник имеет ограничения на обработку.');
        if ($old && !array_diff_assoc($entry,array_intersect_key($old,$entry))) {
            if(!empty($old['dismissed'])) {$state['items'][$id]['dismissed']=false;$state['items'][$id]['ai_generation']=bin2hex(random_bytes(16));$state['items'][$id]['edited']=time();}
            return $id;
        }
        $state['items'][$id]=$entry+['added'=>$old['added'] ?? time(),'dismissed'=>false,'review'=>null,'edited'=>time(),
            'ai_generation'=>bin2hex(random_bytes(16))];
        // Keep the old exact pointer until the shared journal cancels or
        // reconciles it. Replacing evidence does not erase an external attempt.
        if (isset($old['ai_attempts'])) $state['items'][$id]['ai_attempts']=$old['ai_attempts'];
        return $id;
    },null,[$id]);
}
