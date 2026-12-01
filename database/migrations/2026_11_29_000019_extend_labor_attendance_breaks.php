<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
 public $withinTransaction=false;
 public function up():void {
  if(DB::getDriverName()==='pgsql'){
   DB::transaction(function(){
   DB::statement("ALTER TABLE labor_attendance_commands ALTER COLUMN kind TYPE varchar(16)");
   DB::statement("ALTER TABLE labor_attendance_commands DROP CONSTRAINT labor_attendance_commands_kind_check");
   DB::statement("ALTER TABLE labor_attendance_commands ADD CONSTRAINT labor_attendance_commands_kind_check CHECK(kind IN ('entry','break_start','break_end','exit'))");
   DB::statement('CREATE UNIQUE INDEX lac_employment_command ON labor_attendance_commands(organization_id,employment_id,id)');
   DB::statement("ALTER TABLE labor_attendance_streams ADD COLUMN break_command_id bigint, ADD CONSTRAINT las_break_requires_entry CHECK(break_command_id IS NULL OR open_command_id IS NOT NULL), ADD CONSTRAINT las_break_command_fk FOREIGN KEY(organization_id,employment_id,break_command_id) REFERENCES labor_attendance_commands(organization_id,employment_id,id)");
   });
   return;
  }
  if(DB::getDriverName()!=='sqlite')throw new RuntimeException('Unsupported attendance database.');
  // SQLite cannot ALTER a CHECK/table FK. Rebuild atomically, retaining original
  // IDs, every column, explicit indexes/triggers and references from other tables.
  if(DB::transactionLevel()!==0)throw new RuntimeException('SQLite schema rebuild requires its own transaction.');
  $foreignKeys=(int)DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
  DB::statement('PRAGMA foreign_keys=OFF');
  try {
   if((int)DB::selectOne('PRAGMA foreign_keys')->foreign_keys!==0)throw new RuntimeException('Cannot isolate SQLite schema rebuild.');
   DB::transaction(function(){
   $sql=DB::table('sqlite_master')->where('type','table')->where('name','labor_attendance_commands')->value('sql');
   $old="kind varchar(8) NOT NULL CHECK(kind IN ('entry','exit'))";
   if(substr_count($sql,$old)!==1)throw new RuntimeException('Unexpected attendance schema; refusing rewrite.');
   $sql=str_replace($old,"kind varchar(16) NOT NULL CHECK(kind IN ('entry','break_start','break_end','exit'))",$sql);
   $this->rebuild('labor_attendance_commands',$sql);
   DB::statement('CREATE UNIQUE INDEX lac_employment_command ON labor_attendance_commands(organization_id,employment_id,id)');
   $sql=DB::table('sqlite_master')->where('type','table')->where('name','labor_attendance_streams')->value('sql');
   $sql=str_replace('open_command_id bigint,','open_command_id bigint, break_command_id bigint,',$sql);
   $sql=substr(rtrim($sql),0,-1).', CONSTRAINT las_break_requires_entry CHECK(break_command_id IS NULL OR open_command_id IS NOT NULL), CONSTRAINT las_break_command_fk FOREIGN KEY(organization_id,employment_id,break_command_id) REFERENCES labor_attendance_commands(organization_id,employment_id,id))';
   $this->rebuild('labor_attendance_streams',$sql);
   if(DB::select('PRAGMA foreign_key_check'))throw new RuntimeException('Attendance foreign key integrity failed.');
   });
  }finally{DB::statement('PRAGMA foreign_keys='.($foreignKeys?'ON':'OFF'));}
 }
 private function rebuild(string $table,string $sql):void {
  $saved=DB::table('sqlite_master')->where('tbl_name',$table)->whereIn('type',['index','trigger'])->whereNotNull('sql')->pluck('sql');
  $columns=collect(DB::select('PRAGMA table_info('.$table.')'))->pluck('name')->map(fn($n)=>'"'.$n.'"')->implode(',');
  $temporary=$table.'_v19';
  $sql=preg_replace('/\ACREATE TABLE\s+"?'.preg_quote($table,'/').'"?/i','CREATE TABLE '.$temporary,$sql,1,$count);
  if($count!==1)throw new RuntimeException('Unexpected table definition.');
  DB::statement($sql);
  DB::statement("INSERT INTO $temporary ($columns) SELECT $columns FROM $table");
  DB::statement('DROP TABLE '.$table);
  DB::statement("ALTER TABLE $temporary RENAME TO $table");
  foreach($saved as $statement)DB::unprepared($statement);
 }
 public function down():void {
  // Removing event kinds or state pointers may destroy accepted declarations.
  throw new RuntimeException('Attendance break evidence requires forward recovery; automatic down is disabled.');
 }
};
