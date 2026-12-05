<?php
// Trusted local maintenance command, never exposed as a web action.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/core/workspaces.php';
try {
    sps_storage_assert_layout();
    if (!cms_db_exists()) throw new RuntimeException('Initialize the site first.');
    $db=cms_db();
    if (count($argv)===2&&$argv[1]==='list') {
        $result=cms_transaction($db,static function(PDO $db): array {
            return [
                'projects'=>$db->query("SELECT group_id,title,revision,visibility FROM core_project_groups WHERE state='archived' AND owner_account_id IS NULL ORDER BY group_id")->fetchAll(),
                'workspaces'=>$db->query("SELECT w.workspace_id,w.revision,coalesce(sum(v.bytes),0) AS retained_bytes
                    FROM core_workspaces w LEFT JOIN core_workspace_versions v USING(workspace_id)
                    WHERE w.state='archived' GROUP BY w.workspace_id ORDER BY w.workspace_id")->fetchAll()
            ];
        });
    } elseif (count($argv)===6&&in_array($argv[1],['project','workspace'],true)&&$argv[5]==='--confirm-retained-acl') {
        $id=$argv[2];$revision=cms_input_integer($argv[3],1);$target=cms_input_integer($argv[4],1);
        $result=cms_transaction($db,static function(PDO $db) use($argv,$id,$revision,$target): array {
            $owner=cms_owner_id($db)??throw new DomainException('Site owner unavailable.');
            return $argv[1]==='project'?cms_project_recover_owner_inside($db,$owner,$id,$revision,$target):
                cms_workspace_recover_owner_inside($db,$owner,$id,$revision,$target);
        });
    } else throw new InvalidArgumentException('recover-ownership.php list | project|workspace ID REVISION ACCOUNT_ID --confirm-retained-acl');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
