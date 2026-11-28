<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/install-site.php';
if ($argc!==4&&$argc!==5) {
    fwrite(STDERR,"Использование: php system/cli/init-site.php \"Название\" admin@example.test https://example.test [sections.json]\nПароль передается через stdin, не в аргументах команды.\n");exit(2);
}
try {
    $password=rtrim((string)fgets(STDIN),"\r\n");
    $sections=null;
    if ($argc===5) {
        $sections=json_decode(file_get_contents($argv[4]),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($sections)) throw new InvalidArgumentException('Invalid section plan.');
    }
    sps_install_site(DR,$argv[1],$argv[2],$argv[3],$password,$sections);
    unset($password);
    echo "Установка настроена. Откройте /vid/ по HTTPS.\n";
} catch (Throwable $e) {
    unset($password);
    fwrite(STDERR,($e instanceof InvalidArgumentException||$e instanceof RuntimeException?$e->getMessage():'Ошибка начальной настройки.')."\n");exit(1);
}
