<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public $withinTransaction=false;
 public function up():void {
  if(DB::getDriverName()==='sqlite') {
   if(DB::transactionLevel())throw new RuntimeException('Authority rebuild requires an outer-free migration');
   $ddl=DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name='labor_authorities'")->sql;
   $objects=DB::select("SELECT sql FROM sqlite_master WHERE tbl_name='labor_authorities' AND type IN ('index','trigger') AND sql IS NOT NULL");
   $seq=DB::table('sqlite_sequence')->where('name','labor_authorities')->value('seq');
   $columns=implode(',',array_map(fn($c)=>'"'.$c->name.'"',DB::select('PRAGMA table_info(labor_authorities)')));
   $ddl=preg_replace('/CREATE TABLE ["`]?labor_authorities["`]?/i','CREATE TABLE labor_authorities_rebuild',$ddl,1);
   $ddl=str_replace('expires_at datetime NOT NULL','expires_at datetime',$ddl);
   $ddl=str_replace('CHECK(expires_at>created_at)','CHECK(expires_at IS NULL OR expires_at>created_at)',$ddl);
   if(str_contains($ddl,'expires_at datetime NOT NULL'))throw new RuntimeException('Unexpected authority DDL');
   $ddl=str_replace('CHECK(user_id<>granted_by)',"origin_kind varchar(24) NOT NULL DEFAULT 'individual_legacy' CHECK(origin_kind IN ('individual_legacy','individual','profile_projection')), employment_id bigint, CHECK(user_id<>granted_by)",$ddl);
   $ddl=substr(rtrim($ddl),0,-1).", FOREIGN KEY(organization_id,employee_id,employment_id) REFERENCES employments(organization_id,employee_id,id))";
   DB::statement('PRAGMA foreign_keys=OFF');
   try { DB::transaction(function()use($ddl,$columns,$objects,$seq){DB::statement($ddl);DB::statement('INSERT INTO labor_authorities_rebuild ('.$columns.') SELECT '.$columns.' FROM labor_authorities');DB::statement('DROP TABLE labor_authorities');DB::statement('ALTER TABLE labor_authorities_rebuild RENAME TO labor_authorities');foreach($objects as $o)DB::unprepared($o->sql);if($seq!==null)DB::table('sqlite_sequence')->where('name','labor_authorities')->update(['seq'=>$seq]);if(DB::select('PRAGMA foreign_key_check'))throw new RuntimeException('Foreign key preservation failed');}); }
   finally {DB::statement('PRAGMA foreign_keys=ON');}
  } else {
   DB::transaction(function(){
    DB::statement('ALTER TABLE labor_authorities ALTER COLUMN expires_at DROP NOT NULL');
    foreach(DB::select("SELECT conname FROM pg_constraint WHERE conrelid='labor_authorities'::regclass AND contype='c' AND pg_get_constraintdef(oid) LIKE '%expires_at%'") as $c)DB::statement('ALTER TABLE labor_authorities DROP CONSTRAINT "'.str_replace('"','""',$c->conname).'"');
    DB::statement("ALTER TABLE labor_authorities ADD CONSTRAINT la_expiry CHECK(expires_at IS NULL OR expires_at>created_at), ADD COLUMN origin_kind varchar(24) NOT NULL DEFAULT 'individual_legacy' CHECK(origin_kind IN ('individual_legacy','individual','profile_projection')), ADD COLUMN employment_id bigint, ADD CONSTRAINT la_employment FOREIGN KEY(organization_id,employee_id,employment_id) REFERENCES employments(organization_id,employee_id,id)");
   });
  }
  DB::statement('CREATE INDEX la_employment_scope ON labor_authorities(organization_id,employment_id,user_id,capability)');
 }
 public function down():void {throw new RuntimeException('Use a compatible reader; authority evidence cannot be downgraded automatically.');}
};
