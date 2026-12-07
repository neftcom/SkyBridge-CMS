<?php
// SPDX-License-Identifier: MIT
// Private component of the single title index service.
trait CmsTitleIndexWriter {
    // Group publication by a bounded aggregate gram budget. A single
    // entry may use its existing MAX_GRAMS allowance; ordinary pages no
    // longer issue a separate DELETE/INSERT/verification/UPDATE per entry.
    private function refreshReservedInside(array $ids): array {
        $out=['indexed'=>0,'fallback'=>0];$batch=[];$gramsTotal=0;
        foreach($ids as $id) {
            $grams=$this->expected($id);$size=count($grams??[]);
            if($batch&&$gramsTotal+$size>8192) {
                $this->publishBatchInside($batch);$batch=[];$gramsTotal=0;
            }
            $batch[$id]=$grams;$gramsTotal+=$size;
            ++$out[$grams===null?'fallback':'indexed'];
        }
        if($batch) $this->publishBatchInside($batch);
        return $out;
    }
    private function publishBatchInside(array $batch): void {
        $ids=array_keys($batch);$in=implode(',',array_fill(0,count($ids),'?'));
        cms_query($this->db,'DELETE FROM core_title_index_state WHERE entry_id IN ('.$in.')',$ids);
        $states=[];$want=[];
        foreach($batch as $id=>$grams) if($grams!==null) {
            $states[]=[$id,'',count($grams)];$want[$id]=array_fill_keys($grams,true);
        }
        if(!$states) return;
        cms_insert_batches($this->db,'INSERT INTO core_title_index_state(entry_id,mark,gram_count) VALUES ',$states);
        // Keep only one SQL parameter-bounded posting batch in memory.
        $rows=[];
        foreach($batch as $id=>$grams) if($grams!==null) foreach($grams as $gram) {
            $rows[]=[$gram,$id];
            if(count($rows)===400) {
                cms_insert_batches($this->db,'INSERT INTO core_title_index_postings(gram,entry_id) VALUES ',$rows);
                $rows=[];
            }
        }
        if($rows) cms_insert_batches($this->db,'INSERT INTO core_title_index_postings(gram,entry_id) VALUES ',$rows);
        $ready=array_keys($want);$in=implode(',',array_fill(0,count($ready),'?'));
        $q=cms_query($this->db,'SELECT entry_id,gram FROM core_title_index_postings WHERE entry_id IN ('.$in.')',$ready);
        try {
            foreach($q as $r) {
                if(!isset($want[$r['entry_id']][$r['gram']])) throw new RuntimeException('Unexpected title projection posting.');
                unset($want[$r['entry_id']][$r['gram']]);
            }
        } finally {$q->closeCursor();}
        foreach($want as $missing) if($missing) throw new RuntimeException('Incomplete title projection posting set.');
        // All members are exact before any member becomes current.
        if(cms_query($this->db,"UPDATE core_title_index_state SET mark=? WHERE mark='' AND entry_id IN (".$in.')',[self::mark(),...$ready])->rowCount()!==count($ready))
            throw new RuntimeException('Title projection publication failed.');
    }
}
