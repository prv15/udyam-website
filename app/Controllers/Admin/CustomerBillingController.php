<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Session;
use App\Repositories\CustomerPortalRepository;
use App\Repositories\PartnerDocumentRepository;
use App\Services\NotificationService;
use App\Services\DocumentStorageService;
use App\Services\ExportService;
use App\Services\AuditService;

final class CustomerBillingController extends AdminController
{
    public function __construct(
        private readonly CustomerPortalRepository $portal,
        private readonly Request $request,
        private readonly NotificationService $notifications,
        private readonly ExportService $exports,
        private readonly AuditService $audit,
        private readonly PartnerDocumentRepository $documents,
        private readonly DocumentStorageService $storage
    ){parent::__construct();}

    public function workspace(int $id):void
    {
        $workspace=$this->portal->adminWorkspace($id);if(!$workspace)$this->abort404();
        $this->render('customers/workspace',['title'=>'Partner Workspace','workspace'=>$workspace,'tab'=>$this->request->string('tab','overview')]);
    }

    public function plans():void
    {
        $tab=$this->request->string('tab','plans');$filters=[
            'q'=>$this->request->string('q'),'plan_id'=>$this->request->integer('plan_id'),
            'billing_cycle'=>$this->request->string('billing_cycle'),'renewal'=>$this->request->string('renewal'),
        ];
        $this->render('customers/plans',[
            'title'=>'Subscriptions','tab'=>$tab,'plans'=>$this->portal->adminPlans(),'filters'=>$filters,
            'activeSubscriptions'=>$tab==='active'?$this->portal->adminActiveSubscriptions($filters,$this->request->integer('page',1)):null,
        ]);
    }
    public function impersonate(int $id):never
    {
        $this->csrf();
        if(($this->shared['user']['user_type']??'')!=='admin'){http_response_code(403);exit('Only administrators may log in as a partner.');}
        $customer=$this->portal->findCustomer($id);
        if(!$customer||($customer['status']??'')!=='active')$this->redirectError('/admin/subscription-plans?tab=active','This partner account is unavailable or inactive.');
        $admin=$this->shared['user'];$customer['user_type']='customer';
        Session::set('customer_impersonation',['admin_id'=>(int)$admin['id'],'customer_id'=>$id,'started_at'=>date('c')]);
        Session::set('customer_user',$customer);Session::regenerate();
        $this->portal->log($id,'admin_impersonation_started','Administrator opened the partner portal.','admin_user',(int)$admin['id']);
        $this->redirectSuccess('/customer/dashboard','You are viewing this portal as the partner.');
    }
    public function exportSubscriptions(string$format):never{$filters=['q'=>$this->request->string('q'),'plan_id'=>$this->request->integer('plan_id'),'billing_cycle'=>$this->request->string('billing_cycle'),'renewal'=>$this->request->string('renewal')];$result=$this->portal->adminActiveSubscriptions($filters,1,10000);$columns=['company_name'=>'Company','contact_person'=>'Contact','email'=>'Email','mobile'=>'Mobile','state'=>'State','plan_name'=>'Plan','billing_cycle'=>'Billing Cycle','amount'=>'Amount','starts_at'=>'Start Date','due_date'=>'Due Date','expires_at'=>'Renewal Date'];$user=$this->shared['user'];$this->audit->log((int)$user['id'],'subscriptions_exported','subscriptions',null,null,['format'=>$format,'filters'=>$filters]);$this->exports->download($format,'Active Subscriptions',$columns,$result['rows'],array_filter(['Search'=>$filters['q'],'Plan ID'=>$filters['plan_id'],'Billing Cycle'=>$filters['billing_cycle'],'Renewal'=>$filters['renewal']]),'udyam-active-subscriptions-'.date('Y-m-d'),trim($user['first_name'].' '.$user['last_name']));}
    public function exportWorkspace(int$id,string$type,string$format):never{$workspace=$this->portal->adminWorkspace($id);if(!$workspace)$this->abort404();$partner=$workspace['customer']??[];$company=(string)($partner['company_name']??$workspace['record']['title']??'Partner');if($type==='invoices'){$rows=$workspace['invoices']??[];$columns=['invoice_number'=>'Invoice','invoice_type'=>'Type','issue_date'=>'Issue Date','due_date'=>'Due Date','total_amount'=>'Total','paid_amount'=>'Paid','status'=>'Status'];}elseif($type==='payments'){$rows=$workspace['payments']??[];$columns=['payment_date'=>'Payment Date','invoice_number'=>'Invoice','transaction_id'=>'Reference','method'=>'Method','amount'=>'Amount','status'=>'Status','receipt_number'=>'Receipt'];}else{$this->abort404();}$user=$this->shared['user'];$this->audit->log((int)$user['id'],$type.'_exported','billing','customer',(int)($partner['id']??0),['format'=>$format]);$this->exports->download($format,ucfirst($type).' — '.$company,$columns,$rows,['Partner'=>$company],'udyam-'.$type.'-'.$id.'-'.date('Y-m-d'),trim($user['first_name'].' '.$user['last_name']));}
    public function stopImpersonation():never
    {
        $this->csrf();
        if(($this->shared['user']['user_type']??'')!=='admin'){http_response_code(403);exit('Only administrators may end partner impersonation.');}
        $impersonation=Session::get('customer_impersonation');$adminId=(int)($this->shared['user']['id']??0);
        if(is_array($impersonation)&&$adminId===(int)($impersonation['admin_id']??0)){
            $customerId=(int)($impersonation['customer_id']??0);
            if($customerId)$this->portal->log($customerId,'admin_impersonation_stopped','Administrator returned to the admin panel.','admin_user',$adminId);
        }
        Session::remove('customer_user');Session::remove('customer_impersonation');Session::regenerate();
        $this->redirectSuccess('/admin/subscription-plans?tab=active','Returned to the admin account.');
    }
    public function planForm():void{$this->render('customers/plan-form',['title'=>'Create Subscription Plan','plan'=>[]]);}
    public function editPlan(int $id):void
    {
        $plan=$this->portal->adminPlan($id);if(!$plan)$this->abort404();
        $this->render('customers/plan-form',['title'=>'Edit Subscription Plan','plan'=>$plan]);
    }
    public function savePlan():never
    {
        $this->csrf();
        try{$this->portal->savePlan($this->planData(),null,(int)$this->shared['user']['id']);}
        catch(\Throwable $e){error_log('Plan creation failed: '.$e->getMessage());$this->redirectError('/admin/subscription-plans/create','Plan could not be created. Check the slug and amounts.');}
        $this->redirectSuccess('/admin/subscription-plans','Subscription plan created.');
    }
    public function updatePlan(int $id):never
    {
        $this->csrf();if(!$this->portal->adminPlan($id))$this->abort404();
        try{$this->portal->savePlan($this->planData(),$id,(int)$this->shared['user']['id']);}
        catch(\Throwable $e){error_log('Plan update failed: '.$e->getMessage());$this->redirectError('/admin/subscription-plans/edit/'.$id,'Plan could not be updated. Check the slug and amounts.');}
        $this->redirectSuccess('/admin/subscription-plans','Subscription plan updated.');
    }
    public function archivePlan(int $id):never
    {
        $this->csrf();$this->portal->archivePlan($id,(int)$this->shared['user']['id']);
        $this->redirectSuccess('/admin/subscription-plans','Subscription plan archived.');
    }
    public function subscriptionRequests(): void
    {
        $status=$this->request->string('status','pending');
        $this->render('customers/subscription-requests',['title'=>'Subscription Requests','requests'=>$this->portal->adminSubscriptionRequests($status),'status'=>$status]);
    }
    public function reviewSubscriptionRequest(int $id): never
    {
        $this->csrf();
        $approve=$this->request->string('decision')==='approve';
        $result=$this->portal->reviewSubscriptionRequest($id,$approve,$this->request->string('admin_note'),(int)$this->shared['user']['id']);
        if(!$result)$this->redirectError('/admin/subscription-requests','This subscription request has already been reviewed.');
        $this->notifications->notifyAdmin('subscription','Subscription request reviewed','A subscription '.$result['request_type'].' request was '.($approve?'approved':'rejected').'.','/admin/subscription-requests',(int)$result['customer_id'],'subscription_request',$id);
        $this->redirectSuccess('/admin/subscription-requests','Subscription request '.($approve?'approved':'rejected').' and the partner has been notified.');
    }
    public function invoice(int $id):never
    {
        $this->csrf();$workspace=$this->portal->adminWorkspace($id);if(!$workspace)$this->abort404();$customerId=(int)($workspace['customer']['id']??0);
        if(!$customerId)$this->redirectError('/admin/customers/workspace/'.$id,'This customer has no linked portal account.');
        try{
            $invoiceId=$this->portal->generateInvoice($customerId,[
                'invoice_type'=>$this->request->string('invoice_type','service'),'subscription_id'=>$this->request->integer('subscription_id'),
                'plan_id'=>$this->request->integer('plan_id'),
                'service_request_id'=>$this->request->integer('service_request_id'),'billing_cycle'=>$this->request->string('billing_cycle'),
                'description'=>$this->request->string('description'),'amount'=>$this->request->float('amount'),'gst_rate'=>$this->request->float('gst_rate',18),
                'due_date'=>$this->request->string('due_date'),'notes'=>$this->request->string('notes')
            ],(int)$this->shared['user']['id']);
        }catch(\InvalidArgumentException $e){
            $this->redirectError('/admin/customers/workspace/'.$id.'?tab=billing',$e->getMessage());
        }catch(\Throwable $e){
            error_log('Invoice generation failed: '.$e->getMessage());
            $this->redirectError('/admin/customers/workspace/'.$id.'?tab=billing','Invoice generation failed. Please try again.');
        }
        $this->redirectSuccess('/admin/customers/workspace/'.$id.'?tab=billing','Invoice generated: #'.$invoiceId);
    }
    public function payment(int $id):never
    {
        $this->csrf();$workspace=$this->portal->adminWorkspace($id);if(!$workspace)$this->abort404();$customerId=(int)($workspace['customer']['id']??0);
        if(!$customerId)$this->redirectError('/admin/customers/workspace/'.$id,'This customer has no linked portal account.');
        try{
            $this->portal->recordPayment($customerId,[
                'invoice_id'=>$this->request->integer('invoice_id'),'transaction_id'=>$this->request->string('transaction_id'),
                'method'=>$this->request->string('method','bank_transfer'),'amount'=>$this->request->float('amount'),
                'payment_date'=>str_replace('T',' ',$this->request->string('payment_date')?:date('Y-m-d H:i:s')),'notes'=>$this->request->string('notes')
            ],(int)$this->shared['user']['id']);
        }catch(\InvalidArgumentException $e){
            $this->redirectError('/admin/customers/workspace/'.$id.'?tab=payments',$e->getMessage());
        }catch(\Throwable $e){
            error_log('Payment recording failed: '.$e->getMessage());
            $this->redirectError('/admin/customers/workspace/'.$id.'?tab=payments','Payment could not be recorded. Please try again.');
        }
        $this->redirectSuccess('/admin/customers/workspace/'.$id.'?tab=payments','Payment recorded.');
    }
    public function activateInvoiceSubscription(int $id): never
    {
        $this->csrf();$workspace=$this->portal->adminWorkspace($id);if(!$workspace)$this->abort404();$customerId=(int)($workspace['customer']['id']??0);
        if(!$customerId)$this->redirectError('/admin/customers/workspace/'.$id,'This customer has no linked portal account.');
        try{$this->portal->activatePaidInvoiceSubscription($customerId,$this->request->integer('invoice_id'),$this->request->integer('plan_id'),(int)$this->shared['user']['id']);}
        catch(\InvalidArgumentException $e){$this->redirectError('/admin/customers/workspace/'.$id.'?tab=billing',$e->getMessage());}
        catch(\Throwable $e){error_log('Manual subscription activation failed: '.$e->getMessage());$this->redirectError('/admin/customers/workspace/'.$id.'?tab=billing','Membership could not be activated. Please try again.');}
        $this->redirectSuccess('/admin/customers/workspace/'.$id.'?tab=subscriptions','Membership activated for this paid invoice.');
    }
    public function uploadDocument(int $id): never
    {
        $this->csrf();
        $workspace = $this->portal->adminWorkspace($id);
        if (!$workspace) {
            $this->abort404();
        }
        $customerId = (int) ($workspace['customer']['id'] ?? 0);
        if (!$customerId) {
            $this->redirectError('/admin/customers/workspace/' . $id . '?tab=documents', 'This customer has no linked portal account.');
        }
        $categories = ['personal', 'gst', 'pan', 'company', 'applications', 'contracts', 'invoices', 'others'];
        $statuses = ['uploaded', 'requested', 'verified', 'rejected', 'replaced'];
        $category = $this->request->string('category', 'others');
        if (!in_array($category, $categories, true)) {
            $category = 'others';
        }
        $status = $this->request->string('status', 'uploaded');
        if (!in_array($status, $statuses, true)) {
            $status = 'uploaded';
        }
        $title = mb_substr($this->request->string('title'), 0, 255);
        if ($title === '') {
            $this->redirectError('/admin/customers/workspace/' . $id . '?tab=documents', 'Document name is required.');
        }
        $serviceRequestId = $this->request->integer('service_request_id');
        if ($serviceRequestId > 0) {
            $belongs = false;
            foreach (($workspace['applications'] ?? []) as $app) {
                if ((int) ($app['id'] ?? 0) === $serviceRequestId) {
                    $belongs = true;
                    break;
                }
            }
            if (!$belongs) {
                $this->redirectError('/admin/customers/workspace/' . $id . '?tab=documents', 'The selected application does not belong to this partner.');
            }
        }
        $data = [
            'service_request_id' => $serviceRequestId,
            'category' => $category,
            'document_type' => mb_substr($this->request->string('document_type'), 0, 100),
            'title' => $title,
            'description' => $this->request->string('description'),
            'expires_at' => $this->request->string('expires_at'),
            'status' => $status,
        ];
        $file = null;
        try {
            $file = $this->storage->store($this->request->file('document') ?? [], $customerId);
            $docId = $this->documents->createForCustomer($customerId, $data + $file, (int) $this->shared['user']['id']);
        } catch (\Throwable $e) {
            if ($file) {
                $this->storage->remove($file);
            }
            $this->redirectError(
                '/admin/customers/workspace/' . $id . '?tab=documents',
                $e instanceof \InvalidArgumentException ? $e->getMessage() : 'The document could not be uploaded.'
            );
        }
        $this->notifications->notifyCustomer($customerId, 'document_request', 'New document uploaded', 'Udyam Ventures uploaded a new document to your account.', '/customer/documents');
        $this->portal->logForActor($customerId, (int) $this->shared['user']['id'], 'document_uploaded_by_admin', 'Udyam Ventures uploaded a document to the partner account.', 'document', $docId);
        $this->audit->log((int) $this->shared['user']['id'], 'document_uploaded', 'documents', 'customer_document', $docId, ['customer_id' => $customerId, 'source' => 'admin']);
        $this->redirectSuccess('/admin/customers/workspace/' . $id . '?tab=documents', 'Document uploaded and the partner was notified.');
    }

    public function viewDocument(int $id,int $documentId): never
    {
        $this->serveDocument($id,$documentId,false);
    }
    public function downloadDocument(int $id,int $documentId): never
    {
        $this->serveDocument($id,$documentId,true);
    }
    private function planData():array
    {
        $name=$this->request->string('name');
        $price=max(0,$this->request->float('price'));
        return [
            'name'=>$name,'slug'=>$this->request->string('slug')?:slugify($name),
            'category'=>$this->request->string('category'),'subtitle'=>$this->request->string('subtitle'),
            'badge'=>$this->request->string('badge'),'description'=>$this->request->string('description'),
            'ideal_for'=>$this->request->string('ideal_for'),'highlight_text'=>$this->request->string('highlight_text'),
            'billing_cycle'=>$this->request->string('billing_cycle','yearly'),'price'=>$price,
            'gst_rate'=>min(100,max(0,$this->request->float('gst_rate',18))),
            'gst_inclusive'=>$this->request->boolean('gst_inclusive'),
            'initial_payment'=>$this->request->float('initial_payment')?:$price,
            'followup_payment'=>$this->request->float('followup_payment'),
            'followup_due_days'=>$this->request->integer('followup_due_days'),
            'featured'=>$this->request->boolean('featured'),'benefits'=>$this->request->string('benefits'),
            'disclaimer'=>$this->request->string('disclaimer'),'status'=>$this->request->string('status','draft'),
            'sort_order'=>$this->request->integer('sort_order'),
        ];
    }
    private function csrf():void{if(!csrf_validate()){http_response_code(419);exit('Session expired.');}}
    private function serveDocument(int $recordId,int $documentId,bool $download): never
    {
        $customer=$this->portal->customerForAdminRecord($recordId);$customerId=(int)($customer['id']??0);
        $document=$customerId?$this->portal->documentForCustomer($customerId,$documentId):null;if(!$document)$this->abort404();
        $base=realpath(PUBLIC_PATH);$path=(string)($document['file_path']??'');$absolute=$path!==''?realpath(PUBLIC_PATH.'/'.ltrim($path,'/')):false;
        if(!$base||!$absolute||!str_starts_with($absolute,$base.DIRECTORY_SEPARATOR)||!is_file($absolute))$this->abort404();
        $name=str_replace(["\r","\n",'"'],'',basename((string)($document['original_name']??$document['stored_name']??'document')));
        $mime=(string)($document['mime_type']??'application/octet-stream');
        header('Content-Type: '.$mime);header('Content-Length: '.(string)filesize($absolute));header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');
        header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.$name.'"');
        $this->portal->log($customerId,$download?'admin_document_downloaded':'admin_document_viewed',($download?'Admin downloaded ':'Admin viewed ').'a partner document.','document',$documentId);
        readfile($absolute);exit;
    }
}
