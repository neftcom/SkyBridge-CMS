<?php
require_once __DIR__.'/material-value.php';

// Composition contains only references to ordinary content fields and fixed
// presentation choices. No executable expressions, paths or inline scripts.
function cms_component_options(): array {
    return [
        'direction'=>['column','row','grid'],
        'align'=>['start','center','end','stretch'],
        'gap'=>['compact','normal','wide'],
        'role'=>['heading','text','rich','image','button'],
        'variant'=>['primary','outline','link'],
        'size'=>['compact','normal','wide'],
        'icon'=>['none','arrow','download','external','file','info'],
        'action'=>['open','new_tab','download']
    ];
}
function cms_component_enum(string $key,$value,string $default): string {
    $value=$value??$default;
    if (!is_string($value)||!in_array($value,cms_component_options()[$key]??[],true))
        throw new InvalidArgumentException('Invalid component '.$key.'.');
    return $value;
}
function cms_component_color($value): string {
    if (!is_string($value)||($value!==''&&!preg_match('/^#[a-fA-F0-9]{6}$/D',$value)))
        throw new InvalidArgumentException('Invalid component color.');
    return strtolower($value);
}
function cms_component_contrast(string $hex): string {
    $hex=cms_component_color($hex);
    if ($hex==='') return '#ffffff';
    $rgb=array_map(static function($v) {
        $n=hexdec($v)/255;
        return $n<=0.04045?$n/12.92:(($n+0.055)/1.055)**2.4;
    },str_split(substr($hex,1),2));
    return 0.2126*$rgb[0]+0.7152*$rgb[1]+0.0722*$rgb[2]>0.179?'#000000':'#ffffff';
}
function cms_component_field($value): string {
    if (in_array($value,['@title','@summary','@body'],true)) return $value;
    return cms_material_field_key($value);
}
function cms_component_role_allowed(string $kind,string $role,string $action='open'): bool {
    return match($role) {
        'heading'=>in_array($kind,['text','textarea'],true),
        'text'=>in_array($kind,['text','textarea','number','date','boolean','choice','choices'],true),
        'rich'=>$kind==='html',
        'image'=>$kind==='image',
        'button'=>in_array($kind,['url','email','file','reference','references'],true)&&($action!=='download'||$kind==='file'),
        default=>false
    };
}
function cms_component_layout($input,?array $fields=null): array {
    if (!is_array($input)||array_diff(array_keys($input),['direction','align','gap','elements']))
        throw new InvalidArgumentException('Invalid component layout.');
    $elements=$input['elements']??[];
    if (!is_array($elements)||!array_is_list($elements)) throw new InvalidArgumentException('Invalid component elements.');
    $out=[
        'direction'=>cms_component_enum('direction',$input['direction']??null,'column'),
        'align'=>cms_component_enum('align',$input['align']??null,'start'),
        'gap'=>cms_component_enum('gap',$input['gap']??null,'normal'),
        'elements'=>[]
    ];
    foreach($elements as $e) {
        if (!is_array($e)||array_diff(array_keys($e),['field','role','label_field','variant','color','size','icon','action']))
            throw new InvalidArgumentException('Invalid component element.');
        $key=cms_component_field($e['field']??null);
        $role=cms_component_enum('role',$e['role']??null,'text');
        $label=$e['label_field']??'';
        if ($label!=='') $label=cms_component_field($label);
        $action=cms_component_enum('action',$e['action']??null,'open');
        if ($role!=='button'&&$action!=='open') throw new InvalidArgumentException('Only buttons have actions.');
        if ($fields!==null) {
            if (!isset($fields[$key])||!cms_component_role_allowed($fields[$key],$role,$action))
                throw new InvalidArgumentException('Incompatible or nonpublic component field.');
            if ($label!==''&&(!in_array($fields[$label]??null,['text','textarea'],true)
                ||!in_array($role,['button','image'],true)||$fields[$key]==='references'))
                throw new InvalidArgumentException('Invalid component label field.');
        }
        $out['elements'][]=[
            'field'=>$key,'role'=>$role,'label_field'=>$label,
            'variant'=>cms_component_enum('variant',$e['variant']??null,'primary'),
            'color'=>cms_component_color($e['color']??''),
            'size'=>cms_component_enum('size',$e['size']??null,'normal'),
            'icon'=>cms_component_enum('icon',$e['icon']??null,'none'),'action'=>$action
        ];
    }
    return $out;
}
function cms_component_overrides(array $config): array {
    $out=[];
    foreach(['direction','align','gap','variant','size','color'] as $k) {
        $v=$config['component_'.$k]??'';
        $out['component_'.$k]=$v===''?'':($k==='color'?cms_component_color($v):cms_component_enum($k,$v,''));
    }
    return $out;
}
// Input fields have already passed the ordinary content ACL and resolver.
function cms_component_project(array $layout,array $fields,array $config=[]): array {
    $layout=cms_component_layout($layout);
    $override=cms_component_overrides($config);
    $nodes=[];
    foreach($layout['elements'] as $e) {
        $f=$fields[$e['field']]??null;
        if (!$f||!cms_component_role_allowed($f['field_type'],$e['role'],$e['action'])) continue;
        $label=$f['title']??'';
        if ($e['label_field']!=='') {
            $caption=$fields[$e['label_field']]??null;
            if (!$caption||!in_array($caption['field_type'],['text','textarea'],true)
                ||trim($caption['value'])===''||$f['field_type']==='references') continue;
            $label=$caption['value'];
        }
        $style=[];
        foreach(['variant','color','size'] as $k) $style[$k]=$override['component_'.$k]!==''?$override['component_'.$k]:$e[$k];
        $style['contrast']=cms_component_contrast($style['color']);
        $node=['role'=>$e['role'],'icon'=>$e['icon'],'action'=>$e['action'],'label'=>$label]+$style;
        if ($e['role']==='button') {
            $links=$f['links']??(isset($f['href'])?[['href'=>$f['href'],'title'=>$f['field_type']==='reference'&&$e['label_field']===''?$f['value']:$label]]:[]);
            foreach($links as $link) {
                if (!is_string($link['href']??null)||$link['href']===''||!is_string($link['title']??null)||trim($link['title'])==='') continue;
                $nodes[]=$node+['href'=>$link['href'],'text'=>$link['title']];
            }
        } elseif ($e['role']==='image') {
            if (isset($f['href'])&&$f['href']!=='') $nodes[]=$node+['href'=>$f['href']];
        } elseif (is_string($f['value']??null)&&$f['value']!=='') {
            $nodes[]=$node+['text'=>$f['value'],'boolean'=>$f['field_type']==='boolean'];
        }
    }
    foreach(['direction','align','gap'] as $k) if ($override['component_'.$k]!=='') $layout[$k]=$override['component_'.$k];
    return ['direction'=>$layout['direction'],'align'=>$layout['align'],'gap'=>$layout['gap'],'nodes'=>$nodes];
}
