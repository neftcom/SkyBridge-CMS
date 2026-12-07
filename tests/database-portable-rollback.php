<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
    $fullDst=$full->plan->sqliteFixture();$empty=$full->export($fullDst,null,$budget);
    $badFull=[];$badArchives=[];
    $makeBad=static function(string $table,string $column,mixed $value) use($fullWire,$fullData): string {
        $e=json_decode($fullWire,true,32,JSON_THROW_ON_ERROR);
        $rows=$e['body']['tables'][$table]['rows'];
        $pos=array_search($column,array_keys($fullData['contract']['tables'][$table]['columns']),true);
        if($pos===false||!$rows) throw new LogicException('Missing mutation fixture.');
        $row=json_decode($rows[0],true,8,JSON_THROW_ON_ERROR);
        $row[$pos]=$table==='core_file_payload_chunks'&&$column==='data'?str_repeat('ab',intdiv(strlen($row[$pos]),2)):$value;
        $rows[0]=pt_json($row);
        return pt_rows($e,$table,$rows);
    };
    foreach([
        'foreign-key'=>$makeBad('core_workspace_grants','account_id','999'),
        'paid-balance'=>$makeBad('core_paid_entitlements','units_left','3'),
        'file-hash'=>$makeBad('core_file_payload_chunks','data',str_repeat('ab',strlen($binary)))
    ] as $name=>$badWire) {
        $badPath=$fullDir.'/'.$name.'.json';$badCp=array_replace($fullCp,cms_file_publish_private_json($badPath,$badWire));
        $badFull[]=[$badPath,$badCp,$name];
        pt_reject(fn()=>$full->restoreCheckpoint($fullDst,null,$badPath,$badCp,$budget),'SQLite complete restore refuses '.$name);
        pt_check(!$fullDst->inTransaction()&&$full->export($fullDst,null,$budget)===$empty,'SQLite restores exact pristine state after '.$name);
    }
    // Create a synthetic archive variant with correct member receipts but
    // invalid relational or domain state, to exercise late rollback rather
    // than just the outer file checksum gate.
    $variant=static function(string $name,string $table,string $column,mixed $value) use($zipPath,$zipManifest,$fullDir,$zipCp,$fullData): array {
        $path=$fullDir.'/'.$name.'.zip';
        if(!copy($zipPath,$path)||!chmod($path,0600)) throw new LogicException('Synthetic archive copy unavailable.');
        $zip=new ZipArchive();
        if($zip->open($path)!==true) throw new LogicException('Synthetic archive cannot open.');
        $m=$zipManifest;$t=$m['tables'][$table];
        $cols=array_keys($fullData['contract']['tables'][$table]['columns']);
        $pos=array_search($column,$cols,true);
        $raw=$zip->getFromName($t['member']);
        if($pos===false||!is_string($raw)||$raw==='') throw new LogicException('Synthetic archive fixture missing.');
        $lines=explode("\n",rtrim($raw,"\n"));
        $row=json_decode($lines[0],true,8,JSON_THROW_ON_ERROR);
        $row[$pos]=$column==='data'?str_repeat('ab',intdiv(strlen($row[$pos]),2)):$value;
        $lines[0]=pt_json($row);
        $raw=implode("\n",$lines)."\n";
        $t['bytes']=strlen($raw);$t['sha256']=hash('sha256',$raw);
        $m['tables'][$table]=$t;$m['files'][$t['member']]=$t['sha256'];
        if(!$zip->addFromString($t['member'],$raw)||!$zip->addFromString('manifest.json',pt_json($m))||!$zip->close())
            throw new LogicException('Synthetic archive variant unavailable.');
        $cp=array_replace($zipCp,cms_file_measure_regular($path));
        return [$path,$cp,$name];
    };
    foreach([
        ['stream-foreign-key','core_workspace_grants','account_id','999'],
        ['stream-paid-balance','core_paid_entitlements','units_left','3'],
        ['stream-file-hash','core_file_payload_chunks','data','']
    ] as [$name,$table,$column,$value]) {
        [$badZip,$badReceipt]=$badArchives[]=$variant($name,$table,$column,$value);
        // A structurally valid stream can still violate target constraints.
        $archive->verify($badZip,$badReceipt,$rowBudget);
        pt_reject(fn()=>$archive->restore($fullDst,null,$badZip,$badReceipt,$budget,$rowBudget,2),'SQLite streamed restore refuses '.$name);
        pt_check(!$fullDst->inTransaction()&&$full->export($fullDst,null,$budget)===$empty,
            'SQLite streamed restore rolled back all data, counters and schema after '.$name);
    }
    pt_lifecycle_empty($fullDst,false);
    $wrong=$fullCp;$wrong['sha256']=str_repeat('0',64);
    pt_reject(fn()=>$full->restoreCheckpoint($fullDst,null,$fullPath,$wrong,$budget),'full restore independently pins source bytes');
    $full->restoreCheckpoint($fullDst,null,$fullPath,$fullCp,$budget);
    pt_check($full->export($fullDst,null,$budget)===$fullWire,'complete SQLite restore exact logical rows, types and counters');
    pt_check((int)$fullDst->query('SELECT units_left FROM core_paid_entitlements')->fetchColumn()===2&&
        (int)$fullDst->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===1&&
        (int)$fullDst->query('SELECT last_no FROM core_content_reply_counter')->fetchColumn()===50&&
        (int)$fullDst->query("SELECT count(*) FROM core_operation_events WHERE actor_id=9")->fetchColumn()===1&&
        (int)$fullDst->query("SELECT count(*) FROM core_workspace_nodes WHERE deleted_at IS NOT NULL")->fetchColumn()===2,
        'debit not replayed, historical actor, tombstones and reply floor retained');
    pt_reject(fn()=>cms_transaction($fullDst,fn(PDO $db)=>$db->exec('UPDATE core_paid_uses SET used_at=100')),'SQLite immutable trigger reinstated');
    pt_reject(fn()=>$full->restoreCheckpoint($fullDst,null,$fullPath,$fullCp,$budget),'complete restore refuses a used target');
    pt_check($full->export($fullSrc,null,$budget)===$fullWire,'complete restore leaves source untouched');
