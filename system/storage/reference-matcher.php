<?php
// Byte-exact multi-pattern search for conservative file-reference audits.
// This is an in-memory search index, not an authorization or storage index.
// Failure links retain overlapping and prefix matches without one complete
// source scan per path. Unicode is matched as the original UTF-8 bytes.
final class CmsFileReferenceMatcher {
    private array $edges=[[]],$fail=[0],$terminal=[[]],$output=[0];
    private string $initial='';
    private int $count=0;
    public function __construct(array $relatives) {
        foreach($relatives as $relative)
            if (!is_string($relative)||str_contains($relative,"\0")) throw new InvalidArgumentException('Invalid file search identity.');
        $relatives=array_values(array_unique($relatives));$this->count=count($relatives);
        foreach($relatives as $relative) {
            $patterns=['files/'.$relative,'media/'.$relative];
            if (str_contains($relative,'/')) $patterns[]=$relative;
            foreach($patterns as $pattern) {
                $node=0;
                for($i=0,$n=strlen($pattern);$i<$n;++$i) {
                    $byte=$pattern[$i];
                    if (!isset($this->edges[$node][$byte])) {
                        $child=count($this->edges);$this->edges[$node][$byte]=$child;
                        $this->edges[]=[];$this->terminal[]=[];$this->fail[]=0;$this->output[]=0;
                    }
                    $node=$this->edges[$node][$byte];
                }
                $this->terminal[$node][$relative]=true;
            }
        }
        $this->initial=implode('',array_keys($this->edges[0]));
        $queue=array_values($this->edges[0]);
        for($i=0;$i<count($queue);++$i) {
            $node=$queue[$i];
            foreach($this->edges[$node] as $byte=>$child) {
                $fallback=$this->fail[$node];
                while($fallback&&!isset($this->edges[$fallback][$byte])) $fallback=$this->fail[$fallback];
                $fallback=$this->edges[$fallback][$byte]??0;
                $this->fail[$child]=$fallback;
                $this->output[$child]=$this->terminal[$fallback]?$fallback:$this->output[$fallback];
                $queue[]=$child;
            }
        }
    }
    public function matches(string $text): array {
        if (!$this->count) return [];
        $node=0;$found=[];$seen=[];$n=strlen($text);
        for($i=0;$i<$n;) {
            // Skip bytes that cannot start a pattern in the native string
            // implementation. The remaining scan is linear in source bytes.
            if (!$node) {$i+=strcspn($text,$this->initial,$i);if ($i===$n) break;}
            $byte=$text[$i++];
            while($node&&!isset($this->edges[$node][$byte])) $node=$this->fail[$node];
            $node=$this->edges[$node][$byte]??0;
            $hit=$this->terminal[$node]?$node:$this->output[$node];
            // Each terminal/suffix chain is emitted at most once per source.
            while($hit&&!isset($seen[$hit])) {
                $seen[$hit]=true;$found+=$this->terminal[$hit];$hit=$this->output[$hit];
            }
            if (count($found)===$this->count) break;
        }
        return $found;
    }
}
