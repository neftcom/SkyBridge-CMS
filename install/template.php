<?php
if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}

function folder_view_page(string $message,string $form,string $detail,bool $hasPanel,bool $panel): void {
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge Veda</title><style>body{font:1.05rem/1.5 system-ui;color:#172734;background:#f5f7f8;margin:0}main{max-width:42rem;margin:1rem auto;background:white;padding:2rem;border-radius:12px}button,input{font:inherit;padding:.45rem;margin:.4rem 0}label{display:block}button{cursor:pointer}nav,.steps{display:flex;flex-wrap:wrap;gap:.55rem 1rem;margin:1rem 0}nav a{padding:.45rem;color:#204e75}.steps{padding-left:1.6rem;column-gap:2rem}.steps [aria-current]{font-weight:700;text-decoration:underline}a:focus-visible,button:focus-visible{outline:3px solid #24569a}</style><main><h1>'.folder_h(folder_text('title')).'</h1><p role="status">'.folder_h(folder_text($message)).'</p>';
    if ($detail!=='') echo '<p><code>'.folder_h($detail).'</code></p>';
    if ($panel) {
        $active=array_search($message,['title','queued','backup','migrate','files_step','finish','done'],true);
        if ($active!==false||$message==='checked') {
            echo '<ol class="steps">';
            foreach (['check','backup','migrate','files_step','finish'] as $n=>$label) {
                $current=match($message){'title','queued','checked'=>0,'backup'=>1,'migrate'=>2,'files_step'=>3,'finish'=>4,default=>5};
                echo '<li'.($n===$current?' aria-current="step"':'').'>'.folder_h(folder_text($label)).'</li>';
            }
            echo '</ol>';
        }
    }
    echo $form.'<nav>';
    if ($message!=='cleared') echo '<a href="/install/">'.folder_h(folder_text('retry')).'</a> ';
    if ($message==='installed') echo '<a target="_top" href="/vid/update.php">'.folder_h(folder_text('panel')).'</a> ';
    elseif ($hasPanel) echo '<a target="_top" href="/vid/update.php">'.folder_h(folder_text('panel')).'</a> ';
    echo '<a target="_top" href="/">'.folder_h(folder_text('home')) .'</a></nav></main>';
}

function folder_panel_cleanup_form(string $package,string $csrf): string {
    return '<form method="post" target="_top" action="/vid/update.php"><input type="hidden" name="release" value="cleanup"><input type="hidden" name="package" value="'.folder_h($package).'"><input type="hidden" name="csrf" value="'.folder_h($csrf).'"><button>'.folder_h(folder_text('cleanup')).'</button></form>';
}

function folder_form(string $action,string $token,bool $password=false,bool $automatic=false,string $phase=''): string {
    $input=$password?'<label>'.folder_h(folder_text('password')).' <input type="password" name="password" autocomplete="current-password" required></label>':'';
    return '<form method="post" action="/install/" id="next"><input type="hidden" name="folder" value="'.$action.'"><input type="hidden" name="csrf" value="'.folder_h($token).'">'.$input.'<input type="hidden" name="phase" value="'.folder_h($phase).'"><button>'.folder_h(folder_text($action)).'</button></form>'.
        ($automatic?'<script>document.getElementById("next").requestSubmit()</script>':'');
}

function folder_recover_form(string $csrf): string {
    return '<form method="post"><input type="hidden" name="csrf" value="'.folder_h($csrf).'"><label>'.folder_h(folder_text('recover')).' <input name="key" type="password" required></label><button>'.folder_h(folder_text('continue')).'</button></form>';
}
function folder_retry_link(): string {return '<a href="/install/?retry=1">'.folder_h(folder_text('check')).'</a>';}
