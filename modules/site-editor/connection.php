<?php
const SPS_DEEPSEEK_URL = 'https://api.deepseek.com/chat/completions';
const SPS_DEEPSEEK_MODELS = ['deepseek-flash', 'deepseek-v4-pro'];

function sps_ai_settings_dir($forWrite = true) {
    require_once dirname(__DIR__,2).'/system/private-storage.php';
    return $forWrite?sps_private_area('ai'):sps_data_path('private/ai');
}
function sps_ai_saved() {
    $dir=sps_ai_settings_dir(false);$path=$dir.'/connection.json';
    if (!file_exists($path) && !is_link($path)) return ['model'=>SPS_DEEPSEEK_MODELS[0],'key'=>'','enabled'=>true];
    if (is_link($path) || (fileperms($dir)&0077)!==0 || (fileperms($path)&0077)!==0)
        throw new RuntimeException('Проверьте права доступа к закрытому каталогу (0700) и файлу подключения (0600).');
    $record=json_decode((string)@file_get_contents($path),true);
    if (!is_array($record) || !in_array($record['model'] ?? '',SPS_DEEPSEEK_MODELS,true)
        || !is_string($record['key'] ?? null) || !is_bool($record['enabled'] ?? null)
        || (isset($record['verified']) && (!is_string($record['verified']) || !preg_match('/^[a-f0-9]{64}$/D',$record['verified']))))
        throw new RuntimeException('Не удалось прочитать настройки подключения ИИ.');
    return $record;
}
function sps_ai_fingerprint(array $c): string {
    return hash('sha256',json_encode([$c['url'],$c['model'],$c['key']],JSON_THROW_ON_ERROR));
}
function sps_ai_connection($saved=null) {
    $saved ??=sps_ai_saved();
    $url=getenv('SPS_NEWS_AI_URL') ?: SPS_DEEPSEEK_URL;
    $deepseek=in_array($url,[SPS_DEEPSEEK_URL,'https://api.deepseek.com/v1/chat/completions'],true);
    $model=getenv('SPS_NEWS_AI_MODEL') ?: ($deepseek?$saved['model']:'');
    $serverKey=getenv('SPS_NEWS_AI_KEY');
    $key=$serverKey ?: ($deepseek?$saved['key']:'');
    $configured=$model!=='' && (!$deepseek || $key!=='');
    $c=['url'=>$url,'model'=>$model,'key'=>$key,'deepseek'=>$deepseek,'server_key'=>(bool)$serverKey,
        'enabled'=>$saved['enabled'],'configured'=>$configured,'ready'=>$saved['enabled'] && $configured];
    $c['verified']=$configured && hash_equals($saved['verified'] ?? '',sps_ai_fingerprint($c));
    return $c;
}
// One atomic writer for connection edits, enable/disable and verified state.
function sps_ai_write(callable $change): array {
    $dir=sps_ai_settings_dir();
    if ((fileperms($dir)&0077)!==0) throw new RuntimeException('Установите для закрытого каталога права 0700.');
    if (is_link($dir.'/write.lock')) throw new RuntimeException('Недопустимый файл блокировки.');
    $lock=@fopen($dir.'/write.lock','c');if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Настройки сейчас недоступны для записи.');
    $tmp=null;
    try {
        $saved=$change(sps_ai_saved());
        $tmp=tempnam($dir,'.settings-');$bytes=json_encode($saved,JSON_THROW_ON_ERROR);
        if (!$tmp || dirname($tmp)!==$dir || !chmod($tmp,0600) || file_put_contents($tmp,$bytes)!==strlen($bytes)
            || !rename($tmp,$dir.'/connection.json')) throw new RuntimeException('Не удалось сохранить настройки подключения.');
        $tmp=null;return sps_ai_connection($saved);
    } finally {
        if ($tmp && is_file($tmp)) unlink($tmp);
        flock($lock,LOCK_UN);fclose($lock);
    }
}
function sps_ai_save_settings($post,?callable $verify=null) {
    return sps_ai_write(static function($saved) use($post,$verify) {
        $c=sps_ai_connection($saved);
        if ($c['deepseek'] && !getenv('SPS_NEWS_AI_MODEL')) {
            $model=$post['model'] ?? '';
            if (!in_array($model,SPS_DEEPSEEK_MODELS,true)) throw new RuntimeException('Выберите модель DeepSeek.');
            $saved['model']=$model;
        }
        $key=$post['api_key'] ?? '';
        if (!is_string($key)) throw new RuntimeException('Неверный формат ключа.');
        $key=trim($key);
        if ($key!=='' || isset($post['remove_key'])) {
            if (!$c['deepseek'] || $c['server_key']) throw new RuntimeException('Этим ключом управляет хостинг.');
            if ($key!=='' && (isset($post['remove_key']) || !preg_match('/^[!-~]{1,512}$/D',$key)))
                throw new RuntimeException('Проверьте ключ и выбор действия.');
            $saved['key']=$key;
        }
        $saved['enabled']=isset($post['enabled']);
        $candidate=sps_ai_connection($saved);
        if (!$candidate['verified']) unset($saved['verified']);
        // A failed provider check leaves the previous working key untouched.
        if ($verify!==null) {
            if (!$candidate['configured']) throw new RuntimeException('Сначала укажите модель и ключ.');
            $verify($candidate);
            $saved['verified']=sps_ai_fingerprint($candidate);
        }
        return $saved;
    });
}
function sps_ai_verify_saved(callable $verify) {
    return sps_ai_write(static function($saved) use($verify) {
        $c=sps_ai_connection($saved);
        if (!$c['configured']) throw new RuntimeException('Сначала сохраните модель и ключ.');
        $verify($c);$saved['verified']=sps_ai_fingerprint($c);return $saved;
    });
}
function sps_ai_toggle(bool $enabled) {
    return sps_ai_write(static function($saved) use($enabled) {
        if ($enabled && !sps_ai_connection($saved)['configured']) throw new RuntimeException('Сначала подключите ИИ.');
        $saved['enabled']=$enabled;return $saved;
    });
}
function sps_ai_remove_local_key() {
    return sps_ai_write(static function($saved) {
        $c=sps_ai_connection($saved);
        if (!$c['deepseek'] || $c['server_key']) throw new RuntimeException('Этим ключом управляет хостинг.');
        $saved['key']='';$saved['enabled']=false;unset($saved['verified']);return $saved;
    });
}

function sps_ai_replace_key(string $key,callable $verify) {
    $key=trim($key);
    if (!preg_match('/^[!-~]{1,512}$/D',$key)) throw new RuntimeException('Проверьте формат нового ключа.');
    return sps_ai_write(static function($saved) use($key,$verify) {
        $c=sps_ai_connection($saved);
        if (!$c['configured'] || !$c['deepseek'] || $c['server_key']) throw new RuntimeException('Ключом этого подключения управляет хостинг или подключение отсутствует.');
        $saved['key']=$key;
        $candidate=sps_ai_connection($saved);
        $verify($candidate);$saved['verified']=sps_ai_fingerprint($candidate);
        return $saved;
    });
}
