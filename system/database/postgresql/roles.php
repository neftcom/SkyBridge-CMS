<?php
// SPDX-License-Identifier: MIT
// Candidate PostgreSQL privilege boundary. Application ACLs remain mandatory:
// the runtime role serves trusted core/module code, not individual site users.
require_once __DIR__.'/schema.php';

function cms_pg_identifier(string $name): string {
    if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/D',$name))
        throw new InvalidArgumentException('Invalid PostgreSQL identifier.');
    return '"'.$name.'"';
}
function cms_pg_fixture_owner_inside(PDO $db): void {
    cms_pg_schema_transaction($db);
    if(PHP_SAPI!=='cli'||$db->query("SELECT current_database() IN ('cms_adapter_fixture','cms_adapter_fixture_candidate')
        AND inet_server_addr() IS NULL AND session_user=current_user
        AND NOT pg_is_in_recovery() AND EXISTS(SELECT 1 FROM pg_database WHERE datname=current_database()
        AND pg_get_userbyid(datdba)=current_user)")->fetchColumn()!==true)
        throw new DomainException('Disposable local schema qualification database required.');
}
final class CmsPostgresqlRoles {
    private const READ_ONLY=['core_module_schema','core_module_migrations','core_module_objects','core_schema_migrations','core_database_updates'];
    public function __construct(public readonly string $owner,public readonly string $runtime) {
        cms_pg_identifier($owner);cms_pg_identifier($runtime);
        if($owner===$runtime||str_starts_with(strtolower($owner),'pg_')||str_starts_with(strtolower($runtime),'pg_'))
            throw new InvalidArgumentException('Distinct PostgreSQL roles required.');
    }
    public function identity(): array {return ['owner'=>$this->owner,'runtime'=>$this->runtime];}
    private function roleInside(PDO $db,string $role): void {
        $r=cms_query($db,"SELECT rolcanlogin,rolsuper,rolcreaterole,rolcreatedb,rolreplication,rolbypassrls,
            EXISTS(SELECT 1 FROM pg_catalog.pg_auth_members m WHERE m.member=r.oid) AS membership
            FROM pg_catalog.pg_roles r WHERE rolname=?",[$role])->fetch();
        // No inherited or SET ROLE escalation through a group or predefined
        // role is permitted in this candidate. DB owner is a separate login.
        if(!$r||$r['rolcanlogin']!==true||in_array(true,array_slice($r,1),true))
            throw new DomainException('PostgreSQL role is not restricted.');
    }
    private function checkRolesInside(PDO $db): void {
        cms_pg_schema_transaction($db);
        $this->roleInside($db,$this->owner);$this->roleInside($db,$this->runtime);
        $r=$db->query("SELECT pg_get_userbyid(datdba) AS owner FROM pg_catalog.pg_database WHERE datname=current_database()")->fetchColumn();
        if($r!==$this->owner) throw new DomainException('Unexpected PostgreSQL database owner.');
    }
    public function requireOwnerInside(PDO $db,string $database): void {
        if(PHP_SAPI!=='cli'||in_array(strtolower($database),['postgres','template0','template1'],true))
            throw new DomainException('A dedicated PostgreSQL installation database is required.');
        $this->checkRolesInside($db);
        if(cms_query($db,'SELECT current_database()=? AND current_user=? AND session_user=current_user
            AND NOT pg_is_in_recovery() AND pg_my_temp_schema()=0',[$database,$this->owner])->fetchColumn()!==true)
            throw new DomainException('PostgreSQL installation identity differs.');
    }
    private function allowed(string $relation,string $kind): array {
        if($kind==='v'||in_array($relation,self::READ_ONLY,true)) return ['SELECT'];
        if($relation==='core_operation_events') return ['SELECT','INSERT'];
        if($relation==='core_write_scopes') return ['SELECT','UPDATE'];
        return ['SELECT','INSERT','UPDATE','DELETE'];
    }
    // Native metadata is used only for the already-built, trusted fixture.
    // No names or SQL are taken from a request, backup or receipt.
    public function applyFixtureInside(PDO $db): void {
        cms_pg_fixture_owner_inside($db);
        $this->grantInside($db);
    }
    public function applyFreshInside(PDO $db,string $database): void {
        $this->requireOwnerInside($db,$database);
        $this->grantInside($db);
    }
    private function grantInside(PDO $db): void {
        $this->checkRolesInside($db);
        if($db->query('SELECT current_user')->fetchColumn()!==$this->owner)
            throw new DomainException('Migration owner required.');
        $r=cms_pg_identifier($this->runtime);
        $db->exec("REVOKE ALL ON SCHEMA cms_site FROM PUBLIC,$r; GRANT USAGE ON SCHEMA cms_site TO $r;
            REVOKE ALL ON ALL TABLES IN SCHEMA cms_site FROM PUBLIC,$r;
            REVOKE ALL ON ALL SEQUENCES IN SCHEMA cms_site FROM PUBLIC,$r;
            REVOKE ALL ON ALL FUNCTIONS IN SCHEMA cms_site FROM PUBLIC,$r;
            GRANT USAGE ON ALL SEQUENCES IN SCHEMA cms_site TO $r;
            GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA cms_site TO $r");
        foreach($db->query("SELECT c.relname,c.relkind FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','v') ORDER BY c.relname") as $row) {
            $name=cms_pg_identifier($row['relname']);$priv=implode(',',$this->allowed($row['relname'],$row['relkind']));
            $db->exec("GRANT $priv ON cms_site.$name TO $r");
        }
        $this->verifyInside($db,false);
    }
    public function verifyInside(PDO $db,bool $runtimeConnection=true): void {
        $this->checkRolesInside($db);
        $r=cms_query($db,"SELECT current_user AS current_role,session_user AS session_role,
            has_database_privilege(?,current_database(),'CONNECT') AS can_connect,
            has_database_privilege(?,current_database(),'CREATE') AS can_create,
            has_database_privilege(?,current_database(),'TEMP') AS can_temp,
            has_schema_privilege(?,'cms_site','USAGE') AS can_use,
            has_schema_privilege(?,'cms_site','CREATE') AS can_ddl,
            pg_get_userbyid(nspowner) AS schema_owner
            FROM pg_catalog.pg_namespace WHERE nspname='cms_site'",array_fill(0,5,$this->runtime))->fetch();
        $expected=$runtimeConnection?$this->runtime:$this->owner;
        if(!$r||$r['current_role']!==$expected||$r['session_role']!==$expected||$r['schema_owner']!==$this->owner||
            $r['can_connect']!==true||$r['can_use']!==true||$r['can_create']||$r['can_temp']||$r['can_ddl'])
            throw new DomainException('PostgreSQL runtime privilege boundary mismatch.');
        if(cms_query($db,"SELECT has_parameter_privilege(CAST(? AS NAME),'session_replication_role','SET')",[$this->runtime])->fetchColumn()!==false)
            throw new DomainException('Runtime has trigger bypass authority.');
        // Any other writable schema permits name shadowing or independent DDL.
        if(cms_query($db,"SELECT 1 FROM pg_catalog.pg_namespace n WHERE has_schema_privilege(?,n.oid,'CREATE') LIMIT 1",[$this->runtime])->fetchColumn()!==false)
            throw new DomainException('Runtime has schema creation authority.');
        $sql="SELECT c.relname,c.relkind,pg_get_userbyid(c.relowner) AS owner,p.privilege,
            CASE WHEN c.relkind='S' THEN has_sequence_privilege(CAST(? AS NAME),c.oid,p.privilege)
                ELSE has_table_privilege(CAST(? AS NAME),c.oid,p.privilege) END AS granted
            FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            CROSS JOIN LATERAL unnest(CASE WHEN c.relkind='S' THEN ARRAY['USAGE','SELECT','UPDATE','USAGE WITH GRANT OPTION']
                ELSE ARRAY['SELECT','INSERT','UPDATE','DELETE','TRUNCATE','REFERENCES','TRIGGER','SELECT WITH GRANT OPTION','INSERT WITH GRANT OPTION','UPDATE WITH GRANT OPTION','DELETE WITH GRANT OPTION'] END) AS p(privilege)
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','v','S')";
        foreach(cms_query($db,$sql,[$this->runtime,$this->runtime]) as $row) {
            $allowed=$row['relkind']==='S'?['USAGE']:$this->allowed($row['relname'],$row['relkind']);
            if($row['owner']!==$this->owner||$row['granted']!==in_array($row['privilege'],$allowed,true))
                throw new DomainException('PostgreSQL runtime object privilege mismatch.');
        }
        if((int)$db->query('SHOW server_version_num')->fetchColumn()>=170000&&
            cms_query($db,"SELECT 1 FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
                WHERE n.nspname='cms_site' AND c.relkind='r' AND has_table_privilege(CAST(? AS NAME),c.oid,'MAINTAIN') LIMIT 1",[$this->runtime])->fetchColumn()!==false)
            throw new DomainException('Runtime has relation maintenance authority.');
        // Column ACLs can bypass otherwise denied relation privileges. No
        // candidate grants are column-local, even for read-only metadata.
        if($db->query("SELECT 1 FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid=a.attrelid
            JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='cms_site' AND a.attacl IS NOT NULL LIMIT 1")->fetchColumn()!==false)
            throw new DomainException('Unexpected physical column grant.');
        foreach(cms_query($db,"SELECT pg_get_userbyid(p.proowner) AS owner,p.prosecdef,
            has_function_privilege(?,p.oid,'EXECUTE') AS can_execute,
            has_function_privilege(?,p.oid,'EXECUTE WITH GRANT OPTION') AS can_grant
            FROM pg_catalog.pg_proc p JOIN pg_catalog.pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname='cms_site'",[$this->runtime,$this->runtime]) as $p)
            if($p['owner']!==$this->owner||$p['prosecdef']||!$p['can_execute']||$p['can_grant'])
                throw new DomainException('Unexpected physical function privilege.');
    }
}
