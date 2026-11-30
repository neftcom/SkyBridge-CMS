<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/material-value.php';
require_once __DIR__.'/content-choices.php';

// Normalize a declared input projection, not arbitrary fields supplied by
// the browser. The same scalar representation can be persisted in core.
function cms_form_input_kind(string $kind): bool {
    return in_array(cms_presentation_material_kind($kind),['scalar','choice'],true);
}
function cms_form_values(array $fields,$input): array {
    if (!is_array($input)||array_diff_key($input,$fields))
        throw new InvalidArgumentException('Unknown form field.');
    $result=[];
    foreach($fields as $key=>$field) {
        cms_material_field_key($key);
        if (!is_array($field)) throw new InvalidArgumentException('Invalid form definition.');
        $kind=$field['type']??null;$maximum=$field['max_bytes']??16384;$chars=$field['max_chars']??null;
        if (!is_string($kind)||($kind!=='phone'&&!cms_form_input_kind($kind))||!is_int($maximum)||$maximum<1||$maximum>262144
            ||($chars!==null&&(!is_int($chars)||$chars<0))||(cms_content_choice_type($kind)&&!is_array($field['options']??null)))
            throw new InvalidArgumentException('Invalid form definition.');
        $raw=array_key_exists($key,$input)?$input[$key]:'';
        if ($kind==='choices') {
            $ids=cms_content_choice_ids($kind,$raw);
            foreach($ids as $id) if (!isset($field['options'][$id])) throw new InvalidArgumentException('Invalid option.');
            $raw=implode("\n",$ids);
        }
        $value=cms_plain_text($raw,$maximum,true);
        if ($value===''&&!empty($field['required'])) throw new InvalidArgumentException('Required field: '.$key);
        if ($chars!==null&&preg_match_all('/./us',$value)>$chars) throw new InvalidArgumentException('Input exceeds field policy.');
        if ($value!==''&&$kind!=='choices') {
            if ($kind!=='textarea'&&preg_match('/[\r\n\t]/',$value)) throw new InvalidArgumentException('Expected one line.');
            if ($kind==='phone') {
                if (!preg_match('/^\+?[0-9 ()\-.]+$/D',$value)||preg_match_all('/[0-9]/',$value)<4)
                    throw new InvalidArgumentException('Invalid phone.');
            } elseif ($kind==='choice') {
                if (!isset($field['options'][$value])) throw new InvalidArgumentException('Invalid option.');
            } else $value=cms_material_value($kind,$value);
        }
        $result[$key]=$value;
    }
    return $result;
}
function cms_form_csrf_token(string $scope,$key): ?string {
    if (!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||$scope==='') return null;
    return hash_hmac('sha256','cms-form:'.$scope,$key);
}
function cms_form_csrf_issue(string $scope): string {
    if (!defined('HTTPS')||!HTTPS) throw new DomainException('HTTPS required.');
    static $key=null;
    $key??=$_COOKIE['__Host-cms_form']??null;
    if (cms_form_csrf_token($scope,$key)===null) {
        $key=bin2hex(random_bytes(32));
        if (!setcookie('__Host-cms_form',$key,['expires'=>time()+1800,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']))
            throw new RuntimeException('Cannot initialize form.');
    }
    header('Cache-Control: private, no-store');
    return cms_form_csrf_token($scope,$key)??throw new LogicException('Invalid token.');
}
function cms_form_csrf_valid(string $scope,$submitted): bool {
    $expected=cms_form_csrf_token($scope,$_COOKIE['__Host-cms_form']??null);
    return $expected!==null&&is_string($submitted)&&hash_equals($expected,$submitted);
}
