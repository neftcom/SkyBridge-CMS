<?php
// Validate changed editorial content, without rewriting source bytes or layout offsets.
// Trusted administrator configuration (analytics/map snippets) is a separate surface.
function sps_editor_html_validate($html): void {
    if (!is_string($html) || strlen($html)>4000000 || !preg_match('//u',$html) || str_contains($html,"\0")
        || preg_match('~<\?(?:php|=)?|<!DOCTYPE|<!ENTITY~i',$html))
        throw new RuntimeException('Некорректный редакционный HTML.');
    if (!class_exists('DOMDocument')) throw new RuntimeException('Для безопасного сохранения требуется PHP DOM.');
    $doc=new DOMDocument();
    $prev=libxml_use_internal_errors(true);
    try {$ok=$doc->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',LIBXML_NONET);}
    finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
    if (!$ok) throw new RuntimeException('Не удалось проверить HTML.');
    $tags=explode(' ','html head body meta p div span h1 h2 h3 h4 h5 h6 ul ol li b strong i em u s strike sub sup br blockquote pre code table caption tbody thead tfoot tr th td figure figcaption img a hr dl dt dd details summary abbr cite q small mark math mrow mi mn mo mtext mspace ms msub msup msubsup mfrac msqrt mroot mtable mtr mtd mover munder munderover mfenced menclose semantics');
    $attributes=explode(' ','id class title lang dir role colspan rowspan scope headers start value type align width height border cellpadding cellspacing alt href src target rel loading style open display mathvariant mathsize stretchy fence separator lspace rspace accent accentunder columnalign rowalign columnspacing rowspacing notation xmlns');
    foreach ($doc->getElementsByTagName('*') as $node) {
        $tag=strtolower($node->tagName);
        if (!in_array($tag,$tags,true) || ($tag==='meta' && ($node->getAttribute('charset')!=='UTF-8' || $node->attributes->length!==1)))
            throw new RuntimeException('Редакционный HTML содержит запрещенный элемент.');
        foreach ($node->attributes as $attribute) {
            $name=strtolower($attribute->name);$value=$attribute->value;
            if ($name==='data-competence') {
                if ($tag!=='li' || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$value) || $node->getElementsByTagName('li')->length)
                    throw new RuntimeException('Связь компетенции допустима только в отдельном пункте списка.');
                continue;
            }
            if (!in_array($name,$attributes,true) && !preg_match('/^aria-[a-z-]+$/D',$name) && !($tag==='meta' && $name==='charset'))
                throw new RuntimeException('Редакционный HTML содержит запрещенный атрибут.');
            if (in_array($name,['href','src'],true)) {
                $url=trim($value);$decoded=rawurldecode($url);
                if (preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$url) || preg_match('~[\x00-\x1f\x7f\\\\]~',$decoded) || str_starts_with($decoded,'//'))
                    throw new RuntimeException('Недопустимый адрес в тексте.');
                $valid=str_starts_with($url,'/') || ($name==='href' && (str_starts_with($url,'#') || preg_match('~^(?:mailto|tel):[^:\s]+$~iD',$url)));
                if (!$valid && preg_match('~^https?://~i',$url)) {
                    $parts=parse_url($url);$valid=is_array($parts) && !empty($parts['host']) && !isset($parts['user'],$parts['pass']) && !isset($parts['user']) && !isset($parts['pass']);
                }
                if (!$valid && $url!=='') throw new RuntimeException('Недопустимая схема ссылки.');
            }
            if ($name==='style' && preg_match('~url\s*\(|@|expression\s*\(|behavior\s*:|-moz-binding|\\\\|[<>]~i',$value))
                throw new RuntimeException('Недопустимый CSS в редакционном тексте.');
            if ($name==='target' && $value!=='_self' && $value!=='_blank') throw new RuntimeException('Недопустимое окно ссылки.');
        }
    }
    // Reject raw active markup even if the HTML parser discards a malformed fragment.
    if (preg_match('~<\s*/?\s*(?:script|iframe|object|embed|svg|foreignObject|form|input|textarea|button|base|link|style|template|noscript)\b~i',$html))
        throw new RuntimeException('Исполняемый код нельзя сохранять в тексте.');
}
