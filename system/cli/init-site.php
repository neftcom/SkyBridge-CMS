<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/install-site.php';
if(in_array($argv[1]??null,['--postgresql-schema','--postgresql-site'],true)) {
    try {
        require dirname(__DIR__).'/database/postgresql/install-cli.php';
        $receipt=sps_install_pg_schema(array_slice($argv,2),$argv[1]==='--postgresql-site');
        echo json_encode($receipt,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
    } catch(Throwable $e) {
        fwrite(STDERR,$e instanceof PDOException?'PostgreSQL installation query failed.'.PHP_EOL:$e->getMessage().PHP_EOL);
        exit(1);
    }
    exit;
}
if ($argc!==4&&$argc!==5) {
    fwrite(STDERR,"Usage: php system/cli/init-site.php TITLE EMAIL HTTPS_ORIGIN [--theme=ID|setup.json]\nPassword via stdin. Default: manual base-minimal, no optional components.\n");exit(2);
}
try {
    $password=rtrim((string)fgets(STDIN),"\r\n");
    $sections=null;$choice=['mode'=>'manual'];
    if($argc===5) {
        if(str_starts_with($argv[4],'--theme=')) $choice=['mode'=>'theme','theme'=>substr($argv[4],8)];
        else {
            $input=json_decode(file_get_contents($argv[4]),true,64,JSON_THROW_ON_ERROR);
            if(!is_array($input)||array_diff(array_keys($input),['choice','sections'])||!is_array($input['choice']??null)||
                (isset($input['sections'])&&!is_array($input['sections']))) throw new InvalidArgumentException('Invalid installation plan.');
            $choice=$input['choice'];$sections=$input['sections']??null;
        }
    }
    sps_install_site(DR,$argv[1],$argv[2],$argv[3],$password,$sections,$choice);
    unset($password);echo "Installation configured. Open /vid/ over HTTPS.\n";
} catch(Throwable $e) {
    unset($password);fwrite(STDERR,($e instanceof InvalidArgumentException||$e instanceof DomainException||$e instanceof RuntimeException?$e->getMessage():'Initial setup failed.')."\n");exit(1);
}
