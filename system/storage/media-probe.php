<?php
require_once __DIR__.'/media-location.php';

// Request-local content inspection, never authorization or persistent trust.
// Callers resolve every logical address and enforce its ACL before probing.
// Identical payloads may share a verified MIME receipt in one read snapshot.
final class CmsMediaMimeProbe {
    private array $receipts=[];
    public function __construct(private PDO $db,private string $site) {
        if (!$db->inTransaction()) throw new LogicException('Media probe requires a snapshot.');
    }
    public function mime(array $row): ?string {
        if (!$this->db->inTransaction()) throw new LogicException('Media probe snapshot ended.');
        $hash=$row['sha256']??null;$bytes=$row['bytes']??null;
        if (!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_int($bytes)||$bytes<0||
            ($row['workspace_id']??null)!==CMS_MEDIA_WORKSPACE||($row['kind']??null)!=='file'||
            (int)($row['head_version']??0)<1)
            throw new InvalidArgumentException('Invalid current media receipt.');
        $key=$hash.':'.$bytes;
        if (!array_key_exists($key,$this->receipts)) {
            // Preserve full payload/hash verification and fileinfo's real
            // file inspection, including formats needing access beyond a
            // fixed prefix. Release the private projection immediately.
            $this->receipts[$key]=cms_media_with_projection($this->db,$row,$this->site,static function(string $path): ?string {
                $before=cms_file_regular_stat($path);
                if ($before===null) throw new RuntimeException('Media projection unavailable.');
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
                $after=cms_file_regular_stat($path);
                if ($after===null||cms_file_stat_identity($before)!==cms_file_stat_identity($after))
                    throw new RuntimeException('Media projection changed.');
                return is_string($mime)?$mime:null;
            });
        }
        return $this->receipts[$key];
    }
}
