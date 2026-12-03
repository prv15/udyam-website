<?php
declare(strict_types=1);
namespace App\Services;
use PDO;use PDOException;
final class AuditService
{
 public function __construct(private readonly PDO$db){}
 public function log(?int$actorId,string$action,string$module,?string$entityType=null,?int$entityId=null,array$metadata=[]):void
 {
  try{$statement=$this->db->prepare('INSERT INTO admin_activity_logs(actor_user_id,action,module,entity_type,entity_id,metadata,ip_address,user_agent) VALUES(?,?,?,?,?,?,?,?)');$statement->execute([$actorId,$action,$module,$entityType,$entityId,$metadata===[]?null:json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500)]);}catch(PDOException$e){error_log('Admin audit log unavailable: '.$e->getMessage());}
 }
}
