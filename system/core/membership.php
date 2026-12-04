<?php
// Internal relational lifecycle. Domain services authorize the operation and
// own the enclosing transaction, revision, audit and ownership policy.
final class CmsMembershipStore {
    private function __construct(private string $table,private string $scope,private bool $retained) {}
    public static function coreProject(): self {return new self('core_project_members','group_id',false);}
    public static function moduleRetained(string $table,string $scope): self {
        if (!preg_match('/^mod_[a-z][a-z0-9_]*__[a-z][a-z0-9_]*$/D',$table)||
            !preg_match('/^[a-z][a-z0-9_]*$/D',$scope)||in_array($scope,['account_id','state','role','invited_by','visible_after','read_through'],true))
            throw new InvalidArgumentException('Invalid membership storage.');
        return new self($table,$scope,true);
    }
    public function changeInside(PDO $db,string $group,int $account,string $action,?int $inviter=null,int $cursor=0,string $role='member',?int $now=null): bool {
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
        $table=$this->table;$scope=$this->scope;$key=[$group,$account];
        $where="$scope=? AND account_id=?";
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
                $fields=[$scope=>$group,'account_id'=>$account]+$fields;
                $columns=implode(',',array_keys($fields));$params=implode(',',array_fill(0,count($fields),'?'));
                $q=cms_query($db,"INSERT INTO $table($columns) VALUES($params)",array_values($fields));
            } else {
                $set=implode(',',array_map(static fn(string $column)=>$column.'=?',array_keys($fields)));
                if (!$retained) $set.=',revision=revision+1';
                $q=cms_query($db,"UPDATE $table SET $set WHERE $where AND state=?",[...array_values($fields),...$key,$state]);
            }
        }
        if ($q->rowCount()!==1) throw new DomainException('Membership changed.');
        return true;
    }
}
