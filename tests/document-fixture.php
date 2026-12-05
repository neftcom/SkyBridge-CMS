<?php
// Test-only logical fixture writer. Never loaded by CMS runtime.
function cms_fixture_document_insert(PDO $db,string $sql,array $args=[]): PDOStatement {
    if (!preg_match('/\AINSERT INTO (core_pages|core_content_entries)\s*\(([^)]+)\)\s*VALUES\s*(\(.*\))\z/is',trim($sql),$m))
        throw new LogicException('Invalid document fixture statement.');
    [,$table,$raw,$values]=$m;$cols=array_map('trim',explode(',',$raw));
    $row=cms_query($db,'WITH fixture('.implode(',',$cols).') AS (VALUES'.$values.') SELECT * FROM fixture',$args)->fetch();
    $key=$table==='core_pages'?'uid':'entry_id';$bodyCol=$table==='core_pages'?'body_json':'body';
    $subject=$row[$key];$body=$row[$bodyCol];unset($row[$bodyCol]);
    if ($table==='core_pages') $row['document_subject']=$subject;
    cms_query($db,'SAVEPOINT fixture_document');
    try {
        $q=cms_query($db,'INSERT INTO '.$table.'('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')',array_values($row));
        cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$subject,$body]);
        cms_query($db,'RELEASE fixture_document');return $q;
    } catch (Throwable $e) {cms_query($db,'ROLLBACK TO fixture_document');cms_query($db,'RELEASE fixture_document');throw $e;}
}
