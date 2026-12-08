#!/usr/bin/env python3
"""Check exact source assembly and compatibility of the removable installer."""
import json
from pathlib import Path
import runpy
import subprocess
import tempfile

root=Path(__file__).resolve().parents[1]
builder=runpy.run_path(str(root/'docs/tools/folder-package.py'))
assembled=builder['folder_launcher_source'](root)
source=(root/'install/folder.php').read_bytes()
companion=(root/'install/folder-operations.php').read_bytes()
marker=b"require_once __DIR__.'/folder-operations.php';\n\n"
assert source.count(marker)==1 and marker not in assembled
assert b'function folder_work(' in assembled and b'function folder_recovery(' in assembled
assert b'function folder_completed(' in assembled and b'function folder_owner(' in assembled
assert len(source)<=30000 and len(companion)<=30000
# Compare registered functions/signatures and pure presentation in separate
# PHP processes; do not call installer operations that change a site.
probe=r'''
define('SPS_FOLDER_PACKAGE',str_repeat('a',64));
require $argv[1];
$names=array_filter(get_defined_functions()['user'],static fn($n)=>str_starts_with($n,'folder_'));
sort($names,SORT_STRING);
$signatures=[];
foreach($names as $name) {
    $r=new ReflectionFunction($name);
    $signatures[$name]=[(string)$r->getReturnType(),array_map(static fn($p)=>[
        $p->getName(),(string)$p->getType(),$p->isOptional()
    ],$r->getParameters())];
}
ob_start();folder_view_page('title','','',false,false);$html=ob_get_clean();
if(!str_contains($html,'<title>SkyBridge CMS</title>')) throw new LogicException('Installer branding');
echo json_encode([$signatures,folder_h('<&'),folder_text('title'),$html],JSON_THROW_ON_ERROR);
'''
def inspect(path):
    return json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',probe,str(path)]))
with tempfile.TemporaryDirectory(prefix='cms-folder-source-') as name:
    target=Path(name)
    (target/'folder.php').write_bytes(assembled)
    (target/'template.php').write_bytes((root/'install/template.php').read_bytes())
    for path in (root/'install/folder.php',root/'install/folder-operations.php',
                 root/'install/template.php',target/'folder.php',target/'template.php'):
        subprocess.run(['php','-l',str(path)],check=True)
    assert inspect(root/'install/folder.php')==inspect(target/'folder.php')
    executor=runpy.run_path(str(root/'system/cli/update-agent-executor.py'))
    assert executor['OUTER']=={'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}
print('FOLDER_SOURCE_COMPOSITION=PASS')
