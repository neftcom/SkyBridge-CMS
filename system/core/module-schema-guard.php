<?php
// SPDX-License-Identifier: MIT
// The only executable module guard is a row-local BEFORE UPDATE rejection.
// No reads/writes of other relations, arbitrary functions, or SQL bodies.
function cms_module_guard_step(string $sql,string $prefix): array {
    $clean=trim(preg_replace_callback("~'(?:''|[^'])*'|--[^\r\n]*|/\\*[\\s\\S]*?\\*/~",static fn($m)=>$m[0][0]==="'"?$m[0]:' ',$sql));
    $id='[a-z][a-z0-9_]*';$literal="'(?:''|[^'\\x00])*'";
    $pattern='~\\ACREATE\\s+TRIGGER\\s+('.$id.')\\s+BEFORE\\s+UPDATE\\s+OF\\s+('.$id.'(?:\\s*,\\s*'.$id.')*)\\s+ON\\s+('.$id.')'
        .'(?:\\s+WHEN\\s+(.+?))?\\s+BEGIN\\s+SELECT\\s+RAISE\\s*\\(\\s*ABORT\\s*,\\s*'.$literal.'\\s*\\)\\s*;\\s*END\\z~is';
    if(str_contains($sql,"\0")||!preg_match($pattern,$clean,$m))
        throw new InvalidArgumentException('Only row-local immutable update guards are allowed.');
    foreach([$m[1],$m[3]] as $target)
        if($target!==strtolower($target)||!str_starts_with($target,$prefix)||strlen($target)<=strlen($prefix))
            throw new DomainException('Guard must belong to its own module table.');
    $columns=array_map('strtolower',preg_split('/\s*,\s*/',$m[2]));$when=$m[4]??'';
    // Lex the predicate without letting string contents become SQL tokens.
    // SQLite validates the expression grammar; its allowed vocabulary is
    // only OLD/NEW columns, literal strings, NULL, comparison and Boolean logic.
    $token='~\\G(?:\\s+|(?:OLD|NEW)\\.('.$id.')\\b|'.$literal.'|(?:IS|NOT|NULL|AND|OR)\\b|<>|=|[()])~i';
    for($offset=0;$offset<strlen($when);$offset+=strlen($match[0])) {
        if(!preg_match($token,$when,$match,0,$offset)) throw new InvalidArgumentException('Unsupported module guard predicate.');
        if(!empty($match[1])) $columns[]=strtolower($match[1]);
    }
    return ['sql'=>$sql,'op'=>'create-trigger','name'=>$m[1],'table'=>$m[3],'columns'=>array_values(array_unique($columns))];
}
function cms_module_guard_columns(PDO $db,array $step): void {
    $columns=array_column($db->query('PRAGMA main.table_xinfo('.$db->quote($step['table']).')')->fetchAll(),'name');
    if(array_diff($step['columns'],array_map('strtolower',$columns)))
        throw new DomainException('Module guard references an unknown column.');
}
