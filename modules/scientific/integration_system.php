<?php

if($status == 'admin'){	
if(basename(SELF) == 'module.php' && isset($_GET['module']) && $_GET['module'] == 'scientific'){	
System::addAdminHeadHtml('<style>
h2{font-size:24px;color: #01579B;font-weight:normal;margin-bottom:15px;}
</style>
');	
}
}
?>