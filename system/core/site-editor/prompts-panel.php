<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/ai/prompt-panel.php';
sps_ai_prompt_panel();
