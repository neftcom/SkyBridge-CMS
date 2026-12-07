<?php
// SPDX-License-Identifier: MIT
// Core-owned transactional title projection. Installed repairs enter only
// through the closed, checkpoint-bound one-shot scheduler operation.
require_once dirname(__DIR__).'/core/db.php';
require_once dirname(__DIR__).'/core/content-search.php';
require_once __DIR__.'/postgresql/roles.php';
require_once __DIR__.'/title-index-file-fixture.php';
require_once __DIR__.'/title-index-writer.php';

final class CmsTitleIndexCandidate {
    use CmsTitleIndexFileFixture,CmsTitleIndexWriter;
    private const MAX_BYTES=65536;
    private const MAX_GRAMS=32768;
    private function __construct(private readonly PDO $db) {}
    public function __serialize(): array {throw new LogicException('Index candidate is not serializable.');}
    public function __unserialize(array $data): void {throw new LogicException('Index candidate is not serializable.');}
    public static function openFixtureInside(PDO $db): self {
        if(PHP_SAPI!=='cli'||!$db->inTransaction()) throw new DomainException('Private index fixture transaction required.');
        $adapter=CmsDatabaseConnections::adapter($db);
        if($adapter instanceof CmsSqliteAdapter) {
            $main=false;
            foreach($db->query('PRAGMA database_list') as $row) {
                if($row['name']==='main'&&!$main&&in_array($row['file'],['',null],true)) {$main=true;continue;}
                if($row['name']==='temp'&&in_array($row['file'],['',null],true)) continue;
                throw new DomainException('Only a private in-memory SQLite fixture is admitted.');
            }
            if(!$main||(int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1||
                $db->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->fetchColumn()!==false)
                throw new DomainException('Protected SQLite fixture required.');
            cms_core_verify_schema($db,CMS_DB_SCHEMA);
        } elseif($adapter instanceof CmsPostgresqlAdapter) {
            cms_pg_fixture_owner_inside($db);
            $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        } else throw new DomainException('Unknown fixture backend.');
        return new self($db);
    }
    // Open only an independently verified private integrated composition.
    public static function openPortableFixtureInside(PDO $db,CmsPortableDataPlan $plan,?array $reference): self {
        if(PHP_SAPI!=='cli'||($plan->tables['core_title_index_state']['mode']??null)!=='rebuildable') throw new DomainException('Private current index plan required.');
        if($reference===null) $plan->verifySqliteInside($db);
        else {
            require_once __DIR__.'/postgresql/recovery.php';
            cms_pg_fixture_exclusive_inside($db);
            $plan->verifyPostgresqlInside($db,$reference);
            $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        }
        return new self($db);
    }
    // Installed SQLite audit has no mutation handle and never exposes a
    // continuation identity. The caller owns a consistent read snapshot.
    public static function auditInstalledInside(PDO $db): array {
        if(!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||!$db->inTransaction())
            throw new DomainException('Current SQLite audit transaction required.');
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        return (new self($db))->auditPageInside()['counts'];
    }
    // The scheduler needs a private continuation; only trusted CLI
    // kernel code may request it. This never returns a mutation handle.
    public static function auditScheduledInside(PDO $db,?string $after,int $limit): array {
        if(PHP_SAPI!=='cli'||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||!$db->inTransaction())
            throw new DomainException('Current SQLite CLI audit transaction required.');
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        return (new self($db))->auditPageInside($after,$limit);
    }
    // No reusable installed mutation handle or external callback.
    public static function repairScheduledInside(PDO $db,?string $after,int $limit): array {
        if(realpath(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'')!==dirname(__DIR__).'/core/scheduler-title-repair-worker.php'||
            PHP_SAPI!=='cli'||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||!$db->inTransaction()||
            $limit!==CMS_TITLE_REPAIR_PAGE)
            throw new DomainException('Reviewed title repair worker transaction required.');
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        return (new self($db))->repairPageInside($after,$limit);
    }
    private function transaction(): void {
        if(!$this->db->inTransaction()) throw new LogicException('Index candidate transaction required.');
    }
    private static function id($id): string {
        if(!is_string($id)||!preg_match('/^c-[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid title index identity.');
        return $id;
    }
    private static function mark(): string {
        return 'title-2:'.cms_search_index_revision();
    }
    // Compute canonical gram sets from authoritative source bytes. Never
    // persist a folded document or an authorization decision. An excessive
    // source remains unindexed and will still be searched exactly.
    private function expected(string $id): ?array {
        $this->transaction();self::id($id);
        $title=cms_query($this->db,'SELECT title FROM core_content_entries WHERE entry_id=?',[$id])->fetchColumn();
        if($title===false) return null;
        $set=[];$bytes=0;
        $add=static function(string $value)use(&$set,&$bytes): bool {
            $bytes+=strlen($value);
            if($bytes>self::MAX_BYTES) return false;
            foreach(cms_search_index_grams($value) as $gram) $set[$gram]=true;
            return count($set)<=self::MAX_GRAMS;
        };
        if(!$add($id)||!$add($title)) return null;
        $q=cms_query($this->db,'SELECT title FROM core_content_translations WHERE entry_id=? ORDER BY locale',[$id]);
        try {
            foreach($q as $r) if(!$add($r['title'])) return null;
        } finally {$q->closeCursor();}
        return array_keys($set);
    }
    // Bounded work in the existing writer transaction. The state row and
    // postings are published together; stale or missing state is not trusted.
    public function refreshInside(array $ids): array {
        $this->transaction();
        if(!array_is_list($ids)||count($ids)>128) throw new InvalidArgumentException('Invalid index batch.');
        $ids=array_values(array_unique(array_map([self::class,'id'],$ids)));
        cms_database_reserve_writer($this->db,'material');
        return $this->refreshReservedInside($ids);
    }
    private function postingSetMatches(string $id,array $want): bool {
        $expected=array_fill_keys($want,true);
        $q=cms_query($this->db,'SELECT gram FROM core_title_index_postings WHERE entry_id=?',[$id]);
        try {
            foreach($q as $r) {
                if(!isset($expected[$r['gram']])) return false;
                unset($expected[$r['gram']]);
            }
        } finally {$q->closeCursor();}
        return !$expected;
    }
    // A missing projection is safe for exact search but is not a completed
    // rebuild. Oversized titles intentionally remain on the fallback path.
    private function statusInside(string $id): string {
        $this->transaction();$want=$this->expected(self::id($id));
        $state=cms_query($this->db,'SELECT mark,gram_count FROM core_title_index_state WHERE entry_id=?',[$id])->fetch();
        if($state===false) return $want===null?'fallback':'missing';
        if($state['mark']!==self::mark()) return 'stale';
        if($want===null||(int)$state['gram_count']!==count($want)||!$this->postingSetMatches($id,$want)) return 'mismatch';
        return 'current';
    }
    public function verifyInside(string $id): bool {
        return in_array($this->statusInside($id),['current','fallback'],true);
    }
    // A cursor is a continuation, never an assertion that earlier pages
    // are still current. Each page has an independent bounded snapshot.
    private function pageIds(?string $after,int $limit): array {
        $this->transaction();
        if($after!==null) self::id($after);
        if($limit<1||$limit>128) throw new InvalidArgumentException('Invalid title index page limit.');
        $sql='SELECT entry_id FROM core_content_entries'.($after===null?'':' WHERE entry_id>?').' ORDER BY entry_id LIMIT ?';
        $ids=cms_query($this->db,$sql,$after===null?[$limit+1]:[$after,$limit+1])->fetchAll(PDO::FETCH_COLUMN);
        $more=count($ids)>$limit;
        if($more) array_pop($ids);
        return [$ids,$more];
    }
    private function auditIds(array $ids,bool $more): array {
        $counts=['suite'=>1,'checked'=>count($ids),'current'=>0,'missing'=>0,'stale'=>0,'mismatch'=>0,'fallback'=>0,'more'=>$more];
        foreach($ids as $id) ++$counts[$this->statusInside($id)];
        return ['counts'=>$counts,'next_after'=>$more?$ids[count($ids)-1]:null];
    }
    public function auditPageInside(?string $after=null,int $limit=64): array {
        [$ids,$more]=$this->pageIds($after,$limit);
        return $this->auditIds($ids,$more);
    }
    public function rebuildPageInside(?string $after=null,int $limit=64): array {
        $this->transaction();
        cms_database_reserve_writer($this->db,'material');
        [$ids,$more]=$this->pageIds($after,$limit);
        $this->refreshReservedInside($ids);
        $report=$this->auditIds($ids,$more);
        $n=$report['counts'];
        if($n['missing']||$n['stale']||$n['mismatch']) throw new RuntimeException('Title index rebuild page did not verify.');
        return $report;
    }
    // Repair only missing, stale or mismatched projections. A continuation
    // describes the last scanned identity, not a durable global-health claim.
    public function repairPageInside(?string $after=null,int $limit=64): array {
        $this->transaction();
        cms_database_reserve_writer($this->db,'material');
        [$ids,$more]=$this->pageIds($after,$limit);
        $before=['suite'=>1,'checked'=>count($ids),'current'=>0,'missing'=>0,'stale'=>0,'mismatch'=>0,'fallback'=>0,'more'=>$more];
        $dirty=[];
        foreach($ids as $id) {
            $state=$this->statusInside($id);++$before[$state];
            if(in_array($state,['missing','stale','mismatch'],true)) $dirty[]=$id;
        }
        if($dirty) $this->refreshReservedInside($dirty);
        $report=$this->auditIds($ids,$more);$n=$report['counts'];
        if($n['missing']||$n['stale']||$n['mismatch']) throw new RuntimeException('Title index repair page did not verify.');
        return $report+['before'=>$before,'repaired'=>count($dirty)];
    }
    // One closed worker operation with its own transaction boundary. Only
    // the verified private composition is admitted. No HTTP, scheduler
    // registration, or AI repair permission follows from this interface.
    public static function portableMaintenancePage(PDO $db,CmsPortableDataPlan $plan,?array $reference,
        string $mode,?string $after=null,int $limit=64): array {
        if(!in_array($mode,['audit','repair'],true)||$limit<1||$limit>128)
            throw new InvalidArgumentException('Invalid title maintenance page.');
        if($after!==null) self::id($after);
        return cms_transaction($db,static function(PDO $db)use($plan,$reference,$mode,$after,$limit): array {
            $index=self::openPortableFixtureInside($db,$plan,$reference);
            $result=$mode==='audit'?$index->auditPageInside($after,$limit):$index->repairPageInside($after,$limit);
            require_once dirname(__DIR__).'/core/diagnostics/database-policy.php';
            $counts=cms_diag_title_index_counts($result['counts']);
            $before=cms_diag_title_index_counts($result['before']??$result['counts']);
            if($counts===null||$before===null) throw new RuntimeException('Invalid title index evidence.');
            return ['public'=>['mode'=>$mode,'counts'=>$counts,'before'=>$before,'repaired'=>$result['repaired']??0],
                'private_next_after'=>$result['next_after']];
        },$mode==='repair');
    }
    // For trusted existing title scopes (e alias, WHERE predicate). Narrow
    // only complete, current entries; every unindexed entry remains eligible.
    // A subset of necessary grams is sufficient and bounds SQL parameters.
    public function filter(string $query): array {
        $this->transaction();
        $grams=array_slice(cms_search_title_candidate_grams($query),0,64);
        if(!$grams) return ['',[]];
        $in=implode(',',array_fill(0,count($grams),'?'));
        return [" AND (NOT EXISTS(SELECT 1 FROM core_title_index_state tsi WHERE tsi.entry_id=e.entry_id AND tsi.mark=?)
            OR e.entry_id IN (SELECT tsp.entry_id FROM core_title_index_postings tsp
                WHERE tsp.gram IN ($in) GROUP BY tsp.entry_id HAVING count(*)=?))",
            [self::mark(),...$grams,count($grams)]];
    }
    public function page(string $query,string $select,string $from,array $args,string $order,int $number,int $size): array {
        $this->transaction();
        [$condition,$extra]=$this->filter($query);
        // Final matching, sorting and pagination are still the existing core
        // implementation; never treat a gram hit as an exact match or a grant.
        return cms_content_title_page($this->db,$query,$select,$from.$condition,[...$args,...$extra],$order,$number,$size);
    }
}
