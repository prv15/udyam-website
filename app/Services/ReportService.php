<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class ReportService
{
 private array $schemaCache=[];
 public function __construct(private readonly PDO$db){}
 private function hasTable(string$t):bool{$k='t:'.$t;if(isset($this->schemaCache[$k]))return$this->schemaCache[$k];$s=$this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$s->execute([$t]);return$this->schemaCache[$k]=(int)$s->fetchColumn()>0;}
 private function hasColumn(string$t,string$c):bool{$k='c:'.$t.'.'.$c;if(isset($this->schemaCache[$k]))return$this->schemaCache[$k];$s=$this->db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');$s->execute([$t,$c]);return$this->schemaCache[$k]=(int)$s->fetchColumn()>0;}
 public function templates():array{
  $prevFy=\App\Services\FinancialYearService::previous();
  $currFy=\App\Services\FinancialYearService::current();
  return[
  'partners'=>[
   'title'=>'Partners Report',
   'description'=>'Partner profile, organization registration year, turnover by FY, MOU status, company type and ratings.',
   'icon'=>'users-round',
   'columns'=>[
    'partner_name'=>'Partner Name',
    'company'=>'Company',
    'company_type'=>'Company Type',
    'org_registration_year'=>'Organization Registration Year',
    'previous_fy_turnover'=>"Previous FY Turnover ({$prevFy})",
    'current_fy_turnover'=>"Current FY Turnover ({$currFy})",
    'mou_status'=>'MOU Status',
    'mou_pending_with'=>'Pending With',
    'mou_pending_reason'=>'MOU Pending Reason',
    'udyam_rating'=>'Overall Udyam Rating',
    'rating_reason'=>'Rating Reason',
    'email'=>'Email',
    'mobile'=>'Mobile',
    'state'=>'State',
    'city'=>'City',
    'status'=>'Status',
    'registered_at'=>'Portal Registration Date',
   ],
   'default'=>['company','mou_status','mou_pending_with','company_type','org_registration_year','previous_fy_turnover','partner_name','email','state','status'],
   'filters'=>[
    'date_from'=>'Portal Reg. From',
    'date_to'=>'Portal Reg. To',
    'reg_year_from'=>'Org. Reg. Year From',
    'reg_year_to'=>'Org. Reg. Year To',
    'company_type'=>'Company Type',
    'mou_status'=>'MOU Status',
    'mou_pending_with'=>'Pending With',
    'status'=>'Status',
    'company'=>'Company',
    'state'=>'State',
    'city'=>'City',
   ],
  ],
  'subscriptions'=>['title'=>'Subscriptions Report','description'=>'Membership status, plan, value, dates and payment state.','icon'=>'badge-indian-rupee','columns'=>['company'=>'Partner / Company','email'=>'Email','plan'=>'Plan','billing_cycle'=>'Billing Cycle','status'=>'Status','amount'=>'Amount','starts_at'=>'Start Date','expires_at'=>'Expiry Date','payment_status'=>'Payment Status','created_at'=>'Created Date'],'default'=>['company','email','plan','status','amount','starts_at','expires_at','payment_status'],'filters'=>['date_from'=>'Created From','date_to'=>'Created To','status'=>'Status','plan_id'=>'Plan','customer_id'=>'Customer','payment_status'=>'Payment Status']],
  'tenders'=>['title'=>'Tenders Report','description'=>'Tender opportunities by publication, deadline, status and organisation.','icon'=>'megaphone','columns'=>['title'=>'Tender / Project','region'=>'State / Region','department'=>'Invited By','closing_date'=>'Closing Date','submission_mode'=>'Mode','status'=>'Status','published_at'=>'Published Date'],'default'=>['title','region','department','closing_date','submission_mode','status','published_at'],'filters'=>['search'=>'Search','region'=>'State / Region','department'=>'Organisation','view'=>'View','date_from'=>'Published From','date_to'=>'Published To','closing_from'=>'Closing From','closing_to'=>'Closing To','status'=>'Status']],
  'notices'=>['title'=>'Notices Report','description'=>'Notices and corrigenda with publication and closing details.','icon'=>'file-warning','columns'=>['type'=>'Type','title'=>'Notice','region'=>'State / Region','department'=>'Issued By','closing_date'=>'Closing Date','status'=>'Status','published_at'=>'Published Date'],'default'=>['type','title','region','department','closing_date','status','published_at'],'filters'=>['search'=>'Search','region'=>'State / Region','department'=>'Organisation','view'=>'View','date_from'=>'Published From','date_to'=>'Published To','closing_from'=>'Closing From','closing_to'=>'Closing To','status'=>'Status']],
  'staff'=>['title'=>'Staff Report','description'=>'Internal team by department, designation, status and joining date.','icon'=>'contact-round','columns'=>['employee_code'=>'Employee Code','name'=>'Staff Name','email'=>'Email','mobile'=>'Mobile','department'=>'Department','designation'=>'Designation','employment_type'=>'Employment Type','status'=>'Status','joining_date'=>'Joining Date'],'default'=>['employee_code','name','email','mobile','department','designation','status','joining_date'],'filters'=>['department'=>'Department','designation'=>'Designation','status'=>'Status','date_from'=>'Joining From','date_to'=>'Joining To']],
  'services'=>['title'=>'Services Report','description'=>'Website services catalogue and publication state.','icon'=>'briefcase-business','columns'=>['title'=>'Service','category'=>'Category','status'=>'Status','sort_order'=>'Order','created_at'=>'Created Date','updated_at'=>'Updated Date'],'default'=>['title','category','status','sort_order','created_at','updated_at'],'filters'=>['status'=>'Status','category'=>'Category','date_from'=>'Created From','date_to'=>'Created To']],
  'offers'=>['title'=>'Offers Report','description'=>'Offer targets, pricing, coupon validity and status.','icon'=>'badge-percent','columns'=>['title'=>'Offer','coupon'=>'Coupon','target_type'=>'Target Type','target'=>'Target','pricing'=>'Pricing','offer_price'=>'Offer Price','status'=>'Status','starts_at'=>'Starts','expires_at'=>'Expires'],'default'=>['title','coupon','target_type','target','pricing','offer_price','status','starts_at','expires_at'],'filters'=>['status'=>'Status','target_type'=>'Target Type','date_from'=>'Starts From','date_to'=>'Expires To']],
 ];}
 public function definition(string$key):?array{return$this->templates()[$key]??null;}
 public function options(string$key):array
 {
  $base=['statuses'=>[],'plans'=>[],'customers'=>[],'states'=>[],'cities'=>[],'departments'=>[],'designations'=>[],'categories'=>[]];
  if($key==='partners'){$base['states']=$this->column("SELECT DISTINCT state FROM customer_profiles WHERE state IS NOT NULL AND TRIM(state)<>'' ORDER BY state");$base['cities']=$this->column("SELECT DISTINCT city FROM customer_profiles WHERE city IS NOT NULL AND TRIM(city)<>'' ORDER BY city");}
  if($key==='subscriptions'){$base['plans']=$this->pairs('SELECT id,name FROM subscription_plans WHERE deleted_at IS NULL ORDER BY name');$base['customers']=$this->pairs("SELECT u.id,COALESCE(NULLIF(cp.company_name,''),CONCAT_WS(' ',u.first_name,u.last_name)) name FROM users u LEFT JOIN customer_profiles cp ON cp.user_id=u.id WHERE u.user_type='customer' AND u.deleted_at IS NULL ORDER BY name");}
  if(in_array($key,['tenders','notices'],true))$base['departments']=$this->column("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by')) value FROM admin_records WHERE module='tenders' AND deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by'))<>'' ORDER BY value");
  if(in_array($key,['tenders','notices'],true))$base['states']=$this->column("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data,'$.region')) value FROM admin_records WHERE module='tenders' AND deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.region'))<>'' ORDER BY value");
  if($key==='staff'){$base['departments']=$this->column("SELECT DISTINCT department FROM users WHERE user_type='staff' AND deleted_at IS NULL AND department<>'' ORDER BY department");$base['designations']=$this->column("SELECT DISTINCT designation FROM users WHERE user_type='staff' AND deleted_at IS NULL AND designation<>'' ORDER BY designation");}
  if($key==='services')$base['categories']=$this->column("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data,'$.category')) value FROM admin_records WHERE module='services' AND deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.category'))<>'' ORDER BY value");
  return$base;
 }
 public function run(string$key,array$filters,array$selectedColumns,string$sort,string$direction):array
 {
  $definition=$this->definition($key);if(!$definition)throw new \InvalidArgumentException('Unknown report.');$columns=array_values(array_intersect(array_keys($definition['columns']),$selectedColumns?:$definition['default']));if($columns===[])$columns=$definition['default'];$rows=match($key){'partners'=>$this->partners($filters),'subscriptions'=>$this->subscriptions($filters),'tenders'=>$this->tenders($filters,'tender'),'notices'=>$this->tenders($filters,'notice'),'staff'=>$this->staff($filters),'services'=>$this->services($filters),'offers'=>$this->offers($filters)};$viewOrder=in_array($key,['tenders','notices'],true)&&$sort==='view';$sort=$viewOrder?'view':(in_array($sort,$columns,true)?$sort:$columns[0]);$direction=strtolower($direction)==='desc'?'desc':'asc';if(!$viewOrder)usort($rows,static function(array$a,array$b)use($sort,$direction):int{$result=strnatcasecmp((string)($a[$sort]??''),(string)($b[$sort]??''));return$direction==='desc'?-$result:$result;});return['definition'=>$definition,'columns'=>array_intersect_key($definition['columns'],array_flip($columns)),'rows'=>$rows,'count'=>count($rows),'sort'=>$sort,'direction'=>$direction];
 }
 private function partners(array$f):array{
  $w=["u.user_type='customer'","u.deleted_at IS NULL"];$p=[];
  $this->date($w,$p,'u.created_at',$f);
  $this->eq($w,$p,'u.status','status',$f);
  $this->like($w,$p,'cp.company_name','company',$f);
  $this->eq($w,$p,'cp.state','state',$f);
  $this->eq($w,$p,'cp.city','city',$f);

  $hasEnhancements=$this->hasColumn('customer_profiles','mou_status');
  $hasTurnovers=$this->hasTable('partner_turnovers');
  $hasReviews=$this->hasTable('partner_reviews');
  $prevFy=\App\Services\FinancialYearService::previous();
  $currFy=\App\Services\FinancialYearService::current();

  if(($companyType=trim((string)($f['company_type']??'')))!==''&&\App\Config\PartnerOptions::isValidCompanyType($companyType)){
   $expr="LOWER(REPLACE(REPLACE(TRIM(COALESCE(cp.business_type,'')),' ','_'),'-','_'))";
   if($companyType==='other'){$w[]="TRIM(COALESCE(cp.business_type,''))<>'' AND (LOWER(TRIM(cp.business_type))='other' OR LOWER(TRIM(cp.business_type)) LIKE 'other:%' OR {$expr} NOT IN ('government','ngo','semi_government','trust','private'))";}
   else{$w[]="{$expr}=:company_type";$p['company_type']=$companyType;}
  }
  if($hasEnhancements){
   if(($mou=trim((string)($f['mou_status']??'')))!==''&&array_key_exists($mou,\App\Config\PartnerOptions::MOU_STATUSES)){$w[]="COALESCE(NULLIF(cp.mou_status,''),'not_signed')=:mou_status";$p['mou_status']=$mou;}
   if(($pw=trim((string)($f['mou_pending_with']??'')))!==''&&array_key_exists($pw,\App\Config\PartnerOptions::MOU_PENDING_WITH)){$w[]='cp.mou_pending_with=:mou_pending_with';$p['mou_pending_with']=$pw;}
   if(($ryFrom=\App\Config\PartnerOptions::normalizeRegistrationYear($f['reg_year_from']??null))!==null){$w[]='cp.organization_registration_year>=:reg_year_from';$p['reg_year_from']=$ryFrom;}
   if(($ryTo=\App\Config\PartnerOptions::normalizeRegistrationYear($f['reg_year_to']??null))!==null){$w[]='cp.organization_registration_year<=:reg_year_to';$p['reg_year_to']=$ryTo;}
  }

  $extraCols=$hasEnhancements
   ?", COALESCE(cp.organization_registration_year,'') AS org_registration_year, COALESCE(NULLIF(cp.mou_status,''),'not_signed') AS mou_status_raw, COALESCE(cp.mou_pending_with,'') AS mou_pending_with_raw, COALESCE(cp.mou_pending_reason,'') AS mou_pending_reason, cp.udyam_rating"
   :", '' AS org_registration_year, 'not_signed' AS mou_status_raw, '' AS mou_pending_with_raw, '' AS mou_pending_reason, NULL AS udyam_rating";
  $turnoverCols=$hasTurnovers
   ?", (SELECT pt.amount FROM partner_turnovers pt WHERE pt.customer_id=u.id AND pt.financial_year=".$this->db->quote($prevFy)." LIMIT 1) AS prev_amount
     , (SELECT pt.amount FROM partner_turnovers pt WHERE pt.customer_id=u.id AND pt.financial_year=".$this->db->quote($currFy)." LIMIT 1) AS curr_amount"
   :", NULL AS prev_amount, NULL AS curr_amount";
  $reviewCol=$hasReviews
   ?", (SELECT pr.review_reason FROM partner_reviews pr WHERE pr.customer_id=u.id ORDER BY pr.reviewed_at DESC, pr.id DESC LIMIT 1) AS rating_reason"
   :", '' AS rating_reason";

  $rows=$this->query("SELECT CONCAT_WS(' ',u.first_name,u.last_name) partner_name,COALESCE(cp.company_name,'') company,COALESCE(cp.business_type,'') raw_company_type,u.email,COALESCE(cp.mobile,'') mobile,COALESCE(cp.state,'') state,COALESCE(cp.city,'') city,u.status,DATE_FORMAT(u.created_at,'%Y-%m-%d') registered_at{$extraCols}{$turnoverCols}{$reviewCol} FROM users u LEFT JOIN customer_profiles cp ON cp.user_id=u.id WHERE ".implode(' AND ',$w).' ORDER BY u.created_at DESC LIMIT 10000',$p);

  foreach($rows as&$row){
   $row['company_type']=\App\Config\PartnerOptions::companyTypeLabel((string)($row['raw_company_type']??''));
   $row['mou_status']=\App\Config\PartnerOptions::mouPillLabel((string)($row['mou_status_raw']??'not_signed'));
   $row['mou_pending_with']=\App\Config\PartnerOptions::mouPendingWithLabel((string)($row['mou_pending_with_raw']??''));
   $row['previous_fy_turnover']=$row['prev_amount']!==null?\App\Services\FinancialYearService::formatInr($row['prev_amount']):'';
   $row['current_fy_turnover']=$row['curr_amount']!==null?\App\Services\FinancialYearService::formatInr($row['curr_amount']):'';
   $row['udyam_rating']=isset($row['udyam_rating'])&&$row['udyam_rating']!==null?number_format((float)$row['udyam_rating'],1).' / 5':'';
   unset($row['raw_company_type'],$row['mou_status_raw'],$row['mou_pending_with_raw'],$row['prev_amount'],$row['curr_amount']);
  }
  unset($row);
  return$rows;
 }
 private function subscriptions(array$f):array{$w=["u.user_type='customer'","u.deleted_at IS NULL"];$p=[];$this->date($w,$p,'cs.created_at',$f);$this->eq($w,$p,'cs.status','status',$f);if(($f['plan_id']??'')!==''){$w[]='cs.plan_id=:plan_id';$p['plan_id']=(int)$f['plan_id'];}if(($f['customer_id']??'')!==''){$w[]='cs.customer_id=:customer_id';$p['customer_id']=(int)$f['customer_id'];}$payment="COALESCE((SELECT MAX(ci.status) FROM customer_invoices ci WHERE ci.subscription_id=cs.id),'not_invoiced')";if(($f['payment_status']??'')!==''){$w[].=" {$payment}=:payment_status";$p['payment_status']=$f['payment_status'];}return$this->query("SELECT COALESCE(NULLIF(cp.company_name,''),CONCAT_WS(' ',u.first_name,u.last_name)) company,u.email,sp.name plan,sp.billing_cycle,cs.status,cs.amount,COALESCE(cs.starts_at,'') starts_at,COALESCE(cs.expires_at,'') expires_at,{$payment} payment_status,DATE_FORMAT(cs.created_at,'%Y-%m-%d') created_at FROM customer_subscriptions cs JOIN users u ON u.id=cs.customer_id JOIN subscription_plans sp ON sp.id=cs.plan_id LEFT JOIN customer_profiles cp ON cp.user_id=u.id WHERE ".implode(' AND ',$w).' ORDER BY cs.created_at DESC LIMIT 10000',$p);}
 private function tenders(array$f,string$type):array{$w=["ar.module='tenders'","ar.deleted_at IS NULL"];$p=[];$kind="LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.type')),'tender'))";$w[]=$type==='tender'?"{$kind}='tender'":"{$kind} IN ('notice','corrigendum')";$this->date($w,$p,'ar.created_at',$f);$status=TenderStatus::expression('ar.');$this->eq($w,$p,$status,'status',$f);$closing="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.closing_date')),'')";
  $view=$f['view']??'latest';$order=in_array($view,['latest','deadline','ongoing'],true)?"{$closing} ASC,ar.created_at DESC":"{$closing} DESC,ar.created_at DESC";
  if($view==='latest')$w[]="ar.status IN ('active','published') AND {$closing}<>'' AND {$closing}>=CURDATE()";
  if($view==='deadline')$w[]="{$closing}<>''";
  if($view==='expired')$w[]="{$closing}<>'' AND (ar.status='expired' OR {$closing}<CURDATE())";
  if($view==='ongoing')$w[]="ar.status IN ('active','published') AND ({$closing}='' OR {$closing}>=CURDATE())";
  if(($f['region']??'')!==''){$w[]="JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.region'))=:region";$p['region']=$f['region'];}
  if(($f['search']??'')!==''){$w[]='(ar.title LIKE :title_search OR ar.data LIKE :data_search)';$p['title_search']=$p['data_search']='%'.$f['search'].'%';}
  if(($f['closing_from']??'')!==''){$w[].=" {$closing}>=:closing_from";$p['closing_from']=$f['closing_from'];}if(($f['closing_to']??'')!==''){$w[].=" {$closing}<=:closing_to";$p['closing_to']=$f['closing_to'];}if(($f['department']??'')!==''){$w[].=" JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.invited_by'))=:department";$p['department']=$f['department'];}return$this->query("SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.type')),'tender') type,ar.title,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.region')),'') region,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.invited_by')),'') department,COALESCE(NULLIF({$closing},''),JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.deadline_label')),'') closing_date,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.submission_mode')),'') submission_mode,{$status} AS status,DATE_FORMAT(ar.created_at,'%Y-%m-%d') published_at FROM admin_records ar WHERE ".implode(' AND ',$w)." ORDER BY {$order} LIMIT 10001",$p);}
 private function staff(array$f):array{$w=["u.user_type='staff'","u.deleted_at IS NULL"];$p=[];$this->date($w,$p,'u.date_of_joining',$f);$this->eq($w,$p,'u.department','department',$f);$this->eq($w,$p,'u.designation','designation',$f);if(($f['status']??'')!==''){$w[]='COALESCE(u.employment_status,u.status)=:status';$p['status']=$f['status'];}return$this->query("SELECT COALESCE(u.employee_code,'') employee_code,COALESCE(NULLIF(u.display_name,''),CONCAT_WS(' ',u.first_name,u.last_name)) name,u.email,COALESCE(u.mobile,'') mobile,COALESCE(u.department,'') department,COALESCE(u.designation,'') designation,COALESCE(u.employment_type,'') employment_type,COALESCE(u.employment_status,u.status) status,COALESCE(u.date_of_joining,'') joining_date FROM users u WHERE ".implode(' AND ',$w).' ORDER BY u.display_name LIMIT 10000',$p);}
 private function services(array$f):array{$w=["ar.module='services'","ar.deleted_at IS NULL"];$p=[];$this->date($w,$p,'ar.created_at',$f);$this->eq($w,$p,'ar.status','status',$f);if(($f['category']??'')!==''){$w[].=" JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.category'))=:category";$p['category']=$f['category'];}return$this->query("SELECT ar.title,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.category')),'') category,ar.status,ar.sort_order,DATE_FORMAT(ar.created_at,'%Y-%m-%d') created_at,DATE_FORMAT(ar.updated_at,'%Y-%m-%d') updated_at FROM admin_records ar WHERE ".implode(' AND ',$w).' ORDER BY ar.sort_order,ar.title LIMIT 10000',$p);}
 private function offers(array$f):array{$w=['1=1'];$p=[];$this->date($w,$p,'o.starts_at',$f);if(($f['date_to']??'')!==''){$w[]='DATE(o.expires_at)<=:date_to';$p['date_to']=$f['date_to'];}$this->eq($w,$p,'o.status','status',$f);$this->eq($w,$p,'o.target_type','target_type',$f);return$this->query("SELECT o.title,o.coupon_code coupon,o.target_type,COALESCE(sp.name,ar.title,'') target,o.pricing_type pricing,o.offer_price,o.status,o.starts_at,o.expires_at FROM partner_offers o LEFT JOIN subscription_plans sp ON o.target_type='subscription' AND sp.id=o.target_id LEFT JOIN admin_records ar ON o.target_type='service' AND ar.id=o.target_id WHERE ".implode(' AND ',$w).' ORDER BY o.created_at DESC LIMIT 10000',$p);}
 private function date(array&$w,array&$p,string$column,array$f):void{if(($f['date_from']??'')!==''){$w[]="DATE({$column})>=:date_from";$p['date_from']=$f['date_from'];}if(($f['date_to']??'')!==''){$w[]="DATE({$column})<=:date_to";$p['date_to']=$f['date_to'];}}
 private function eq(array&$w,array&$p,string$column,string$key,array$f):void{if(($f[$key]??'')!==''){$w[]="{$column}=:{$key}";$p[$key]=$f[$key];}}
 private function like(array&$w,array&$p,string$column,string$key,array$f):void{if(($f[$key]??'')!==''){$w[]="{$column} LIKE :{$key}";$p[$key]='%'.$f[$key].'%';}}
 private function query(string$sql,array$params=[]):array{$s=$this->db->prepare($sql);$s->execute($params);return$s->fetchAll(PDO::FETCH_ASSOC);}
 private function column(string$sql):array{return array_values(array_filter(array_map('strval',$this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN)),static fn(string$v)=>$v!==''));}
 private function pairs(string$sql):array{$out=[];foreach($this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC)as$row)$out[(string)$row['id']]=(string)$row['name'];return$out;}
}
