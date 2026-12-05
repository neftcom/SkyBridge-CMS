<?php
require_once __DIR__.'/media-records.php';

function cms_backup_media_tables(): array {
    return ['core_workspaces','core_workspace_nodes','core_workspace_versions','core_file_payloads','core_file_payload_chunks'];
}
// Validate the selected file closure before touching a recovery target.
// Only the reserved media partition is exportable; byte hashes are not ACLs.
// Metadata is bounded by the number of records; byte blocks are streamed.
final class CmsBackupMediaVerifier {
    private array $nodes=[],$payloads=[],$verified=[],$versions=[],$used=[],$controlled=[];
    private bool $root=false;
    private ?string $hash=null;
    private ?CmsFileSequence $sequence=null;
    private function finishPayload(): void {
        if ($this->sequence!==null) {$this->sequence->finish();$this->verified[$this->hash]=true;$this->sequence=null;$this->hash=null;}
    }
    public function row(string $table,array $r): void {
        if (in_array($table,['core_workspaces','core_workspace_nodes','core_workspace_versions'],true)&&($r['workspace_id']??null)!==CMS_MEDIA_WORKSPACE)
            throw new RuntimeException('Private workspace in selection.');
        if ($table==='core_workspaces') {
            if ($this->root||($r['state']??null)!=='media'||!array_key_exists('owner_account_id',$r)||$r['owner_account_id']!==null) throw new RuntimeException('Invalid media workspace.');
            $this->root=true;
        } elseif ($table==='core_workspace_nodes') {
            $id=cms_file_id128($r['node_id']??null);
            if (!$this->root||isset($this->nodes[$id])||($r['parent_id']!==null&&(!isset($this->nodes[$r['parent_id']])||$this->nodes[$r['parent_id']]['kind']!=='folder')))
                throw new RuntimeException('Invalid media node ancestry or order.');
            cms_file_tree_node_check($r);cms_media_record_name($r['name'],$r['kind']);
            if (($r['kind']==='file'&&(!is_int($r['head_version'])||$r['head_version']<1))||($r['kind']==='folder'&&$r['head_version']!==null)) throw new RuntimeException('Invalid media head.');
            $this->nodes[$id]=$r;
            $this->controlled[$id]=$r['parent_id']===null?cms_media_record_controlled_root($r['name']):$this->controlled[$r['parent_id']];
        } elseif ($table==='core_file_payloads') {
            $sha=$r['sha256']??null;$bytes=$r['bytes']??null;
            if (!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!is_int($bytes)||$bytes<0||isset($this->payloads[$sha])) throw new RuntimeException('Invalid media payload.');
            $this->payloads[$sha]=$bytes;
        } elseif ($table==='core_file_payload_chunks') {
            $sha=$r['sha256']??null;
            if (!is_string($sha)||!isset($this->payloads[$sha])||!is_int($r['ordinal']??null)||!is_array($r['data']??null)||!isset($r['data']['base64'])) throw new RuntimeException('Invalid media chunk.');
            if ($sha!==$this->hash) {
                $this->finishPayload();if(isset($this->verified[$sha])) throw new RuntimeException('Repeated media payload blocks.');
                $this->hash=$sha;$this->sequence=new CmsFileSequence($this->payloads[$sha],$sha);
            }
            $this->sequence->add($r['ordinal'],base64_decode($r['data']['base64'],true));
        } elseif ($table==='core_workspace_versions') {
            $node=$this->nodes[$r['node_id']??'']??null;$sha=$r['sha256']??'';$v=$r['version']??null;
            if (!$node||$node['kind']!=='file'||!is_int($v)||$v<1||$v>$node['head_version']||isset($this->versions[$node['node_id']][$v])||
                !isset($this->payloads[$sha])||$this->payloads[$sha]!==($r['bytes']??null)||
                ($r['mime']??null)!==cms_media_record_extensions()[strtolower(pathinfo($node['name'],PATHINFO_EXTENSION))])
                throw new RuntimeException('Invalid selected media version.');
            $this->versions[$node['node_id']][$v]=true;$this->used[$sha]=true;
        }
    }
    public function finish(array $claims): array {
        if ($this->root!==($this->nodes!==[])) throw new RuntimeException('Unexpected media workspace without nodes.');
        $this->finishPayload();
        foreach($this->payloads as $sha=>$bytes) {
            if (!isset($this->used[$sha])) throw new RuntimeException('Unreferenced selected payload.');
            if (!isset($this->verified[$sha])) {(new CmsFileSequence($bytes,$sha))->finish();}
        }
        $out=[];
        foreach($this->nodes as $id=>$row) if ($row['kind']==='file') {
            if (count($this->versions[$id]??[])!==$row['head_version']) throw new RuntimeException('Incomplete selected file history.');
            $url=cms_media_url(cms_media_record_address($row));
            if ($this->controlled[$id]&&!isset($claims[$url])) throw new RuntimeException('Missing controlled media claim.');
            $out[$url]=true;
        }
        return $out;
    }
}
