<?php
// Stable, actionable diagnostics without leaking response bodies or headers.
function sps_digest_fetch_failure(int $http,int $curl,bool $oversize=false): string {
    if ($oversize) return 'Ответ источника превысил допустимый размер.';
    if ($http===403) return 'Источник запретил доступ (HTTP 403). Проверьте разрешенный способ получения материалов.';
    if ($http===429) return 'Источник ограничил частоту запросов (HTTP 429). Повторите позже.';
    if ($http>=500) return 'Сервер источника временно недоступен (HTTP '.$http.').';
    if ($http>=400) return 'Источник вернул HTTP '.$http.'.';
    if ($curl!==0) return match($curl) {
        5,6=>'Ошибка разрешения доменного имени (cURL '.$curl.').',
        7=>'Не удалось установить соединение с источником (cURL 7).',
        28=>'Истекло время ожидания ответа источника (cURL 28).',
        35,51,60,77,83,90,91=>'Ошибка защищенного соединения или проверки TLS (cURL '.$curl.').',
        52,55,56=>'Источник прервал соединение (cURL '.$curl.').',
        default=>'Сбой получения источника (cURL '.$curl.', HTTP '.$http.').'
    };
    return 'Не получен успешный ответ источника (HTTP '.$http.').';
}
