<?php
System::addAdminHeadHtml('
<style>
#fm {z-index: 4;position: fixed;top: 0px;right:150px;width: 140px;height:35px;padding:0 8px 0 40px;line-height:35px;color: #fff;background: #4BC960 url(../../modules/file_manager/folder.svg) 12px 7px no-repeat;border-radius: 0px 0px 5px 5px;border-top:5px solid #0288d1;box-shadow:0 0 1px #111f36;transition:all .2s ease 0s}
#fm:hover {padding-top:5px;background: #4BC960 url(../../modules/file_manager/folder.svg) 12px 12px no-repeat;border-top:5px solid #f00;}
.close{cursor:pointer;position: absolute;top:8px;right:8px;width:15px;height:15px;background:url(../../modules/file_manager/close.svg) center no-repeat;opacity:.2;}
.close:hover{opacity:.6;}
.close:hover::after { 
content: attr(data-title);
width:200px;
position: absolute;
right:20px; top: -6px;
background: #222;
font-family: Arial, sans-serif;
font-size: 13px;
color:#fff;
padding: 5px 0;
text-align:center;
border-radius:2px;
opacity:1.0;
}
</style>
');

if ($status === 'admin') {
    System::addAdminEndHtml('<a id="fm" href="/modules/file_manager/index.php" target="_blank">Файловый менеджер</a>
    <script src="/modules/file_manager/open.js"></script>');
}
