<?php
if (($status ?? '') !== 'admin') { http_response_code(403); exit; }
$dir=DR.'/data/storage/contact-pending';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    sps_admin_post();
    $id=$_POST['handled'] ?? '';
    if (is_string($id) && preg_match('/^[a-f0-9]{32}$/D',$id) && is_file("$dir/$id.dat")) unlink("$dir/$id.dat");
}
echo '<div class="header"><h1>Неотправленные обращения</h1></div><div class="content">';
$files=glob($dir.'/*.dat') ?: [];
if (!$files) echo '<p>Неотправленных обращений нет.</p>';
foreach ($files as $file) {
    echo '<form method="post"><pre>'.htmlspecialchars(file_get_contents($file), ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</pre>
        <input type="hidden" name="csrf" value="'.$_SESSION['csrf'].'">
        <button name="handled" value="'.basename($file,'.dat').'">Обработано, удалить</button></form>';
}
echo '</div>';
