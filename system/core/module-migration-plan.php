<?php
require_once __DIR__.'/schema-locale.php';
require_once __DIR__.'/module-schema-guard.php';
// Explicit shared identity references for first-party module schemas.
function cms_module_core_fk_allowed(string $table,string $target): bool {
    return in_array($target,['core_accounts','core_page_blocks','core_media_claims'],true)||($table==='mod_ai_chat__conversations'&&$target==='core_group_records')||
        (in_array($table,['mod_text_library__works','mod_text_library__sections'],true)&&$target==='core_content_entries');
}
// Parse deployed SQL into owned operations. Only explicit versioned upgrades
// can transform existing data or remove obsolete columns/indexes.
function cms_module_migration_plan(string $sql,string $prefix,bool $upgrade=false): array {
    $pattern="~'(?:''|[^'])*'|--[^\r\n]*|/\\*[\\s\\S]*?\\*/|;~";
    if (preg_match_all($pattern,$sql,$matches,PREG_OFFSET_CAPTURE)===false) throw new InvalidArgumentException('Invalid SQL.');
    $parts=[];$start=0;
    foreach($matches[0] as [$token,$offset]) if ($token===';') {
        $part=substr($sql,$start,$offset-$start);
        $mask=trim(preg_replace($pattern,' ',$part));
        // A guard has exactly one internal semicolon. Keep it with END;
        // the closed guard grammar below rejects every other statement.
        if(preg_match('/^CREATE\s+TRIGGER\b/i',$mask)&&!preg_match('/\bEND$/iD',$mask)) continue;
        $parts[]=$part;$start=$offset+1;
    }
    $parts[]=substr($sql,$start);$out=[];
    $identifier='([a-z][a-z0-9_]*)';
    foreach($parts as $part) {
        $mask=trim(preg_replace($pattern,' ',$part));
        if ($mask==='') continue;
        if(preg_match('/^CREATE\s+TRIGGER\b/i',$mask)) {
            if($upgrade) throw new DomainException('Forward guard migrations are not qualified.');
            $out[]=cms_module_guard_step($part,$prefix);continue;
        }
        if (preg_match('/["\x60\[\]\'\x00]/',$mask)||
            preg_match('/\b(?:SELECT|PRAGMA|ATTACH|DETACH|VACUUM|REINDEX|TRIGGER|VIEW|VIRTUAL|INSERT|REPLACE|RETURNING|LOAD_EXTENSION|READFILE|WRITEFILE)\b/i',$mask))
            throw new InvalidArgumentException('Only approved module migration operations are allowed.');
        $op='';$name='';$table=null;
        if ($upgrade&&preg_match('/^ALTER\s+TABLE\s+'.$identifier.'\s+EXPAND\s+LOCALE$/iD',$mask,$m)) {$op='expand-locale';$name=$m[1];}
        elseif (preg_match('/^CREATE\s+TABLE\s+'.$identifier.'\s*\(/iD',$mask,$m)) {$op='create-table';$name=$m[1];}
        elseif (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+'.$identifier.'\s+ON\s+'.$identifier.'\s*\(/iD',$mask,$m)) {$op='create-index';$name=$m[1];$table=$m[2];}
        elseif (preg_match('/^ALTER\s+TABLE\s+'.$identifier.'\s+ADD\s+(?:COLUMN\s+)?'.$identifier.'\b/iD',$mask,$m)) {$op='alter-table';$name=$m[1];}
        elseif ($upgrade&&preg_match('/^ALTER\s+TABLE\s+'.$identifier.'\s+RENAME\s+COLUMN\s+'.$identifier.'\s+TO\s+'.$identifier.'$/iD',$mask,$m)) {$op='alter-table';$name=$m[1];}
        elseif ($upgrade&&preg_match('/^ALTER\s+TABLE\s+'.$identifier.'\s+DROP\s+COLUMN\s+'.$identifier.'$/iD',$mask,$m)) {$op='drop-column';$name=$m[1];}
        elseif ($upgrade&&preg_match('/^DROP\s+INDEX\s+'.$identifier.'$/iD',$mask,$m)) {$op='drop-index';$name=$m[1];}
        elseif ($upgrade&&preg_match('/^UPDATE\s+'.$identifier.'\s+SET\s+\S/iD',$mask,$m)) {$op='update';$name=$m[1];}
        else throw new InvalidArgumentException('Unsupported module migration statement.');
        foreach(array_filter([$name,$table]) as $target)
            if ($target!==strtolower($target)||!str_starts_with($target,$prefix)||strlen($target)<=strlen($prefix))
                throw new DomainException('Module migration may only modify its own objects.');
        $safe=preg_replace('/\bON\s+(?:UPDATE|DELETE)\b/i','',$mask);
        if ($op==='update') $safe=preg_replace('/^UPDATE\s+/i','',$safe);
        if (in_array($op,['drop-index','drop-column'],true)) $safe=preg_replace('/\bDROP\s+(?:INDEX|COLUMN)\b/i','',$safe);
        if (preg_match('/\b(?:UPDATE|DELETE|DROP|FROM|JOIN|WITH)\b/i',$safe)) throw new InvalidArgumentException('Unsupported migration operation.');
        preg_match_all('/\bREFERENCES\s+'.$identifier.'\b/i',$mask,$refs);
        foreach($refs[1] as $target)
            if (!str_starts_with($target,$prefix)&&!cms_module_core_fk_allowed($name,$target))
                throw new DomainException('Reference outside module/core public contract.');
        $out[]=['sql'=>$part,'op'=>$op,'name'=>$name,'table'=>$table];
    }
    return $out;
}
function cms_module_ddl(string $sql,string $prefix): array {
    return array_column(cms_module_migration_plan($sql,$prefix),'sql');
}
// Check the target against registered ownership, including objects created
// earlier in the same migration. Reject cross-module FK/trigger side effects.
function cms_module_migration_boundary(PDO $db,string $prefix,array $owned=[]): void {
    foreach($db->query("SELECT name,tbl_name,type FROM sqlite_schema WHERE type IN ('table','trigger') AND substr(name,1,7)<>'sqlite_'") as $row) {
        if ($row['type']==='trigger') {
            $target=str_starts_with(strtolower($row['tbl_name']),$prefix);
            $named=str_starts_with(strtolower($row['name']),$prefix);
            if(($target||$named)&&(!$target||!$named||($owned[$row['name']]['type']??null)!=='trigger'))
                throw new DomainException('Unexpected or cross-boundary module trigger.');
        } elseif (!str_starts_with(strtolower($row['name']),$prefix)) {
            foreach($db->query('PRAGMA foreign_key_list('.$db->quote($row['name']).')') as $fk)
                if (str_starts_with(strtolower($fk['table']),$prefix)) throw new DomainException('External foreign key into module schema.');
        }
    }
}
function cms_module_execute_plan(PDO $db,array $plan,array $owned): array {
    $known=[];foreach($owned as $name=>$object) $known[$name]=$object['type'];
    $dropped=[];
    foreach($plan as $step) {
        $op=$step['op'];$name=$step['name'];$table=$step['table'];
        if (in_array($op,['create-table','create-index','create-trigger'],true)) {
            if (isset($known[$name])) throw new DomainException('Module object already exists.');
            $type=match($op) {'create-table'=>'table','create-index'=>'index','create-trigger'=>'trigger'};
            if($type!=='table'&&($known[$table]??null)!=='table') throw new DomainException('Object target is not an owned table.');
            if($type==='trigger') cms_module_guard_columns($db,$step);
            if (isset($owned[$name])&&$owned[$name]['type']!==$type) throw new DomainException('Module object type changed.');
            $db->exec($step['sql']);$known[$name]=$type;
        } else {
            $type=$op==='drop-index'?'index':'table';
            if (($known[$name]??null)!==$type) throw new DomainException('Migration target is not an owned '.$type.'.');
            if ($op==='expand-locale') cms_schema_expand_locale($db,$name);
            else $db->exec($step['sql']);
            if ($op==='drop-index') {unset($known[$name]);$dropped[$name]=true;}
        }
    }
    return $dropped;
}
