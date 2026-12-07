<?php
// SPDX-License-Identifier: MIT
// Private request-owned sorted runs. No site connection or persistent index.
final class CmsSearchSortRuns {
    private array $batch=[],$runs=[];
    private int $bytes=0;
    private bool $finished=false;
    public function __construct(private Closure $compare) {}
    public static function temporary() {
        $mask=umask(0077);
        try {$file=@tmpfile();} finally {umask($mask);}
        if($file===false) throw new RuntimeException('Search temporary storage unavailable.');
        if((fstat($file)['mode']&0077)!==0) {fclose($file);throw new RuntimeException('Search temporary storage is not private.');}
        return $file;
    }
    public static function write($file,string $line): void {
        for($offset=0,$length=strlen($line);$offset<$length;) {
            $n=@fwrite($file,substr($line,$offset));
            if(!$n) throw new RuntimeException('Search temporary write failed.');
            $offset+=$n;
        }
    }
    public static function seek($file,int $offset=0): void {
        if(fseek($file,$offset)!==0) throw new RuntimeException('Search temporary seek failed.');
    }
    public static function position($file): int {
        $at=ftell($file);if($at===false) throw new RuntimeException('Search temporary position failed.');
        return $at;
    }
    public static function line($file): ?string {
        $line=fgets($file);
        if($line===false) {
            if(!feof($file)) throw new RuntimeException('Search temporary read failed.');
            return null;
        }
        if(!str_ends_with($line,"\n")) throw new RuntimeException('Incomplete search temporary record.');
        return $line;
    }
    public static function read($file): ?array {
        $line=self::line($file);
        return $line===null?null:[json_decode($line,true,40,JSON_THROW_ON_ERROR),$line];
    }
    public function add(array $row,?string $line=null): void {
        if($this->finished) throw new LogicException('Search sort already finished.');
        $line??=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
        $this->batch[]=[$row,$line];$this->bytes+=strlen($line);
        if(count($this->batch)>=512||$this->bytes>=1048576) $this->flush();
    }
    private function merge($a,$b) {
        $out=self::temporary();
        try {
            self::seek($a);self::seek($b);$left=self::read($a);$right=self::read($b);
            while($left!==null||$right!==null) {
                if($right===null||($left!==null&&($this->compare)($left[0],$right[0])<=0)) {
                    self::write($out,$left[1]);$left=self::read($a);
                } else {self::write($out,$right[1]);$right=self::read($b);}
            }
            self::seek($out);return $out;
        } catch(Throwable $e) {fclose($out);throw $e;}
        finally {fclose($a);fclose($b);}
    }
    private function flush(): void {
        if(!$this->batch) return;
        usort($this->batch,fn($a,$b)=>($this->compare)($a[0],$b[0]));
        $file=self::temporary();
        try {foreach($this->batch as [, $line]) self::write($file,$line);}
        catch(Throwable $e) {fclose($file);throw $e;}
        $this->batch=[];$this->bytes=0;
        // Binary merge levels keep at most logarithmically many open runs.
        for($level=0;isset($this->runs[$level]);++$level) {
            $other=$this->runs[$level];unset($this->runs[$level]);
            $file=$this->merge($other,$file);
        }
        $this->runs[$level]=$file;
    }
    public function finish() {
        if($this->finished) throw new LogicException('Search sort already finished.');
        $this->flush();$this->finished=true;$file=null;
        ksort($this->runs,SORT_NUMERIC);
        foreach(array_keys($this->runs) as $level) {
            $next=$this->runs[$level];unset($this->runs[$level]);
            $file=$file===null?$next:$this->merge($file,$next);
        }
        $file??=self::temporary();
        try {self::seek($file);return $file;} catch(Throwable $e) {fclose($file);throw $e;}
    }
    public function __destruct() {foreach($this->runs as $file) fclose($file);}
}
