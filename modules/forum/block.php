<?php
require_once __DIR__.'/model.php';
return [
    'search'=>static function(PDO $db,array $block,string $kind): iterable {
        if (!in_array($kind,['all','forum'],true)) return;
        $board=$block['config']['board'];$size=cms_block_bounded_int($block['config']['size']??null,1,200,20);
        $sql="SELECT id,title,body,created_at FROM mod_forum__topics WHERE board_key=? AND state='public' ORDER BY id";
        foreach(cms_query($db,$sql,[$board]) as $t) yield ['kind'=>'forum','params'=>['ft'=>(int)$t['id']],
            'title'=>$t['title'],'text'=>$t['body'],'modified'=>(int)$t['created_at']];
        $sql="SELECT r.id,r.topic_id,t.title,r.body,r.created_at,row_number() OVER(PARTITION BY r.topic_id ORDER BY r.id) AS position
              FROM mod_forum__replies r JOIN mod_forum__topics t ON t.id=r.topic_id
              WHERE t.board_key=? AND t.state='public' AND r.state='public' ORDER BY r.topic_id,r.id";
        foreach(cms_query($db,$sql,[$board]) as $r) {
            $number=intdiv((int)$r['position']-1,$size)+1;$params=['ft'=>(int)$r['topic_id']];
            if ($number>1) $params['bp']=$number;
            yield ['kind'=>'forum','params'=>$params,'reply'=>(int)$r['id'],'title'=>$r['title'],
                'text'=>$r['body'],'modified'=>(int)$r['created_at']];
        }
    },
    'scope'=>static fn(array $c): string=>$c['board'],
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'board','label'=>cms_mt('forum','board'),'type'=>'text','default'=>'general','required'=>true],
        ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true],
        ['key'=>'moderate','label'=>cms_mt('forum','moderate'),'type'=>'checkbox','default'=>1]
    ],
    'validate'=>static function($c): array {
        if (!is_array($c)||!in_array($c['moderate']??'1',['0','1',0,1],true)) throw new InvalidArgumentException('Invalid settings.');
        return ['board'=>cms_block_slug($c['board']??null),'size'=>cms_block_bounded_int($c['size']??null,1,200,20),'moderate'=>(int)($c['moderate']??1),'title'=>cms_plain_text($c['title']??'',4096,true)];
    },
    'action'=>'cms_forum_submit',
    'model'=>static function(array $block,object $page): array {
        $c=$block['config'];$id=(int)$block['id'];$db=cms_forum_db();$path=sps_site_page_path($page->id);
        $topicId=filter_var($_GET['ft_'.$id]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
        [$topic,$rows]=cms_transaction($db,static function(PDO $db) use($c,$id,$topicId) {
            $topic=$topicId?cms_forum_topic($db,$c['board'],$topicId):null;
            if ($topic) $topic['date']=gmdate('Y-m-d H:i',(int)$topic['created_at']).' UTC';
            return [$topic,cms_forum_slice($db,$c['board'],$topic?(int)$topic['id']:0,cms_block_number($id),cms_block_bounded_int($c['size']??null,1,200,20))];
        });
        if (!$topic) foreach($rows['items'] as &$row) $row['href']=cms_block_url($path,$id,1,['ft_'.$id=>(int)$row['id']]);
        unset($row);
        $form=cms_block_form($block);
        return ['title'=>$c['title']!==''?$c['title']:cms_mt('forum','title'),'topic'=>$topic,'items'=>$rows['items'],'form'=>$form,
            'back'=>cms_block_url($path,$id,1,['ft_'.$id=>0]),'login'=>cms_local_path('/account.php',cms_locale())]
            +cms_block_pagination($path,$id,$rows['number'],$rows['pages'],['ft_'.$id=>$topic?(int)$topic['id']:0]);
    }
];
