<?php
// Test-only adapter: execute generated read SQL against a Python SQLite fixture.
// This does not bypass the production PDO/SQLite version gate.
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-query.php';
require_once dirname(__DIR__).'/system/core/content-media.php';
require_once dirname(__DIR__).'/system/core/content-block.php';
define('DR',dirname(__DIR__));
$_GET['lang']='de';
class LocationFixturePDO extends PDO {
    public function __construct() {}
    public function inTransaction(): bool {return true;}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new LocationFixtureStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
}
class LocationFixtureStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);echo json_encode(['sql'=>$this->sql,'args'=>array_values($this->args)],JSON_THROW_ON_ERROR)."\n";flush();
        $this->rows=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[$args[0]??0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class LocationNativePDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $this->queries[]=[$query,[]];return parent::prepare($query,$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queries[]=[$query,[]];return parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
$request=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
$primary='https://primary.example.test';
$GLOBALS['cms_host']=['primary'=>$request['host']==='','origin'=>$request['host']?:$primary,'primary_origin'=>$primary,
    'primary_home_slug'=>'primary-home'];
// Simulate the alias homepage override in index.php.
$GLOBALS['Config']=(object)['indexPage'=>$request['host']===''?'primary-home':'alias-home'];
function fixture_locations(PDO $db,array $args): array {
    $rows=cms_content_public_locations($db,...$args);
    foreach($rows as $id=>&$row) $row['href']=cms_content_location_href($row,$id,$args[1]);
    unset($row);return $rows;
}
function fixture_route(PDO $db,string $href): ?string {
    require_once dirname(__DIR__).'/system/request-core.php';
    $url=parse_url($href);$host=isset($url['host'])?($url['scheme'].'://'.$url['host']):cms_current_origin();
    $key=$host===$GLOBALS['cms_host']['primary_origin']?'':$host;
    $path=$url['path']??'/';
    if ($section=cms_site_section_resolve($db,$path,$key)) return $section['page_uid'];
    $home=$key===''?'primary-home':'alias-home';
    $route=sps_request_page_parts($path.(!empty($url['query'])?'?'.$url['query']:''),1,$home);
    if (!$route||cms_request_page_status($route,$path,$home,1)===404) return null;
    $uid=cms_query($db,'SELECT uid FROM core_pages WHERE slug=?',[$route['parts'][1]])->fetchColumn();
    return $uid===false?null:$uid;
}
// Reference scalar read, preserving the live visibility/ancestor checks.
function fixture_media_single(PDO $db,array $ids,?int $actor): array {
    $out=[];
    foreach($ids as $id) {
        $entry=cms_content_object($db,$id);
        if (!$entry) continue;
        $visible=$entry['thread_id']===null?cms_content_public_location($db,$id,null,false,$actor)!==null:
            ($entry['state']==='published'&&cms_query($db,cms_content_parent_visible_sql(),[$entry['reply_no'],$entry['thread_id'],$entry['thread_id']])->fetchColumn()==1&&cms_content_public_location($db,$entry['thread_id'],null,false,$actor,true)!==null);
        if ($visible) $out[$id]=cms_content_current_media($db,$entry,dirname(__DIR__),true);
    }
    return $out;
}
try {
    if (isset($request['native_db'])) {
        if (!cms_sqlite_supported(cms_sqlite_version())) throw new RuntimeException('Target PDO SQLite required.');
        $db=new LocationNativePDO('sqlite:'.$request['native_db'],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
        $db->exec('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF; PRAGMA query_only=ON');
    } else $db=new LocationFixturePDO();
    $out=match($request['mode']) {
        'scope'=>cms_content_selection_scope($request['args'][0]),
        'location'=>cms_content_public_locations($db,...$request['args']),
        'single'=>cms_content_public_location($db,...$request['args']),
        'links'=>fixture_locations($db,$request['args']),
        'projection'=>cms_content_display_fields_many($db,...$request['args']),
        'route'=>fixture_route($db,...$request['args']),
        'placements'=>array_values(cms_content_public_placements($db,...$request['args'])),
        'placements-single'=>array_values(array_filter(array_map(static fn($id)=>cms_content_public_placement($db,$id,$request['args'][1]),$request['args'][0]))),
        'page-entries'=>cms_content_page_entries_many($db,...$request['args']),
        'page-entries-single'=>array_filter(array_combine($request['args'][0],array_map(static fn($uid)=>cms_content_page_entry($db,$uid,$request['args'][1],$request['args'][2]),$request['args'][0]))),
        'media'=>cms_content_visible_media_many($db,$request['args'][0],dirname(__DIR__),$request['args'][1]),
        'media-single'=>fixture_media_single($db,...$request['args']),
        'discussion'=>cms_content_discussion_page($db,...$request['args']),
        'content-page'=>cms_content_page($db,...$request['args']),
        'sort-field'=>cms_content_sort_field($db,cms_content_selection($request['args'][0])),
        'group-defined'=>cms_content_group_defined($db,...$request['args']),
        'search'=>iterator_to_array(cms_content_block_contract()['search']($db,['config'=>$request['args'][0]],'core-content')),
        'marks'=>cms_media_marks(DR,$request['args'][0],$db),
        default=>throw new InvalidArgumentException('Unknown test operation.')
    };
    echo json_encode(['result'=>$out]+($db instanceof LocationNativePDO?['queries'=>$db->queries]:[]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
} catch(InvalidArgumentException $e) {echo json_encode(['rejected'=>true],JSON_THROW_ON_ERROR)."\n";}
