<?php
// SPDX-License-Identifier: MIT
// Internal component of the single portable data fixture.
trait CmsPortableDataValues {
    private static function json(mixed $v): string {
        return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    private static function digest(mixed $v): string {return hash('sha256',self::json($v));}
    private static function relation(string $engine,string $table): string {
        return ($engine==='sqlite'?'main.':'cms_site.').cms_pg_identifier($table);
    }
    private static function integer(mixed $v): int {
        if(is_int($v)) return $v;
        if(!is_string($v)||!preg_match('/^(?:0|-?[1-9][0-9]*)$/D',$v)||(string)(int)$v!==$v)
            throw new DomainException('Noncanonical or out-of-range portable integer.');
        return (int)$v;
    }
    private static function cell(mixed $v,string $kind,bool $wire): mixed {
        if($v===null) return null;
        if($kind==='integer') {
            if($wire&&!is_string($v)) throw new DomainException('Portable integers are decimal strings.');
            $i=self::integer($v);return $wire?$i:(string)$i;
        }
        if($kind==='history-version'&&!$wire&&is_int($v)) $v=(string)$v;
        if(!is_string($v)) throw new DomainException('Invalid portable scalar.');
        if($kind==='bytes') {
            if(strlen($v)%2!==0||($v!==''&&!ctype_xdigit($v))||strtolower($v)!==$v)
                throw new DomainException('Noncanonical binary bytes.');
        } elseif(!in_array($kind,['text','history-version'],true)||!preg_match('//u',$v)||str_contains($v,"\0")) {
            throw new DomainException('Nonportable text bytes.');
        }
        return $v;
    }
    private static function historyVersion(string $kind,mixed $v,string $engine): string {
        if(in_array($kind,['material','translation'],true)) {
            if(($engine==='sqlite'&&!is_int($v))||($engine==='wire'&&!is_string($v))||self::integer($v)<1)
                throw new DomainException('Invalid numeric history identity.');
            return (string)self::integer($v);
        }
        $pattern=match($kind) {
            'page'=>'/^[0-9]{8}-[0-9]{6}-[0-9]{6}-[a-f0-9]{8}$/D',
            'template'=>'/^[a-f0-9]{64}$/D',
            default=>throw new DomainException('Unknown history identity kind.')
        };
        if(!is_string($v)||!preg_match($pattern,$v)) throw new DomainException('Invalid textual history identity.');
        return $v;
    }
    private function guard(PDO $db,?array $reference): string {
        if(PHP_SAPI!=='cli'||!$db->inTransaction()) throw new LogicException('Fixture transaction required.');
        if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
            cms_pg_fixture_exclusive_inside($db);
            if($reference===null) throw new DomainException('Independent PostgreSQL receipt required.');
            $this->plan->verifyPostgresqlInside($db,$reference);
            $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
            return 'postgresql';
        }
        $this->plan->verifySqliteInside($db);
        return 'sqlite';
    }
    // The complete candidate refuses unsettled worker state. This is not a
    // new replay/recovery policy. Domain-specific reconciliation is required
    // before exporting such a snapshot; never copy live worker credentials
    // or silently replay uncertain external operations.
    private function requireQuiescent(PDO $db,string $engine): void {
        // Operator approval is local to the original live file. Neither
        // raw partial transfers nor complete archives may carry it.
        if(isset($this->contract['tables']['core_records'])) {
            $relation=self::relation($engine,'core_records');
            if($db->query("SELECT 1 FROM $relation WHERE space='private' AND record_key='events/title-index-repair.json' LIMIT 1")->fetchColumn()!==false)
                throw new DomainException('Local title repair approval cannot be transferred.');
        }
        if(!$this->completeExport) return;
        $checks=['core_scheduled_operations'=>"state='leased' OR lease_token IS NOT NULL OR (operation='system.database.title-repair-page' AND state='queued')",
            'core_content_delivery_receipts'=>"status='pending'",
            'mod_ai_chat__jobs'=>"status='pending'",
            'mod_sitemap__attempts'=>"state='running'",
            'mod_text_library__studies'=>'attempt_key IS NOT NULL',
            'mod_text_library__ai_requests'=>'result_json IS NULL'];
        foreach($checks as $table=>$predicate) {
            if(!isset($this->contract['tables'][$table])) continue;
            $relation=self::relation($engine,$table);
            if($db->query("SELECT 1 FROM $relation WHERE $predicate LIMIT 1")->fetchColumn()!==false)
                throw new DomainException('Unsettled operation requires reviewed recovery before complete export: '.$table);
        }
        if(isset($this->contract['tables']['mod_ai_chat__conversations'])) {
            $relation=self::relation($engine,'mod_ai_chat__conversations');
            if(cms_query($db,"SELECT 1 FROM $relation WHERE domain='guest' AND expires_at<=? LIMIT 1",[time()])->fetchColumn()!==false)
                throw new DomainException('Expired guest conversations require snapshot cleanup.');
        }
    }
    private function sequences(PDO $db,string $engine): array {
        if($engine==='sqlite') return [];
        $out=[];
        foreach(cms_pg_schema_sequences($db) as $s) {
            if(!isset($this->contract['tables'][$s['relation']])) continue;
            $id=$this->contract['tables'][$s['relation']]['identity'];
            if($id!==$s['column']||isset($out[$s['relation']])||$s['deptype']!=='i'||
                $s['type']!=='bigint'||(int)$s['seqincrement']!==1||(int)$s['seqcache']!==1||
                $s['seqcycle']||(int)$s['seqmin']!==1||(int)$s['seqstart']!==1||(int)$s['seqmax']!==PHP_INT_MAX)
                throw new DomainException('Unsupported portable sequence.');
            $out[$s['relation']]=$s['name'];
        }
        foreach($this->contract['tables'] as $t=>$spec)
            if($spec['identity']!==null&&!isset($out[$t])) throw new DomainException('Missing portable identity sequence.');
        return $out;
    }
    private function nextId(PDO $db,string $engine,string $table,string $column,array $sequences): int {
        $r=self::relation($engine,$table);$c=cms_pg_identifier($column);
        $max=self::integer($db->query("SELECT coalesce(max($c),0) FROM $r")->fetchColumn());
        if($engine==='sqlite') {
            $states=cms_query($db,'SELECT seq FROM main.sqlite_sequence WHERE name=?',[$table])->fetchAll(PDO::FETCH_COLUMN);
            if(count($states)>1) throw new DomainException('Duplicate SQLite identity state.');
            $last=$states?self::integer($states[0]):0;$called=true;
        } else {
            $seq=self::relation($engine,$sequences[$table]);
            $state=$db->query("SELECT last_value,is_called FROM $seq")->fetch();
            if(!$state||!is_bool($state['is_called'])) throw new DomainException('Invalid PostgreSQL identity state.');
            $last=self::integer($state['last_value']);$called=$state['is_called'];
        }
        if($last<0||$max<0||$max===PHP_INT_MAX||($called&&$last===PHP_INT_MAX))
            throw new DomainException('Exhausted or invalid identity.');
        return max(1,$max+1,$last+($called?1:0));
    }
    private function validateWireRow(array $spec,string $line,?string $next): array {
        $row=json_decode($line,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($row)||!array_is_list($row)||count($row)!==count($spec['columns'])||self::json($row)!==$line)
            throw new DomainException('Invalid portable row.');
        $i=0;
        foreach($spec['columns'] as $column=>$kind) {
            $raw=$row[$i++];
            $value=$kind==='history-version'?self::historyVersion($row[0],$raw,'wire'):self::cell($raw,$kind,true);
            if($column===$spec['identity']&&(!is_int($value)||$value<1||$value>=self::integer($next)))
                throw new DomainException('Identity row exceeds source sequence floor.');
        }
        return $row;
    }
    private function encodeRow(array $spec,array $raw,string $engine): array {
        $row=[];$i=0;
        foreach($spec['columns'] as $kind) {
            $value=$raw[$i++];
            $row[]=$kind==='history-version'?self::historyVersion($raw[0],$value,$engine):self::cell($value,$kind,false);
        }
        return $row;
    }
    private function selectColumns(array $spec,string $engine): array {
        $columns=[];
        foreach($spec['columns'] as $column=>$kind) {
            $c=cms_pg_identifier($column);
            $columns[]=$kind==='bytes'?($engine==='sqlite'?"CASE WHEN $c IS NULL THEN NULL ELSE lower(hex($c)) END":"encode($c,'hex')")." AS $c":$c;
        }
        return $columns;
    }
}
