<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/query-page.php';
require_once __DIR__.'/search-text.php';

// One transient ranking relation for regular results and evidence. No durable
// index, no ACL decisions, no original text, and no search result persisted
// in the site database. SQLite can spill sorting and pages to a private
// temporary file; the connection owns its entire lifetime.
final class CmsSearchRanking {
    private PDO $db;
    private PDOStatement $write;
    private array $counts=[];
    private bool $sealed=false;
    public function __construct() {
        $mask=umask(0077);
        try {
            $this->db=cms_db_connect('');
            $this->db->exec(<<<'SQL'
PRAGMA temp_store=FILE;
PRAGMA cache_size=-4096;
PRAGMA journal_mode=OFF;
CREATE TABLE ranked(
 job_id INTEGER NOT NULL,
 url TEXT COLLATE BINARY NOT NULL,
 score INTEGER NOT NULL,
 hits INTEGER NOT NULL,
 modified INTEGER NOT NULL,
 title_fold TEXT COLLATE BINARY NOT NULL,
 payload TEXT NOT NULL,
 PRIMARY KEY(job_id,url)
) STRICT, WITHOUT ROWID;
SQL);
            $this->db->beginTransaction();
            $this->write=$this->db->prepare(<<<'SQL'
INSERT INTO ranked(job_id,url,score,hits,modified,title_fold,payload) VALUES(?,?,?,?,?,?,?)
ON CONFLICT(job_id,url) DO UPDATE SET score=excluded.score,hits=excluded.hits,
 modified=excluded.modified,title_fold=excluded.title_fold,payload=excluded.payload
WHERE ranked.score<excluded.score
SQL);
        } finally {umask($mask);}
    }
    public function add(int $job,array $row): void {
        if ($this->sealed) throw new LogicException('Ranking already sealed.');
        $this->write->execute([$job,$row['url'],$row['score'],$row['hits']??0,$row['modified']??0,
            sps_search_fold($row['title']),json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    }
    private function seal(): void {
        if (!$this->sealed) {$this->write->closeCursor();$this->db->commit();$this->sealed=true;}
    }
    private function order(string $sort): string {
        return match($sort) {
            'relevance'=>'score DESC,url ASC',
            'newest'=>'(modified=0) ASC,modified DESC,score DESC,url ASC',
            'oldest'=>'(modified=0) ASC,modified ASC,score DESC,url ASC',
            'title'=>'title_fold ASC,score DESC,url ASC',
            'evidence'=>'score DESC,hits DESC,url ASC',
            default=>throw new InvalidArgumentException('Invalid ranking order.')
        };
    }
    private function rows(int $job,string $sort,?array $window=null): array {
        $this->seal();
        $sql='SELECT payload FROM ranked WHERE job_id=? ORDER BY '.$this->order($sort);
        $args=[$job];
        if ($window!==null) {$sql.=' LIMIT ? OFFSET ?';array_push($args,$window['size'],$window['offset']);}
        $rows=[];foreach(cms_query($this->db,$sql,$args) as $row) $rows[]=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
        return $rows;
    }
    public function all(int $job,string $sort): array {return $this->rows($job,$sort);}
    public function page(int $job,string $sort,int $number,int $size): array {
        $this->seal();
        $total=$this->counts[$job]??=(int)cms_query($this->db,'SELECT count(*) FROM ranked WHERE job_id=?',[$job])->fetchColumn();
        $w=cms_page_window($total,$number,$size);
        return ['items'=>$this->rows($job,$sort,$w),'total'=>$w['total'],'pages'=>$w['pages'],'number'=>$w['number']];
    }
}
