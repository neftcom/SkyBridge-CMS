<?php
require_once __DIR__.'/query-page.php';
require_once __DIR__.'/search-text.php';
require_once __DIR__.'/search-sort-runs.php';

// One transient ranking stream for regular results and evidence. Exact URL
// deduplication and pagination without a PDO driver or a second site store.
final class CmsSearchRanking {
    private CmsSearchSortRuns $input;
    private $canonical=null,$ordered=null;
    private array $jobs=[];
    private ?array $orderedKey=null;
    private int $sequence=0;
    private bool $sealed=false;
    public function __construct() {
        $this->input=new CmsSearchSortRuns(static fn($a,$b)=>($a[0]<=>$b[0])?:strcmp($a[3]['url'],$b[3]['url'])?:
            ((int)$b[3]['score']<=>(int)$a[3]['score'])?:($a[1]<=>$b[1]));
    }
    public function add(int $job,array $row,?string $foldedTitle=null): void {
        if($this->sealed) throw new LogicException('Ranking already sealed.');
        // Trusted callers may reuse the already folded title of this record.
        $this->input->add([$job,++$this->sequence,$foldedTitle??sps_search_fold($row['title']),$row]);
    }
    private function seal(): void {
        if($this->sealed) return;
        $this->sealed=true;$sorted=$this->input->finish();$this->canonical=CmsSearchSortRuns::temporary();
        $previous=null;
        try {
            while(($pair=CmsSearchSortRuns::read($sorted))!==null) {
                [$r,$line]=$pair;$job=$r[0];$key=[$job,$r[3]['url']];
                // Highest score wins; equal scores retain first arrival.
                if($previous===$key) continue;
                $previous=$key;
                if(!isset($this->jobs[$job])) $this->jobs[$job]=['offset'=>CmsSearchSortRuns::position($this->canonical),'count'=>0];
                CmsSearchSortRuns::write($this->canonical,$line);++$this->jobs[$job]['count'];
            }
        } finally {fclose($sorted);}
    }
    private static function comparator(string $sort): Closure {
        if(!in_array($sort,['relevance','newest','oldest','title','evidence'],true)) throw new InvalidArgumentException('Invalid ranking order.');
        return static function(array $a,array $b) use($sort): int {
            $left=$a[3];$right=$b[3];$score=(int)$right['score']<=>(int)$left['score'];
            $l=(int)($left['modified']??0);$r=(int)($right['modified']??0);
            $prefix=match($sort) {
                'newest'=>($l===0)<=>($r===0) ?: $r<=>$l,
                'oldest'=>($l===0)<=>($r===0) ?: $l<=>$r,
                'title'=>strcmp($a[2],$b[2]),
                'evidence'=>$score ?: ((int)($right['hits']??0)<=>(int)($left['hits']??0)),
                default=>0
            };
            return $prefix ?: $score ?: strcmp($left['url'],$right['url']);
        };
    }
    private function order(int $job,string $sort): void {
        $compare=self::comparator($sort);$key=[$job,$sort];
        if($this->orderedKey===$key) return;
        $this->seal();
        if(is_resource($this->ordered)) fclose($this->ordered);
        $this->ordered=null;$this->orderedKey=null;$runs=new CmsSearchSortRuns($compare);
        if(isset($this->jobs[$job])) {
            $j=$this->jobs[$job];CmsSearchSortRuns::seek($this->canonical,$j['offset']);
            for($i=0;$i<$j['count'];++$i) {
                $pair=CmsSearchSortRuns::read($this->canonical);
                if($pair===null||$pair[0][0]!==$job) throw new RuntimeException('Search ranking stream incomplete.');
                $runs->add($pair[0],$pair[1]);
            }
        }
        $this->ordered=$runs->finish();$this->orderedKey=$key;
    }
    private function rows(int $job,string $sort,?array $window=null): array {
        $this->order($job,$sort);CmsSearchSortRuns::seek($this->ordered);$rows=[];
        for($i=0;$i<($window['offset']??0);++$i)
            if(CmsSearchSortRuns::line($this->ordered)===null) throw new RuntimeException('Search ranking page incomplete.');
        $limit=$window['size']??PHP_INT_MAX;
        while(count($rows)<$limit&&($pair=CmsSearchSortRuns::read($this->ordered))!==null) $rows[]=$pair[0][3];
        return $rows;
    }
    public function all(int $job,string $sort): array {return $this->rows($job,$sort);}
    public function page(int $job,string $sort,int $number,int $size): array {
        $this->seal();$w=cms_page_window($this->jobs[$job]['count']??0,$number,$size);
        return ['items'=>$this->rows($job,$sort,$w),'total'=>$w['total'],'pages'=>$w['pages'],'number'=>$w['number']];
    }
    public function __destruct() {
        foreach([$this->canonical,$this->ordered] as $file) if(is_resource($file)) fclose($file);
    }
}
