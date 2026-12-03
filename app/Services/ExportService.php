<?php
declare(strict_types=1);
namespace App\Services;
use Dompdf\Dompdf;use Dompdf\Options;
final class ExportService
{
 public function __construct(private readonly XlsxWriter$xlsx){}
 public function download(string$format,string$title,array$columns,array$rows,array$filters,string$filename,string$generatedBy='Administrator'):never
 {
  if(count($rows)>10000){http_response_code(413);exit('This export contains more than 10,000 records. Narrow the filters and try again.');}
  $filename=preg_replace('/[^a-z0-9-]+/i','-',trim($filename))?:'export';if($format==='xlsx'){ob_start();try{$body=$this->xlsx->build($title,$columns,$rows,$filters);}finally{ob_end_clean();}while(ob_get_level()>0)ob_end_clean();header_remove('Content-Type');header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$filename.'.xlsx"');header('Content-Transfer-Encoding: binary');header('Content-Length: '.strlen($body));header('Cache-Control: private, no-store, max-age=0');header('Pragma: public');echo$body;exit;}
  if($format!=='pdf'){http_response_code(404);exit('Export format not found.');}$options=new Options();$options->set('isRemoteEnabled',false);$options->set('defaultFont','DejaVu Sans');$pdf=new Dompdf($options);$html=$this->pdfHtml($title,$columns,$rows,$filters,$generatedBy);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4',count($columns)>6?'landscape':'portrait');$pdf->render();$canvas=$pdf->getCanvas();$canvas->page_text($canvas->get_width()-92,$canvas->get_height()-18,'Page {PAGE_NUM} of {PAGE_COUNT}',null,7,[0.4,0.45,0.5]);$pdf->stream($filename.'.pdf',['Attachment'=>true]);exit;
 }
 private function pdfHtml(string$title,array$columns,array$rows,array$filters,string$by):string
 {
  $e=static fn(string$v):string=>htmlspecialchars($v,ENT_QUOTES,'UTF-8');$filterText=[];foreach($filters as$label=>$value)if((string)$value!=='')$filterText[]=$e((string)$label).': '.$e((string)$value);$head='';foreach($columns as$label)$head.='<th>'.$e((string)$label).'</th>';$body='';foreach($rows as$row){$body.='<tr>';foreach(array_keys($columns)as$key)$body.='<td>'.$e((string)($row[$key]??'')).'</td>';$body.='</tr>';}if($body==='')$body='<tr><td colspan="'.count($columns).'">No matching records.</td></tr>';
  return'<!doctype html><html><head><meta charset="UTF-8"><style>@page{margin:25px 25px 30px}body{font-family:DejaVu Sans,sans-serif;color:#1d2b44;font-size:8px}header{border-bottom:2px solid #163d70;padding-bottom:8px;margin-bottom:10px}h1{font-size:17px;margin:0;color:#163d70}.brand{font-size:9px;font-weight:bold;color:#16735d}.meta{color:#64748b;margin:3px 0}.filters{padding:7px;background:#f1f5f9;margin:8px 0;line-height:1.6}table{width:100%;border-collapse:collapse;table-layout:fixed}th{background:#183b72;color:white;text-align:left;padding:5px 4px}td{border:1px solid #d9e1ea;padding:4px;vertical-align:top;word-wrap:break-word}tr:nth-child(even)td{background:#f7f9fb}</style></head><body><header><div class="brand">UDYAM VENTURES</div><h1>'.$e($title).'</h1><p class="meta">Generated '.date('d M Y, h:i A').' by '.$e($by).' · '.count($rows).' record'.(count($rows)===1?'':'s').'</p></header>'.($filterText?'<div class="filters"><b>Applied filters:</b> '.implode(' · ',$filterText).'</div>':'').'<table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table></body></html>';
 }
}
