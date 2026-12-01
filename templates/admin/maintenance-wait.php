<?php
// This display may run with the database offline.
if (isset($label,$back)) {
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$label.'</title><main><h1>'.$label.'</h1><iframe style="width:98%;height:68vh" title="'.$label.'" src="/install/?panel=1"></iframe><p><a href="/vid/">'.$back.'</a></p></main>';
} elseif (isset($message)) {
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="5"><title>SkyBridge CMS</title><p role="status">'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
} else {
    echo 'Site maintenance / Обновление сайта';
}
