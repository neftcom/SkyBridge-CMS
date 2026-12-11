<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
    $fullPath=$fullDir.'/source.json';$fullCp=$full->checkpoint($fullSrc,null,$fullPath,$budget);
    $archive=new CmsPortableArchiveFixture($full);
    $zipPath=$fullDir.'/source.zip';$rowBudget=2*1024*1024;
    $zipCp=$archive->create($fullSrc,null,$zipPath,$budget,$rowBudget,1);
    $zipManifest=$archive->verify($zipPath,$zipCp,$rowBudget);
    pt_check((fileperms($zipPath)&0777)===0600&&$zipCp['sha256']===hash_file('sha256',$zipPath)&&
        $zipManifest['source']==='sqlite','private streamed ZIP independently pinned');
    $zip=new ZipArchive();if($zip->open($zipPath,ZipArchive::RDONLY)!==true) throw new LogicException('Fixture ZIP unavailable.');
    try {
        foreach($zipManifest['tables'] as $table=>$t) {
            $input=$zip->getStream($t['member']);$lines=[];
            if(!$input) throw new LogicException('Fixture member unavailable.');
            try {while(($line=fgets($input))!==false) $lines[]=substr($line,0,-1);}
            finally {fclose($input);}
            sort($lines,SORT_STRING);
            pt_check($lines===$fullData['tables'][$table]['rows']&&$t['count']===$fullData['tables'][$table]['count']&&
                $t['next_id']===$fullData['tables'][$table]['next_id'],'streamed member exact row and identity parity '.$table);
        }
        pt_reject(fn()=>sps_backup_preflight($zipManifest,sps_backup_zip_entries($zip),[],PHP_INT_MAX),
            'ordinary backup API refuses unqualified portable archive');
    } finally {$zip->close();}
    pt_reject(fn()=>$archive->create($fullSrc,null,$zipPath,$budget,$rowBudget,2),'archive never replaced');
    $smallPath=$fullDir.'/budget.zip';
    pt_reject(fn()=>$archive->create($fullSrc,null,$smallPath,1,$rowBudget,2),'stream disk budget enforced');
    pt_check(!file_exists($smallPath)&&!glob($fullDir.'/.portable-*'),'failed stream does not publish or leave staging bytes');
    pt_reject(fn()=>$archive->verify($zipPath,$zipCp,10),'verification single-row memory budget enforced');
    $wrongZip=$zipCp;$wrongZip['sha256']=str_repeat('0',64);
    pt_reject(fn()=>$archive->verify($zipPath,$wrongZip,$rowBudget),'wrong outer archive receipt refused');

    // The independently pinned ZIP can be restored without assembling a
    // raw JSON snapshot. The test only uses the bounded raw fixture as an
    // independent equality oracle for these small synthetic data.
    $streamDst=$full->plan->sqliteFixture();
    $streamEmpty=$full->export($streamDst,null,$budget);
    pt_reject(fn()=>$archive->restore($streamDst,null,$zipPath,$wrongZip,$budget,$rowBudget,1),'streamed restore refuses wrong external receipt');
    pt_reject(fn()=>$archive->restore($streamDst,null,$zipPath,$zipCp,1,$rowBudget,1),'streamed restore refuses insufficient logical byte budget');
    pt_reject(fn()=>$archive->restore($streamDst,null,$zipPath,$zipCp,$budget,10,1),'streamed restore refuses undersized row budget');
    pt_check($full->export($streamDst,null,$budget)===$streamEmpty&&!$streamDst->inTransaction(),'archive preflight leaves target pristine');
    // Reject used targets even when their entire row count is small.
    $restored=$archive->restore($streamDst,null,$zipPath,$zipCp,$budget,$rowBudget,1);
    pt_check($restored===$zipManifest['tables']&&$full->export($streamDst,null,$budget)===$fullWire,
        'direct SQLite ZIP restore has exact rows, bytes and durable floors');
    foreach ($chartModules as $module) {
        $prefix=cms_module_prefix($module);
        $row=$streamDst->query("SELECT i.revision,i.data_json,h.snapshot_json FROM {$prefix}inputs i
            JOIN {$prefix}history h ON i.account_id=h.account_id WHERE i.account_id=7")->fetch();
        pt_check($row && (int)$row['revision']===2 && $row['data_json']===pt_json(['fixture'=>$module]) &&
            $row['snapshot_json']===$row['data_json'],'Private inputs and snapshot retain the owner and module: '.$module);
    }
    $sqliteLifecycle=pt_lifecycle_restored($streamDst,$full,null);
    pt_title_index_restored($streamDst,$full,null);
    pt_check($full->export($streamDst,null,$budget)===$fullWire,'SQLite index rehearsal does not change archive logical rows');
    pt_reject(fn()=>$archive->restore($streamDst,null,$zipPath,$zipCp,$budget,$rowBudget,2),'streamed restore refuses used target');
    pt_check($full->export($streamDst,null,$budget)===$fullWire&&hash_file('sha256',$zipPath)===$zipCp['sha256'],
        'rejected overwrite leaves target and archive untouched');
