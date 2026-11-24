<?php
const SPS_DEEPSEEK_URL = 'https://api.deepseek.com/chat/completions';
const SPS_DEEPSEEK_MODELS = ['deepseek-flash', 'deepseek-v4-pro'];

function sps_ai_settings_dir($forWrite = true) {
    $configured = getenv('SPS_AI_PRIVATE_DIR');
    $dir = $configured ?: dirname(DR).'/.sps-ai-'.substr(hash('sha256', DR), 0, 12);
    $parent = realpath(dirname($dir));
    if ($parent === false || !str_starts_with($dir, '/') || in_array(basename($dir), ['.', '..'], true) || is_link($dir)) {
        throw new RuntimeException('Укажите существующий родительский каталог для SPS_AI_PRIVATE_DIR.');
    }
    $dir = $parent.'/'.basename($dir);
    foreach ([DR, $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
        if ($root === '' || ($root = realpath($root)) === false) continue;
        if ($dir === $root || str_starts_with($dir.'/', rtrim($root,'/').'/')) {
            if (!$forWrite && !$configured) return null;
            throw new RuntimeException('Для ключа нужен закрытый каталог за пределами сайта. Укажите SPS_AI_PRIVATE_DIR в настройках PHP.');
        }
    }
    return $dir;
}
function sps_ai_saved() {
    $dir = sps_ai_settings_dir(false);
    $path = $dir === null ? null : $dir.'/connection.json';
    if ($path === null || !file_exists($path)) return ['model'=>SPS_DEEPSEEK_MODELS[0], 'key'=>'', 'enabled'=>true];
    if (is_link($path) || (fileperms(dirname($path)) & 0077) !== 0 || (fileperms($path) & 0077) !== 0) {
        throw new RuntimeException('Проверьте права доступа к закрытому каталогу (0700) и файлу подключения (0600).');
    }
    $record = json_decode((string)@file_get_contents($path), true);
    if (!is_array($record) || !in_array($record['model'] ?? '', SPS_DEEPSEEK_MODELS, true)
        || !is_string($record['key'] ?? null) || !is_bool($record['enabled'] ?? null)) {
        throw new RuntimeException('Не удалось прочитать настройки подключения ИИ.');
    }
    return $record;
}
function sps_ai_connection($saved = null) {
    $saved ??= sps_ai_saved();
    $url = getenv('SPS_NEWS_AI_URL') ?: SPS_DEEPSEEK_URL;
    $deepseek = in_array($url, [SPS_DEEPSEEK_URL,'https://api.deepseek.com/v1/chat/completions'], true);
    $model = getenv('SPS_NEWS_AI_MODEL') ?: ($deepseek ? $saved['model'] : '');
    $serverKey = getenv('SPS_NEWS_AI_KEY');
    $key = $serverKey ?: ($deepseek ? $saved['key'] : '');
    return ['url'=>$url, 'model'=>$model, 'key'=>$key, 'deepseek'=>$deepseek,
        'server_key'=>(bool)$serverKey, 'enabled'=>$saved['enabled'],
        'ready'=>$saved['enabled'] && $model !== '' && (!$deepseek || $key !== '')];
}
function sps_ai_save_settings($post) {
    $dir = sps_ai_settings_dir();
    if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) {
        throw new RuntimeException('PHP требуется право записи в закрытый каталог SPS_AI_PRIVATE_DIR.');
    }
    if ((fileperms($dir) & 0077) !== 0) throw new RuntimeException('Установите для закрытого каталога права 0700.');
    $lock = @fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Настройки сейчас недоступны для записи.');
    $tmp = null;
    try {
        $saved = sps_ai_saved();
        $c = sps_ai_connection($saved);
        if ($c['deepseek'] && !getenv('SPS_NEWS_AI_MODEL')) {
            $model = $post['model'] ?? '';
            if (!in_array($model,SPS_DEEPSEEK_MODELS,true)) throw new RuntimeException('Выберите модель DeepSeek.');
            $saved['model'] = $model;
        }
        $key = $post['api_key'] ?? '';
        if (!is_string($key)) throw new RuntimeException('Неверный формат ключа.');
        $key = trim($key);
        if ($key !== '' || isset($post['remove_key'])) {
            if (!$c['deepseek'] || $c['server_key']) throw new RuntimeException('Этим ключом управляет хостинг.');
            if ($key !== '' && (isset($post['remove_key']) || !preg_match('/^[!-~]{1,512}$/D',$key))) {
                throw new RuntimeException('Проверьте ключ и выбор действия.');
            }
            $saved['key'] = $key;
        }
        $saved['enabled'] = isset($post['enabled']);
        $tmp = tempnam($dir,'.settings-');
        $bytes = json_encode($saved,JSON_THROW_ON_ERROR);
        if (!$tmp || dirname($tmp)!==$dir || !chmod($tmp,0600) || file_put_contents($tmp,$bytes)!==strlen($bytes)
            || !rename($tmp,$dir.'/connection.json')) throw new RuntimeException('Не удалось сохранить настройки подключения.');
        $tmp = null;
    } finally {
        if ($tmp && is_file($tmp)) unlink($tmp);
        flock($lock,LOCK_UN); fclose($lock);
    }
}
