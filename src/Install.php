<?php
namespace Chencongbao\SmsForwarderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Dcat\Admin\Models\Menu;

class Install extends Command {
 protected $signature='sms-forwarder:install {--force}';
 protected $description='安装短信转发服务的独立表和 Dcat 权限菜单';
 public const PAGES=['devices'=>'设备管理','sims'=>'SIM 卡管理','sms'=>'短信记录','notification'=>'通知记录','rules'=>'转发规则','config'=>'设备配置','logs'=>'通信日志','settings'=>'系统设置'];
 public function handle():int{
 if($this->laravel->environment('production')&&!$this->option('force')&&!$this->confirm('在当前数据库安装短信转发服务？'))return 1;
 $db=DB::connection(config('admin.database.connection')?:null);
 foreach(['permissions','menu','permission_menu'] as $table){
 if(!$db->getSchemaBuilder()->hasTable(config("admin.database.{$table}_table"))){$this->error('请先安装 Dcat Admin');return 1;}
 }
 if($this->call('vendor:publish',['--tag'=>'sfs-config'])!==0)return 1;
 if($this->call('migrate',['--path'=>[realpath(__DIR__.'/../database/migrations')],'--realpath'=>true,'--force'=>true])!==0)return 1;
 self::menus($db);
 (new Menu)->flushCache();
 return 0;
 }
 public static function menus($db):void {
 $db->transaction(function()use($db){
 $menu=config('admin.database.menu_table');
 $perm=config('admin.database.permissions_table');
 $link=config('admin.database.permission_menu_table');
 $pid=$db->table($perm)->where('slug','sms-forwarder.manage')->value('id');
 if(!$pid)$pid=$db->table($perm)->insertGetId(['slug'=>'sms-forwarder.manage','name'=>'短信转发管理','http_path'=>'/sms-forwarder/*','created_at'=>now(),'updated_at'=>now()]);
 $parent=0;
 foreach([''=>'短信转发管理']+self::PAGES as $page=>$title){
 $uri=$page?'sms-forwarder/'.$page:'';
 $q=$db->table($menu)->where('uri',$uri);
 if(!$page)$q->where('title',$title)->where('parent_id',0);
 $id=$q->value('id');
 if(!$id)$id=$db->table($menu)->insertGetId(['parent_id'=>$parent,'title'=>$title,'icon'=>$page?'feather icon-circle':'feather icon-message-square','uri'=>$uri,'order'=>($db->table($menu)->where('parent_id',$parent)->max('order')??0)+1,'created_at'=>now(),'updated_at'=>now()]);
 if(!$page)$parent=$id;
 $db->table($link)->insertOrIgnore(['permission_id'=>$pid,'menu_id'=>$id]);
 }
 });
 }
}
