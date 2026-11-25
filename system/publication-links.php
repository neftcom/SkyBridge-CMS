<?php
// Normalize a stored HTTP(S) URL for rendering without changing its target,
// escaping it exactly once at the HTML boundary. Preserve existing %HH escapes.
function sps_publication_external_url($value): string {
    if (!is_string($value)) return '';
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($url==='' || !preg_match('//u',$url) || preg_match('~[\x00-\x1f\x7f\\\\<>"\x27]~',$url)) return '';
    $parts=parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''),['http','https'],true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || preg_match('/[^\x21-\x7e]/',$parts['host'])) return '';
    $url=preg_replace_callback('/[^\x21-\x7e]+/',static fn($m)=>rawurlencode($m[0]),$url);
    return filter_var($url,FILTER_VALIDATE_URL)?$url:'';
}
// The historic published domain is a deployment-owned alias, not HTTP_HOST.
function sps_publication_legacy_media_host(array $parts): bool {
    $scheme=strtolower($parts['scheme'] ?? '');
    return in_array($scheme,['http','https'],true)
        && in_array(strtolower($parts['host'] ?? ''),['sps-expert.com','www.sps-expert.com'],true)
        && ($parts['port'] ?? ($scheme==='https'?443:80))===($scheme==='https'?443:80)
        && !isset($parts['user']) && !isset($parts['pass'])
        && str_starts_with($parts['path'] ?? '','/files/');
}
// Only change href values in actual anchor tags, never the stored article or
// text, comments, scripts, data-href, or other attributes. The caller resolves
// local media using its existing alias and storage checks.
function sps_publication_render_media_links(string $html,callable $resolve): string {
    $tags=<<<'REGEX'
~<!--.*?-->|<(?:script|style|template|textarea)\b[^>]*>.*?</(?:script|style|template|textarea)\s*>|<(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attrs=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    return preg_replace_callback($tags,static function($tag) use($attrs,$resolve) {
        if (!preg_match('/^<a(?=\s|\/?>)/i',$tag[0])) return $tag[0];
        return preg_replace_callback($attrs,static function($field) use($resolve) {
            if (strtolower($field[1])!=='href') return $field[0];
            $raw=$field[2] ?? $field[3] ?? $field[4] ?? '';
            if ($raw==='') return $field[0];
            $url=$resolve($raw);
            return $url===null?$field[0]:' href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"';
        },$tag[0],-1,$count,PREG_UNMATCHED_AS_NULL) ?? $tag[0];
    },$html) ?? $html;
}
