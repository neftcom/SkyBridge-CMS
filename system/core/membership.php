<?php
// Internal relational lifecycle. Domain services authorize the operation and
// own the enclosing transaction, revision, audit and ownership policy.
final class CmsMembershipStore {
    private function __construct(private string $kind,private bool $retained) {}
    public static function coreProject(): self {return new self('project',false);}
    public static function coreChat(): self {return new self('chat',true);}
    public function changeInside(PDO $db,string $group,int $account,string $action,?int $inviter=null,int $cursor=0,string $role='member',?int $now=null,?callable $afterChange=null): bool {
        if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
        if ($group===''||$account<1||$cursor<0||!in_array($role,['owner','member'],true)||($now!==null&&$now<0))
            throw new InvalidArgumentException('Invalid membership identity or metadata.');
        $retained=$this->retained;
        if (in_array($action,['rejoin','reinvite'],true)&&!$retained||$action==='forget'&&$retained)
            throw new InvalidArgumentException('Unsupported membership transition.');
        if (in_array($action,['invite','reinvite'],true)&&($inviter===null||$inviter<1||$inviter===$account))
            throw new InvalidArgumentException('Invalid invitation source.');
        [$from,$next,$optional]=match($action) {
            'join'=>[[null],'active',false],
            'invite'=>[$retained?[null,'left','invited']:[null],'invited',$retained],
            'rejoin'=>[['left'],'active',false],
            'reinvite'=>[['left'],'invited',true],
            'accept'=>[['invited'],'active',false],
            'decline'=>[['invited'],$retained?'left':null,false],
            'leave'=>[$retained?['active']:['active','invited'],$retained?'left':null,false],
            'remove'=>[$retained?['active','invited','left']:['active','invited'],$retained?'left':null,$retained],
            'forget'=>[['active','invited'],null,true],
            default=>throw new InvalidArgumentException('Unknown membership transition.')
        };
        $table='core_group_memberships';$key=[$this->kind,$group,$account];
        $where='kind=? AND group_id=? AND account_id=?';
        $row=cms_query($db,'SELECT state'.($retained?',role':'')." FROM $table WHERE $where",$key)->fetch();
        $state=$row?$row['state']:null;
        if (!in_array($state,$from,true)||($retained&&$action==='remove'&&($row['role']??null)==='owner')) {
            if ($optional) return false;
            throw new DomainException('Membership transition unavailable.');
        }
        if ($next===null) {
            $q=cms_query($db,"DELETE FROM $table WHERE $where AND state=?",[...$key,$state]);
        } else {
            $fields=['state'=>$next];
            if ($next==='invited') $fields['invited_by']=$inviter;
            if ($retained) {
                $fields['role']=$next==='active'?$role:'member';
                if ($next!=='left') {$fields['visible_after']=$cursor;$fields['read_through']=$cursor;}
            } elseif ($next==='active') $fields['joined_at']=$now??time();
            if ($state===null) {
                $fields=['kind'=>$this->kind,'group_id'=>$group,'account_id'=>$account]+$fields;
                $columns=implode(',',array_keys($fields));$params=implode(',',array_fill(0,count($fields),'?'));
                $q=cms_query($db,"INSERT INTO $table($columns) VALUES($params)",array_values($fields));
            } else {
                $set=implode(',',array_map(static fn(string $column)=>$column.'=?',array_keys($fields)));
                $set.=',revision=revision+1';
                $q=cms_query($db,"UPDATE $table SET $set WHERE $where AND state=?",[...array_values($fields),...$key,$state]);
            }
        }
        if ($q->rowCount()!==1) throw new DomainException('Membership changed.');
        // The trusted domain hook observes a real state transition, inside the
        // same transaction. It can revoke dependent work without a second read.
        if ($afterChange!==null&&$state!==$next) $afterChange($db,$group,$account,$state,$next);
        return true;
    }
    private function retainedIdentity(string $group,?int $account=null): void {
        if (!$this->retained||$group===''||($account!==null&&$account<1))
            throw new InvalidArgumentException('Invalid retained membership identity.');
    }
    public function activeOwner(PDO $db,string $group): ?int {
        $this->retainedIdentity($group);
        $row=cms_query($db,"SELECT account_id FROM core_group_memberships WHERE kind='chat' AND group_id=? AND state='active' AND role='owner'",[$group])->fetchColumn();
        return $row===false?null:(int)$row;
    }
    // Domain policy decides whether automatic succession or explicit claim
    // is allowed. Only active membership in this scope can be promoted.
    public function promoteOwnerInside(PDO $db,string $group,?int $account=null,?int $retire=null): bool {
        if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
        $this->retainedIdentity($group,$account);
        if ($retire!==null&&($account===null||$retire<1||$retire===$account)) throw new InvalidArgumentException('Invalid owner transition.');
        $table='core_group_memberships';$scope="kind='chat' AND group_id";
        if ($account!==null&&!cms_query($db,"SELECT 1 FROM $table WHERE $scope=? AND account_id=? AND state='active'",[$group,$account])->fetchColumn())
            throw new DomainException('Membership transition unavailable.');
        if ($retire!==null&&cms_query($db,"UPDATE $table SET role='member',revision=revision+1 WHERE $scope=? AND account_id=? AND state='active' AND role='owner'",[$group,$retire])->rowCount()!==1)
            throw new DomainException('Membership changed.');
        $candidate=$account===null?"(SELECT account_id FROM $table WHERE $scope=? AND state='active' ORDER BY account_id LIMIT 1)":'?';
        return cms_query($db,"UPDATE $table SET role='owner',revision=revision+1 WHERE $scope=? AND account_id=$candidate AND state='active'
            AND NOT EXISTS(SELECT 1 FROM $table WHERE $scope=? AND state='active' AND role='owner')",[$group,$account??$group,$group])->rowCount()===1;
    }
    public function advanceReadInside(PDO $db,string $group,int $account,int $through): void {
        if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
        $this->retainedIdentity($group,$account);
        if ($through<1||cms_query($db,"UPDATE core_group_memberships SET read_through=CASE WHEN read_through>=? THEN read_through ELSE ? END WHERE kind='chat' AND group_id=? AND account_id=? AND state='active' AND visible_after<?",[$through,$through,$group,$account,$through])->rowCount()!==1)
            throw new DomainException('Membership or cursor unavailable.');
    }
}

// Core group persistence. Domain callers own authorization, delegation and events.
// A chat scope contains no title or timestamps duplicated from the conversation.
function cms_group_chat_create_inside(PDO $db,string $id,?int $privateAccount): void {
    if (!$db->inTransaction()) throw new LogicException('Chat group transaction required.');
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)||($privateAccount!==null&&$privateAccount<1)) throw new InvalidArgumentException('Invalid chat scope.');
    cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,chat_account_id) VALUES('chat',?,'',?)",[$id,$privateAccount]);
}
function cms_group_chat_remove_inside(PDO $db,string $id,int $privateAccount): void {
    if (!$db->inTransaction()) throw new LogicException('Chat group transaction required.');
    if (cms_query($db,"DELETE FROM core_group_records WHERE kind='chat' AND group_id=? AND chat_account_id=?",[$id,$privateAccount])->rowCount()!==1)
        throw new DomainException('Private chat scope unavailable.');
}
function cms_group_record_create_inside(PDO $db,string $kind,string $id,string $title,int $quota=0,?int $owner=null,string $visibility='private',int $created=0): void {
    if (!$db->inTransaction()) throw new LogicException('Group transaction required.');
    if (!in_array($kind,['site','project'],true)) throw new InvalidArgumentException('Invalid group kind.');
    cms_query($db,'INSERT INTO core_group_records(kind,group_id,title,quota_bytes,owner_account_id,visibility,created_at) VALUES(?,?,?,?,?,?,?)',[$kind,$id,$title,$quota,$owner,$visibility,$created]);
}
function cms_group_record_update_inside(PDO $db,string $kind,string $id,array $fields,?int $revision=null,bool $bump=false,?string $state=null,?int $owner=null): void {
    if (!$db->inTransaction()) throw new LogicException('Group transaction required.');
    $allowed=match($kind) {'site'=>['title','quota_bytes'],'project'=>['title','visibility','owner_account_id','state'],default=>throw new InvalidArgumentException('Invalid group kind.')};
    if (array_diff(array_keys($fields),$allowed)||(!$fields&&!$bump)||($revision!==null&&($revision<1||$revision===PHP_INT_MAX)))
        throw new InvalidArgumentException('Invalid group update.');
    $set=array_map(static fn(string $column)=>$column.'=?',array_keys($fields));
    if ($bump) $set[]='revision=revision+1';
    $where='kind=? AND group_id=?';$args=[...array_values($fields),$kind,$id];
    if ($revision!==null) {$where.=' AND revision=?';$args[]=$revision;}
    if ($state!==null) {$where.=' AND state=?';$args[]=$state;}
    if ($owner!==null) {$where.=' AND owner_account_id=?';$args[]=$owner;}
    if (cms_query($db,'UPDATE core_group_records SET '.implode(',',$set).' WHERE '.$where,$args)->rowCount()!==1)
        throw new DomainException('Group changed or unavailable.');
}
// CAS for an ownerless archive, kept in the same group writer.
function cms_group_project_recover_owner_inside(PDO $db,string $group,int $revision,int $target): void {
    if (!$db->inTransaction()||$revision<1||$revision===PHP_INT_MAX||$target<1)
        throw new LogicException('Invalid group recovery transaction.');
    if (cms_query($db,"UPDATE core_group_records SET owner_account_id=? WHERE kind='project' AND group_id=? AND state='archived'
        AND owner_account_id IS NULL AND revision=? AND EXISTS(SELECT 1 FROM core_group_memberships m
            WHERE m.kind='project' AND m.group_id=core_group_records.group_id AND m.account_id=? AND m.state='active')",
        [$target,$group,$revision,$target])->rowCount()!==1) throw new DomainException('Ownerless archive or active recipient unavailable.');
}
function cms_group_record_delete_inside(PDO $db,string $kind,string $id,int $revision): void {
    if (!$db->inTransaction()) throw new LogicException('Group transaction required.');
    if (!in_array($kind,['site','project'],true)) throw new InvalidArgumentException('Invalid group kind.');
    if (cms_query($db,'DELETE FROM core_group_records WHERE kind=? AND group_id=? AND revision=?',[$kind,$id,$revision])->rowCount()!==1)
        throw new DomainException('Group changed or unavailable.');
}
function cms_project_member_revision_inside(PDO $db,string $group,int $account): void {
    if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
    if (cms_query($db,"UPDATE core_group_memberships SET revision=revision+1 WHERE kind='project' AND group_id=? AND account_id=?",[$group,$account])->rowCount()!==1)
        throw new DomainException('Membership changed.');
}
function cms_project_member_inviter_revoke_inside(PDO $db,string $group,int $account): void {
    if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
    cms_query($db,"UPDATE core_group_memberships SET invited_by=NULL,revision=revision+1 WHERE kind='project' AND group_id=? AND invited_by=?",[$group,$account]);
}
// Site membership reconciliation shares the generic ACL delta and batches.
function cms_site_membership_delta_inside(PDO $db,array $removed,array $added): void {
    if (!$db->inTransaction()) throw new LogicException('Membership transaction required.');
    foreach(array_chunk($removed,400) as $batch) {
        $tuples=cms_database_values(count($batch),['int','string']);
        cms_query($db,"DELETE FROM core_group_memberships WHERE kind='site' AND (account_id,group_id) IN (VALUES $tuples)",array_merge(...$batch));
    }
    $rows=[];foreach($added as [$account,$group]) $rows[]=['site',$group,$account];
    cms_insert_batches($db,'INSERT INTO core_group_memberships(kind,group_id,account_id) VALUES',$rows);
}
