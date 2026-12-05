<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Session;use App\Models\Role;
final class PermissionService
{
 private array $catalogue;
 public function __construct(private readonly Role $roles){$this->catalogue=require CONFIG_PATH.'/permissions.php';}
 public function can(array$user,string$module,string$action='view'):bool
 {
  if(($user['user_type']??'')==='admin')return true;if(($user['user_type']??'')!=='staff')return false;if($module==='account')return true;if($module==='reports'){foreach(['reports_partners','reports_subscriptions','reports_tenders','reports_notices','reports_staff','reports_services','reports_offers']as$key)if($this->can($user,$key,'view'))return true;return false;}
  $definition=$this->moduleDefinition($module);$legacy=(string)($definition['legacy']??'');
  foreach($this->roles->forUser((int)$user['id'])as$role){$permissions=json_decode((string)$role['permissions'],true)?:[];if($this->allowed($permissions[$module]??[],$action))return true;if($legacy!==''&&$this->allowed($permissions[$legacy]??[],$action))return true;}
  return false;
 }
 public function authorizeCurrentRequest():void
 {
  $user=Session::get('user');if(!is_array($user)||($user['user_type']??'')==='admin')return;$path=(string)(parse_url($_SERVER['REQUEST_URI']??'/admin',PHP_URL_PATH)?:'/admin');$switch=Session::get('system_user_impersonation');if(str_ends_with($path,'/admin/user-impersonation/stop')&&is_array($switch)&&!empty($switch['admin_user']['id']))return;
  if(!$this->can($user,$this->moduleForPath($path),$this->actionForRequest($path,$_SERVER['REQUEST_METHOD']??'GET'))){http_response_code(403);exit('403 - Your staff role does not permit this action.');}
 }
 public function filterMenu(array$menu,array$user):array
 {
  if(($user['user_type']??'')==='admin')return$menu;$filtered=[];foreach($menu as$heading=>$items){foreach($items as$item){if(($item['enabled']??true)===false)continue;$children=[];foreach(($item['children']??[])as$child)if($this->canPath($user,(string)$child['route']))$children[]=$child;$allowed=$this->canPath($user,(string)$item['route']);if($children!==[]){$item['children']=$children;$allowed=true;}if($allowed)$filtered[$heading][]=$item;}}return$filtered;
 }
 public function canPath(array$user,string$path,string$action='view'):bool{return$this->can($user,$this->moduleForPath($path),$action);}
 public function moduleForPath(string$path):string
 {
  $normalized=strtolower((string)(parse_url($path,PHP_URL_PATH)?:$path));if(str_starts_with($normalized,'/admin/system/migrations'))return'system_updates';
  $path=strtolower((string)(parse_url($path,PHP_URL_PATH)?:$path));if(str_contains($path,'/admin/profile')||str_contains($path,'/admin/change-password'))return'account';if($path==='/admin/reports')return'reports';if(str_starts_with($path,'/admin/reports/'))return'reports_'.str_replace('-','_',explode('/',trim($path,'/'))[2]??'');if(str_contains($path,'/admin/customers/workspace/')&&(str_contains($path,'/invoice')||str_contains($path,'/payment')||str_contains($path,'/export/invoices')||str_contains($path,'/export/payments')))return'billing';if(str_contains($path,'/admin/customers/workspace/')&&(str_contains($path,'/documents')||str_contains($path,'/folders')))return'documents';
  $map=['/admin/dashboard'=>'dashboard','/admin/staff'=>'staff','/admin/digital-business-cards'=>'cards','/admin/media'=>'media','/admin/customers'=>'customers','/admin/applications'=>'applications','/admin/documents'=>'documents','/admin/notification-center'=>'notifications','/admin/subscription-plans'=>'subscriptions','/admin/subscription-requests'=>'subscriptions','/admin/offers'=>'offers','/admin/contact-messages'=>'contact_messages','/admin/newsletter'=>'newsletter','/admin/pages'=>'pages','/admin/services'=>'services','/admin/focus-areas'=>'focus_areas','/admin/blog'=>'blog','/admin/tenders'=>'tenders','/admin/announcements'=>'announcements','/admin/testimonials'=>'testimonials','/admin/faqs'=>'faqs','/admin/team'=>'team','/admin/partners'=>'website_partners','/admin/menu'=>'menu','/admin/projects'=>'projects','/admin/tasks'=>'tasks','/admin/settings'=>'settings','/admin/seo'=>'seo','/admin/users'=>'users','/admin/roles'=>'roles'];foreach($map as$prefix=>$module)if(str_starts_with($path,$prefix))return$module;if(str_contains($path,'/billing')||str_contains($path,'/payments')||str_contains($path,'/invoices'))return'billing';return'administration';
 }
 public function landingPath(array$user):string{if(($user['user_type']??'')==='admin')return'/admin/dashboard';foreach($this->catalogue as$section)foreach($section['modules']as$module)if($this->canPath($user,$module['route']))return(string)$module['route'];return'/admin/profile';}
 private function actionForRequest(string$path,string$method):string{$path=strtolower($path);if(str_ends_with($path,'/turnover'))return'manage_turnover';if(str_ends_with($path,'/mou'))return'manage_mou';if(str_ends_with($path,'/reviews'))return'manage_rating';if(str_contains($path,'/folders/create'))return'create_folder';if(preg_match('#/folders/\d+/rename$#',$path))return'rename_folder';if(preg_match('#/folders/\d+/archive$#',$path))return'archive_folder';if(preg_match('#/documents/\d+/move$#',$path))return'move_documents';if(str_contains($path,'/export'))return'export';if(str_contains($path,'/download'))return'download';if(str_contains($path,'/import')||str_contains($path,'/upload'))return'upload';if(str_contains($path,'/impersonat'))return'impersonate';if(preg_match('#/(approve|verify|review)(?:/|$)#',$path))return'approve';if(preg_match('#/(delete|archive)(?:/|$)#',$path))return'delete';if(preg_match('#/(create|store)(?:/|$)#',$path))return'create';if(preg_match('#/(edit|update|replace|status)(?:/|$)#',$path))return'edit';return strtoupper($method)==='GET'?'view':'manage';}
 private function allowed(mixed$actions,string$action):bool{if(!is_array($actions))return false;if(in_array('*',$actions,true)||in_array($action,$actions,true))return true;$strictInternal=['view_rating','manage_rating','view_rating_history','view_mou_reasons','manage_mou_reasons'];if(in_array($action,$strictInternal,true))return false;if(in_array($action,['view_turnover','view_mou','view_folders'],true)&&in_array('view',$actions,true))return true;if($action==='view'&&in_array('manage',$actions,true))return true;return in_array('manage',$actions,true)&&in_array($action,['create','edit','delete','approve','upload','download','export','impersonate','view_turnover','manage_turnover','view_mou','manage_mou','view_folders','create_folder','rename_folder','move_documents','archive_folder'],true);}
 private function moduleDefinition(string$key):array{foreach($this->catalogue as$section)if(isset($section['modules'][$key]))return$section['modules'][$key];return[];}
}
