<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/editor-revision.php';
function revision_check(bool $ok): void {if (!$ok) throw new LogicException('Revision check failed.');}
$token=sps_editor_revision_hash('ab','c');
revision_check(strlen($token)===64&&$token!==sps_editor_revision_hash('a','bc'));
sps_editor_revision_require($token,$token);
foreach ([null,'',[],str_repeat('0',64),sps_editor_revision_hash('changed','c')] as $bad) {
    try {sps_editor_revision_require($token,$bad);} catch(RuntimeException $e) {continue;}
    throw new LogicException('Invalid revision accepted');
}
$path=tempnam(sys_get_temp_dir(),'cms-revision-');
try {file_put_contents($path,'record');revision_check(sps_editor_revision_file($path)==='record');}
finally {unlink($path);}
echo "PASS: framed record hashes, stale and invalid tokens, and byte reads.\n";
