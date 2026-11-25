<?php
require_once __DIR__.'/private-storage.php';

// A token is random; only its SHA-256 is stored, never a password in a cookie.
function sps_user_session_path($token): ?string {
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    return sps_data_path('private/user-sessions/'.hash('sha256',$token).'.json');
}
function sps_user_session_issue(User $user): string {
    if (!$user->authorized || !System::validPath($user->login) || !is_string($user->password) ||
        $user->timeBan>time() || !$user->emailChecked) throw new RuntimeException('Вход не разрешен.');
    $dir=sps_private_area('user-sessions');
    $lock=fopen($dir.'/issue.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Сессии недоступны.');
    try {
    // Keep the number of active tokens bounded; expired records are removed on login.
    $count=0;
    foreach (glob($dir.'/*.json') ?: [] as $file) {
        if (is_link($file)) throw new RuntimeException('Недопустимый файл сессии.');
        $state=sps_storage_json_read($file);
        if (($state['expires'] ?? 0)<=time()) unlink($file);else ++$count;
    }
    if ($count>=10000) throw new RuntimeException('Хранилище сессий заполнено.');
    $token=bin2hex(random_bytes(32));$path=sps_user_session_path($token);
    sps_storage_json_write($path,['login'=>$user->login,'credential'=>hash('sha256',$user->password),'expires'=>time()+86400]);
    return $token;
    } finally {fclose($lock);}
}
function sps_user_session_user($token): User {
    try {
        $path=sps_user_session_path($token);
        if (!$path || !is_file($path)) return new User();
        $state=sps_storage_json_read($path);
        if (!is_int($state['expires'] ?? null) || $state['expires']<=time() || !System::validPath($state['login'] ?? null)) return new User();
        $account=User::getConfig($state['login']);
        if (!$account || !is_string($account->password ?? null) || !is_string($state['credential'] ?? null) ||
            !hash_equals($state['credential'],hash('sha256',$account->password))) return new User();
        return User::fromAuthenticatedRecord($state['login'],$account);
    } catch (Throwable $e) {return new User();}
}
function sps_user_session_revoke($token): void {
    $path=sps_user_session_path($token);
    if ($path && is_file($path) && !is_link($path)) unlink($path);
}
// For the future personal account login endpoint. The current site has no public login form.
function sps_user_login_with_password($login,$password): bool {
    if (!HTTPS || !System::validPath($login) || !is_string($password) || strlen($password)>4096) return false;
    require_once __DIR__.'/login-limit.php';
    $dir=sps_data_path('temp/user-login');
    if (sps_login_window($dir,IP,time())>0) return false;
    $user=new User($login,$password);
    if (!$user->authorized || !$user->emailChecked || $user->timeBan>time()) return false;
    $token=sps_user_session_issue($user);
    sps_login_window($dir,IP,time(),true);
    sps_user_session_revoke($_COOKIE['sps_user'] ?? null);
    setcookie('sps_user',$token,['expires'=>time()+86400,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    return true;
}
