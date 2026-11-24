<?php
if (!defined('DR')) {http_response_code(403);exit;}

if (!class_exists('System')) exit; // запрет прямого доступа
 
$page->headhtml.= '
<link href="/modules/documents/style.css" rel="stylesheet">
';

$page->endhtml.= '
<script>
    class ItcAccordion {
      constructor(target, config) {
        this._el = typeof target === \'string\' ? document.querySelector(target) : target;
        const defaultConfig = {
          alwaysOpen: true
        };
        this._config = Object.assign(defaultConfig, config);
        this.addEventListener();
      }
      addEventListener() {
        this._el.addEventListener(\'click\', (e) => {
          const elHeader = e.target.closest(\'.head\');
          if (!elHeader) {
            return;
          }
          if (!this._config.alwaysOpen) {
            const elOpenItem = this._el.querySelector(\'.item-show\');
            if (elOpenItem) {
              elOpenItem !== elHeader.parentElement ? elOpenItem.classList.toggle(\'item-show\') : null;
            }
          }
          elHeader.parentElement.classList.toggle(\'item-show\');
        });
      }
    }
	
new ItcAccordion(\'#accordion-1\');
</script>';

if(isset($URI[2])){header(PROTOCOL.' 404 Not Found'); require('./pages/404.html'); ob_end_flush(); exit();	}

$return = '
<div class="answers">
  <div class="list-content" id="accordion-1">';
  
    $arr_file = file(DR.'/data/storage/module.documents/list.dat');
    $nom = count($arr_file);
	
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
  
    $return .= '<div class="answers-item">
      <div class="head">
        <h3>'.$cfg_file[1].'</h3>
      </div>
      <div class="txt-block">
        <p>'.file_get_contents(DR.'/data/storage/module.documents/txt-'.$cfg_file[0].'.dat').'</p>
		<p class="link-doc"><a href="'.$cfg_file[2].'" target="_blank">Открыть документ</a> <span>»</span></p>
	  </div>
    </div>';
	}
  $return .= '</div>
  </div>
  </div>
';

return $return;
?>