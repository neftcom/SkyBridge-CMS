<?php
require_once dirname(__DIR__,2).'/system/record-fields.php';
function sps_event_field_names(): array {
    return ['name_event','link_img','imagetype','length','link_file','link_source','data_for_rss','time_for_rss',
        'data_event','last_edit_date','title_event','keywords_event','description_event'];
}
function sps_event_record_decode(string $bytes): array {
    return array_replace(array_fill_keys(sps_event_field_names(),''),sps_fields_decode($bytes,sps_event_field_names()));
}
function sps_event_fields($file): array {
    return array_replace(array_fill_keys(sps_event_field_names(),''),sps_fields($file,sps_event_field_names()));
}
// The legacy .dat format is read as literal data, never included as PHP.
function sps_event_record_encode(array $fields): string {
    $record="<?php\n";
    foreach (sps_event_field_names() as $key) {
        $value=$fields[$key] ?? '';
        if (!is_string($value) || !preg_match('//u',$value) || preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new InvalidArgumentException('Недопустимое поле события.');
        $record.='$'.$key.'="'.strtr($value,['\\'=>'\\\\','"'=>'\\"','$'=>'\\$'])."\";\n";
    }
    return $record.'?>';
}
function sps_event_history_split(string $record): array {
    if (!preg_match('/\A<\?php[ \t]*\r?\n/D',$record)) throw new RuntimeException('Неизвестный формат параметров события.');
    $pattern='~\A(<\?php[ \t]*\r?\n)// SPS event history: ([a-f0-9]{32})\r?\n~';
    $lineage=null;
    if (preg_match($pattern,$record,$match)) {
        $lineage=$match[2];$record=$match[1].substr($record,strlen($match[0]));
    }
    if (preg_match('~^// SPS event history:~m',$record)) throw new RuntimeException('Повреждена связь события с историей.');
    return [$record,$lineage];
}
function sps_event_history_attach(string $record,string $lineage): string {
    [$record,$reserved]=sps_event_history_split($record);
    if ($reserved!==null || !preg_match('/^[a-f0-9]{32}$/D',$lineage)) throw new RuntimeException('Некорректная связь с историей.');
    return preg_replace_callback('/\A<\?php[ \t]*(\r?\n)/D',static fn($m)=>$m[0].'// SPS event history: '.$lineage.$m[1],$record,1);
}
function sps_event_record_stamp(string $record,int $now): string {
    $pattern='~^\h*\$last_edit_date\h*=\h*["\x27][0-9]*["\x27]\h*;\h*(?=\r?$)~m';
    $line='$last_edit_date="'.$now.'";';
    if (preg_match($pattern,$record)) return preg_replace_callback($pattern,static fn()=>$line,$record,1);
    // Legacy metadata without a timestamp: insert before the other assignments.
    return preg_replace_callback('/\A<\?php[ \t]*(\r?\n)/D',static fn($m)=>$m[0].$line.$m[1],$record,1);
}
function sps_event_record_comparable(string $record): string {
    return str_replace("\r\n","\n",sps_event_record_stamp($record,0));
}
