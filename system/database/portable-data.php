<?php
// SPDX-License-Identifier: MIT
// Backend-neutral logical data qualification. Complete logical reconstruction
// is restricted to an independent private checkpoint and pristine fixture;
// neither this nor the smaller raw fixture is a live-site restore.
require_once __DIR__.'/postgresql/recovery.php';
require_once __DIR__.'/portable-plan.php';
require_once __DIR__.'/portable-restore.php';
require_once dirname(__DIR__).'/core/workspace-storage.php';

require_once __DIR__.'/portable-data-values.php';
require_once __DIR__.'/portable-data-stream.php';
require_once __DIR__.'/portable-data-checkpoint.php';
require_once __DIR__.'/portable-data-reconstruction.php';

final class CmsPortableDataFixture {
    use CmsPortableDataValues,CmsPortableDataStreams,CmsPortableDataCheckpoint,CmsPortableDataReconstruction;
    // Trusted parent-before-child order. Never taken from the archive.
    private const TABLES=[
        'core_accounts'=>['@core','id'],
        'core_records'=>['@core',null],
        'core_record_rows'=>['@core',null],
        'core_file_payloads'=>['@core',null],
        'core_file_payload_chunks'=>['@core',null],
        'mod_avatars__records'=>['avatars',null],
        'mod_avatars__record_rows'=>['avatars',null],
        'mod_sitemap__connections'=>['sitemap',null],
        'mod_sitemap__attempts'=>['sitemap','sequence'],
        'mod_sitemap__indexnow_catalog'=>['sitemap',null]
    ];
    private const FORMAT='cms.portable-data.fixture.v1';
    public readonly CmsPostgresqlSchemaPlan $physical;
    public readonly CmsPortableDataPlan $plan;
    private readonly bool $completeExport;
    private readonly array $contract;
    private readonly string $contractHash;

    public static function sqliteFixture(): PDO {
        return (new CmsPortableDataPlan(['avatars','sitemap']))->sqliteFixture();
    }
    // null retains the small raw bidirectional fixture. An explicit selected
    // composition, including [], uses the complete classified logical scope.
    // Complete import requires a privately pinned checkpoint receipt.
    public function __construct(?array $ids=null) {
        $this->completeExport=$ids!==null;
        $this->plan=new CmsPortableDataPlan($ids??['avatars','sitemap']);
        $this->physical=$this->plan->physical;
        $tables=[];
        if($this->completeExport) $selected=$this->plan->exportedTables();
        else {
            $selected=[];
            foreach(self::TABLES as $name=>[$owner,$identity]) {
                $t=$this->plan->tables[$name]??null;
                if(!$t||$t['owner']!==$owner||($t['identity'][0]??null)!==$identity)
                    throw new LogicException('Portable relation ownership or identity mismatch.');
                $selected[$name]=$t;
            }
        }
        foreach($selected as $name=>$t) {
            $tables[$name]=['owner'=>$t['owner'],'identity'=>$t['identity'][0]??null,
                'sequence_kind'=>$t['identity'][1]??null,'columns'=>$t['columns']];
        }
        $this->contract=['schema'=>CMS_DB_SCHEMA,'scope'=>$this->completeExport?'fixture-complete-logical-export':'fixture-partial',
            'plan_sha256'=>$this->plan->sha256,
            'modules'=>array_map(static fn(array $m)=>$m['version'],$this->physical->modules),
            'dispositions'=>array_map(static fn(array $t)=>$t['mode'],$this->plan->tables),
            'tables'=>$tables];
        $this->contractHash=self::digest($this->contract);
    }
}
