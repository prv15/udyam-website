<?php
declare(strict_types=1);
namespace App\Services;
final class DocumentStorageService
{
 private const ALLOWED=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
 public function store(array$file,int$customerId):array
 {
  if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??'')))throw new \InvalidArgumentException('Please select a valid document file.');if((int)($file['size']??0)<=0||(int)$file['size']>10*1024*1024)throw new \InvalidArgumentException('Documents must be 10 MB or smaller.');$mime=(new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);if(!isset(self::ALLOWED[$mime]))throw new \InvalidArgumentException('Only PDF, JPG, PNG and WEBP files are allowed.');$original=basename((string)($file['name']??'document'));$clientExtension=strtolower(pathinfo($original,PATHINFO_EXTENSION));if(!in_array($clientExtension,['pdf','jpg','jpeg','png','webp'],true))throw new \InvalidArgumentException('The document extension is not allowed.');
  $folder='uploads/customer-documents/'.$customerId.'/'.date('Y/m');$absolute=PUBLIC_PATH.'/'.$folder;if(!is_dir($absolute)&&!mkdir($absolute,0770,true)&&!is_dir($absolute))throw new \RuntimeException('Document storage is unavailable.');$guard=PUBLIC_PATH.'/uploads/customer-documents/.htaccess';if(!is_file($guard))@file_put_contents($guard,"Options -Indexes\n<FilesMatch \".*\">\nRequire all denied\n</FilesMatch>\n");$stored=bin2hex(random_bytes(18)).'.'.self::ALLOWED[$mime];if(!move_uploaded_file((string)$file['tmp_name'],$absolute.'/'.$stored))throw new \RuntimeException('Document upload failed.');return['original_name'=>$original,'stored_name'=>$stored,'file_path'=>'/'.$folder.'/'.$stored,'mime_type'=>$mime,'file_size'=>(int)$file['size']];
 }
 public function absolutePath(array$document):?string{$root=realpath(PUBLIC_PATH.'/uploads/customer-documents');$path=realpath(PUBLIC_PATH.'/'.ltrim((string)($document['file_path']??''),'/'));if(!$root||!$path||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path))return null;return$path;}
 public function remove(array$document):void{$path=$this->absolutePath($document);if($path!==null)@unlink($path);}
}
