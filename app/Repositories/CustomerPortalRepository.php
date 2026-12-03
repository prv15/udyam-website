<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CustomerPortalRepository
{
    private array $tableCache = [];
    private array $columnCache = [];

    public function __construct(private readonly PDO $db)
    {
    }

    public function hasTable(string $table): bool
    {
        if (array_key_exists($table, $this->tableCache)) {
            return $this->tableCache[$table];
        }
        $statement = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $statement->execute([$table]);
        return $this->tableCache[$table] = (int) $statement->fetchColumn() > 0;
    }

    public function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (array_key_exists($key, $this->columnCache)) {
            return $this->columnCache[$key];
        }
        $statement = $this->db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $statement->execute([$table, $column]);
        return $this->columnCache[$key] = (int) $statement->fetchColumn() > 0;
    }

    public function findCustomerByEmail(string $email): ?array
    {
        $extra = $this->profileEnhancementSelect();
        $statement = $this->db->prepare(
            "SELECT u.*, p.company_name, p.mobile, p.email_verified_at, p.logo_path,
                    p.profile_photo_path, p.preferred_communication, p.contact_person,
                    p.business_type, p.gst_number, p.pan_number, p.address_line_1,
                    p.address_line_2, p.city, p.state, p.postal_code, p.country, p.annual_turnover_range,
                    p.customer_record_id{$extra}
             FROM users u
             LEFT JOIN customer_profiles p ON p.user_id = u.id
             WHERE LOWER(u.email) = LOWER(:email) AND u.user_type = 'customer'
               AND u.deleted_at IS NULL LIMIT 1"
        );
        $statement->execute(['email' => $email]);
        return $statement->fetch() ?: null;
    }

    public function emailExists(string $email): bool
    {
        $statement=$this->db->prepare('SELECT id,user_type,deleted_at FROM users WHERE LOWER(email)=LOWER(?) LIMIT 1');
        $statement->execute([$email]);$user=$statement->fetch();
        if(!$user||!empty($user['deleted_at']))return false;
        if($user['user_type']!=='customer')return true;
        $record=$this->db->prepare(
            "SELECT COUNT(*) FROM admin_records WHERE module='customers' AND deleted_at IS NULL
             AND (CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id')) AS UNSIGNED)=? OR LOWER(JSON_UNQUOTE(JSON_EXTRACT(data,'$.email')))=LOWER(?))"
        );
        $record->execute([(int)$user['id'],$email]);
        return (int)$record->fetchColumn()>0;
    }

    public function findCustomer(int $id): ?array
    {
        $extra = $this->profileEnhancementSelect();
        $statement = $this->db->prepare(
            "SELECT u.id, u.first_name, u.last_name, u.email, u.status, u.created_at,
                    p.id AS profile_id, p.customer_record_id, p.company_name, p.mobile,
                    p.gst_number, p.pan_number, p.address_line_1, p.address_line_2,
                    p.city, p.state, p.postal_code, p.country, p.logo_path,
                    p.profile_photo_path, p.contact_person, p.business_type,
                    p.social_links, p.preferred_communication, p.annual_turnover_range, p.email_verified_at,
                    p.last_login_at, p.created_at AS profile_created_at,
                    p.updated_at AS profile_updated_at{$extra}
             FROM users u LEFT JOIN customer_profiles p ON p.user_id = u.id
             WHERE u.id = :id AND u.user_type = 'customer' AND u.deleted_at IS NULL LIMIT 1"
        );
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    private function profileEnhancementSelect(): string
    {
        $cols = [];
        foreach ([
            'organization_registration_year', 'mou_status', 'mou_signed_date',
            'mou_pending_with', 'mou_pending_reason', 'mou_last_followup_date',
            'mou_next_followup_date', 'mou_remarks', 'mou_document_id', 'udyam_rating',
        ] as $column) {
            if ($this->hasColumn('customer_profiles', $column)) {
                $cols[] = 'p.' . $column;
            }
        }
        return $cols === [] ? '' : ', ' . implode(', ', $cols);
    }

    public function createCustomer(array $data): int
    {
        $this->db->beginTransaction();
        try {
            [$firstName, $lastName] = $this->splitName((string) $data['full_name']);
            $email=strtolower((string)$data['email']);
            $findUser=$this->db->prepare('SELECT id,user_type,deleted_at FROM users WHERE LOWER(email)=LOWER(?) LIMIT 1 FOR UPDATE');
            $findUser->execute([$email]);$existingUser=$findUser->fetch();
            if($existingUser){
                if($existingUser['user_type']!=='customer'){
                    throw new \InvalidArgumentException('An account already exists for this email.');
                }
                $id=(int)$existingUser['id'];
                if(empty($existingUser['deleted_at'])){
                    $liveRecord=$this->db->prepare(
                        "SELECT COUNT(*) FROM admin_records WHERE module='customers' AND deleted_at IS NULL
                         AND (CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id')) AS UNSIGNED)=? OR LOWER(JSON_UNQUOTE(JSON_EXTRACT(data,'$.email')))=LOWER(?))"
                    );
                    $liveRecord->execute([$id,$email]);
                    if((int)$liveRecord->fetchColumn()>0)throw new \InvalidArgumentException('An account already exists for this email.');
                }
                $this->db->prepare(
                    "UPDATE users SET first_name=?,last_name=?,password=?,user_type='customer',status='active',deleted_at=NULL,updated_at=NOW() WHERE id=?"
                )->execute([$firstName,$lastName,(string)$data['password'],$id]);
            }else{
                $user=$this->db->prepare(
                    "INSERT INTO users (first_name,last_name,email,password,user_type,status)
                     VALUES (:first_name,:last_name,:email,:password,'customer','active')"
                );
                $user->execute(['first_name'=>$firstName,'last_name'=>$lastName,'email'=>$email,'password'=>(string)$data['password']]);
                $id=(int)$this->db->lastInsertId();
            }
            $companyType = \App\Config\PartnerOptions::normalizeCompanyType((string) ($data['company_type'] ?? ''));
            $companyTypeOther = $companyType === 'other' ? mb_substr(trim((string) ($data['company_type_other'] ?? '')), 0, 80) : '';
            $businessType = \App\Config\PartnerOptions::formatStorageValue($companyType, $companyTypeOther);
            $findRecord=$this->db->prepare(
                "SELECT id,data FROM admin_records WHERE module='customers'
                 AND (CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.user_id')) AS UNSIGNED)=? OR LOWER(JSON_UNQUOTE(JSON_EXTRACT(data,'$.email')))=LOWER(?))
                 ORDER BY (deleted_at IS NULL) DESC,id DESC LIMIT 1 FOR UPDATE"
            );
            $findRecord->execute([$id,$email]);$existing=$findRecord->fetch();
            $recordData=array_merge($existing?(json_decode((string)$existing['data'],true)?:[]):[],[
                'user_id'=>$id,'email'=>$email,'phone'=>$data['mobile']?:null,
                'company'=>$data['company_name']?:null,
                'company_type'=>$companyType!==''?$companyType:null,
                'company_type_other'=>$companyTypeOther!==''?$companyTypeOther:null,
                'joined_at'=>date('Y-m-d'),
            ]);
            if($existing){
                $recordId=(int)$existing['id'];
                $this->db->prepare("UPDATE admin_records SET title=?,status='active',data=?,deleted_at=NULL,updated_at=NOW() WHERE id=?")
                    ->execute([$data['full_name'],json_encode($recordData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$recordId]);
            }else{
                $record=$this->db->prepare("INSERT INTO admin_records (module,title,slug,status,data) VALUES ('customers',:title,:slug,'active',:data)");
                $record->execute(['title'=>$data['full_name'],'slug'=>'customer-'.$id,'data'=>json_encode($recordData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
                $recordId=(int)$this->db->lastInsertId();
            }
            $profile=$this->db->prepare('SELECT id FROM customer_profiles WHERE user_id=? LIMIT 1 FOR UPDATE');
            $profile->execute([$id]);$profileId=$profile->fetchColumn();
            if($profileId){
                $this->db->prepare('UPDATE customer_profiles SET customer_record_id=?,company_name=?,mobile=?,contact_person=?,business_type=?,email_verified_at=NULL,updated_at=NOW() WHERE id=?')
                    ->execute([$recordId,$data['company_name']?:null,$data['mobile']?:null,$data['full_name'],$businessType!==''?$businessType:null,(int)$profileId]);
            }else{
                $this->db->prepare('INSERT INTO customer_profiles (user_id,customer_record_id,company_name,mobile,contact_person,business_type) VALUES (?,?,?,?,?,?)')
                    ->execute([$id,$recordId,$data['company_name']?:null,$data['mobile']?:null,$data['full_name'],$businessType!==''?$businessType:null]);
            }
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function deleteCustomerRecords(array $recordIds): int
    {
        $recordIds=array_values(array_unique(array_filter(array_map('intval',$recordIds),static fn(int $id):bool=>$id>0)));
        if($recordIds===[])return 0;
        $placeholders=implode(',',array_fill(0,count($recordIds),'?'));
        $this->db->beginTransaction();
        try{
            $statement=$this->db->prepare("SELECT id,data FROM admin_records WHERE module='customers' AND deleted_at IS NULL AND id IN ({$placeholders}) FOR UPDATE");
            $statement->execute($recordIds);$records=$statement->fetchAll();
            foreach($records as $record){
                $data=json_decode((string)$record['data'],true)?:[];
                $userId=(int)($data['user_id']??0);
                if($userId>0){
                    $this->db->prepare("UPDATE users SET status='inactive',deleted_at=NOW(),updated_at=NOW() WHERE id=? AND user_type='customer' AND deleted_at IS NULL")
                        ->execute([$userId]);
                }elseif(!empty($data['email'])){
                    $this->db->prepare("UPDATE users SET status='inactive',deleted_at=NOW(),updated_at=NOW() WHERE LOWER(email)=LOWER(?) AND user_type='customer' AND deleted_at IS NULL")
                        ->execute([(string)$data['email']]);
                }
            }
            $delete=$this->db->prepare("UPDATE admin_records SET deleted_at=NOW(),updated_at=NOW() WHERE module='customers' AND deleted_at IS NULL AND id IN ({$placeholders})");
            $delete->execute($recordIds);$count=$delete->rowCount();
            $this->db->commit();return $count;
        }catch(\Throwable $exception){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $exception;
        }
    }

    public function createToken(int $userId, string $purpose, string $plainToken, \DateTimeImmutable $expires): void
    {
        $this->db->prepare(
            'UPDATE customer_auth_tokens SET used_at = NOW()
             WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
        )->execute(['user_id' => $userId, 'purpose' => $purpose]);
        $this->db->prepare(
            'INSERT INTO customer_auth_tokens (user_id,token_hash,purpose,expires_at)
             VALUES (:user_id,:token_hash,:purpose,:expires_at)'
        )->execute([
            'user_id' => $userId, 'token_hash' => hash('sha256', $plainToken),
            'purpose' => $purpose, 'expires_at' => $expires->format('Y-m-d H:i:s'),
        ]);
    }

    public function consumeToken(string $plainToken, string $purpose): ?int
    {
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(
                'SELECT id,user_id FROM customer_auth_tokens
                 WHERE token_hash = :hash AND purpose = :purpose AND used_at IS NULL
                   AND expires_at > NOW() LIMIT 1 FOR UPDATE'
            );
            $statement->execute(['hash' => hash('sha256', $plainToken), 'purpose' => $purpose]);
            $token = $statement->fetch();
            if (!$token) {
                $this->db->rollBack();
                return null;
            }
            $this->db->prepare('UPDATE customer_auth_tokens SET used_at = NOW() WHERE id = :id')
                ->execute(['id' => $token['id']]);
            $this->db->commit();
            return (int) $token['user_id'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function verifyEmail(int $userId): void
    {
        $this->db->prepare('UPDATE customer_profiles SET email_verified_at = COALESCE(email_verified_at,NOW()) WHERE user_id = :id')
            ->execute(['id' => $userId]);
    }

    public function updatePassword(int $userId, string $hash): void
    {
        $this->db->prepare('UPDATE users SET password = :password WHERE id = :id AND user_type = "customer"')
            ->execute(['password' => $hash, 'id' => $userId]);
    }

    public function touchLogin(int $userId): void
    {
        $this->db->prepare('UPDATE customer_profiles SET last_login_at = NOW() WHERE user_id = :id')
            ->execute(['id' => $userId]);
    }

    public function tooManyAttempts(string $identity, string $action, int $limit = 5, int $minutes = 15): bool
    {
        $hash = hash('sha256', strtolower($identity));
        $statement = $this->db->prepare(
            'SELECT COUNT(*) FROM customer_auth_attempts
             WHERE identity_hash = :hash AND action = :action
               AND attempted_at >= :cutoff'
        );
        $statement->execute([
            'hash' => $hash,
            'action' => $action,
            'cutoff' => (new \DateTimeImmutable("-{$minutes} minutes"))->format('Y-m-d H:i:s'),
        ]);
        return (int) $statement->fetchColumn() >= $limit;
    }

    public function recordAttempt(string $identity, string $action): void
    {
        $this->db->prepare('INSERT INTO customer_auth_attempts (identity_hash,action) VALUES (:hash,:action)')
            ->execute(['hash' => hash('sha256', strtolower($identity)), 'action' => $action]);
    }

    public function clearAttempts(string $identity, string $action): void
    {
        $this->db->prepare('DELETE FROM customer_auth_attempts WHERE identity_hash = :hash AND action = :action')
            ->execute(['hash' => hash('sha256', strtolower($identity)), 'action' => $action]);
    }

    public function dashboard(int $customerId): array
    {
        $months = [];
        for ($offset = 5; $offset >= 0; $offset--) {
            $date = new \DateTimeImmutable("first day of -{$offset} months");
            $months[$date->format('Y-m')] = ['label' => $date->format('M'), 'value' => 0.0];
        }
        foreach ($this->all(
            "SELECT DATE_FORMAT(payment_date,'%Y-%m') period,SUM(amount) amount
             FROM customer_payments WHERE customer_id=? AND status='successful'
               AND payment_date >= DATE_FORMAT(DATE_SUB(CURDATE(),INTERVAL 5 MONTH),'%Y-%m-01')
             GROUP BY DATE_FORMAT(payment_date,'%Y-%m') ORDER BY period",
            [$customerId]
        ) as $row) {
            if (isset($months[(string) $row['period']])) {
                $months[(string) $row['period']]['value'] = (float) $row['amount'];
            }
        }

        return [
            'profile' => $this->one(
                'SELECT city,state,email_verified_at,company_name,mobile,contact_person,gst_number,address_line_1 FROM customer_profiles WHERE user_id=? LIMIT 1',
                [$customerId]
            ),
            'tenders' => array_map(
                function (array $record): array {
                    $data = json_decode((string) ($record['data'] ?? ''), true);
                    return array_merge($record, is_array($data) ? $data : []);
                },
                $this->all(
                    "SELECT * FROM admin_records
                     WHERE module='tenders' AND status IN ('published','active') AND deleted_at IS NULL
                     ORDER BY sort_order, created_at DESC LIMIT 6"
                )
            ),
            'subscription' => $this->one(
                "SELECT cs.*,sp.name plan_name,sp.benefits FROM customer_subscriptions cs
                 JOIN subscription_plans sp ON sp.id=cs.plan_id
                 WHERE cs.customer_id=? AND cs.status='active' ORDER BY cs.expires_at DESC LIMIT 1",
                [$customerId]
            ),
            'pendingApplications' => $this->scalar(
                "SELECT COUNT(*) FROM customer_service_requests WHERE customer_id=? AND status IN ('submitted','under_review','information_requested','in_progress')",
                [$customerId]
            ),
            'approvedServices' => $this->scalar(
                "SELECT COUNT(*) FROM customer_service_requests WHERE customer_id=? AND status IN ('approved','in_progress','completed')",
                [$customerId]
            ),
            'outstanding' => $this->scalar(
                "SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM customer_invoices
                 WHERE customer_id=? AND status IN ('issued','partial','overdue')",
                [$customerId]
            ),
            'invoices' => $this->all(
                'SELECT * FROM customer_invoices WHERE customer_id=? ORDER BY issue_date DESC,id DESC LIMIT 5',
                [$customerId]
            ),
            'notifications' => $this->all(
                'SELECT * FROM customer_notifications WHERE customer_id=? AND archived_at IS NULL ORDER BY created_at DESC LIMIT 5',
                [$customerId]
            ),
            'unreadNotifications' => $this->scalar(
                'SELECT COUNT(*) FROM customer_notifications WHERE customer_id=? AND read_at IS NULL AND archived_at IS NULL',
                [$customerId]
            ),
            'applicationStatus' => $this->all(
                'SELECT status,COUNT(*) total FROM customer_service_requests WHERE customer_id=? GROUP BY status',
                [$customerId]
            ),
            'billingTrend' => [
                'labels' => array_column($months, 'label'),
                'values' => array_column($months, 'value'),
            ],
            'activity' => $this->all(
                'SELECT * FROM customer_activity_logs WHERE customer_id=? ORDER BY created_at DESC LIMIT 8',
                [$customerId]
            ),
        ];
    }

    public function plans(): array
    {
        return $this->all("SELECT * FROM subscription_plans WHERE status='active' AND deleted_at IS NULL ORDER BY sort_order,name");
    }

    public function plan(int $id, bool $activeOnly = true): ?array
    {
        $sql='SELECT * FROM subscription_plans WHERE id=? AND deleted_at IS NULL';
        if($activeOnly)$sql.=" AND status='active'";
        return $this->one($sql.' LIMIT 1',[$id]);
    }

    public function services(): array
    {
        return $this->all("SELECT * FROM admin_records WHERE module='services' AND status IN ('published','active') AND deleted_at IS NULL ORDER BY sort_order,title");
    }

    public function applications(int $customerId): array
    {
        return $this->all(
            'SELECT r.*,a.title service_title,u.first_name assigned_first_name,u.last_name assigned_last_name
             FROM customer_service_requests r JOIN admin_records a ON a.id=r.service_record_id
             LEFT JOIN users u ON u.id=r.assigned_user_id WHERE r.customer_id=?
             ORDER BY r.submitted_at DESC',
            [$customerId]
        );
    }

    public function applyForService(int $customerId, int $serviceId, string $projectName, string $remarks): int
    {
        $service = $this->one("SELECT id,title FROM admin_records WHERE id=? AND module='services' AND status IN ('published','active') AND deleted_at IS NULL", [$serviceId]);
        if (!$service) throw new \InvalidArgumentException('Service not found.');
        $number = 'UDY-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $this->db->beginTransaction();
        try {
            $application = $this->db->prepare(
                "INSERT INTO admin_records (module,title,slug,status,data)
                 VALUES ('applications',:title,:slug,'submitted',:data)"
            );
            $application->execute([
                'title' => $projectName ?: $service['title'],
                'slug' => strtolower($number),
                'data' => json_encode([
                    'customer_id' => $customerId, 'application_type' => $service['title'],
                    'reference' => $number, 'notes' => $remarks, 'submitted_at' => date('Y-m-d'),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $applicationId = (int) $this->db->lastInsertId();
            $request = $this->db->prepare(
                'INSERT INTO customer_service_requests
                 (customer_id,service_record_id,application_record_id,application_number,project_name,customer_remarks)
                 VALUES (?,?,?,?,?,?)'
            );
            $request->execute([$customerId,$serviceId,$applicationId,$number,$projectName ?: $service['title'],$remarks ?: null]);
            $requestId = (int) $this->db->lastInsertId();
            $this->db->prepare(
                "INSERT INTO customer_application_timeline
                 (service_request_id,status,title,remarks,visible_to_customer,created_by)
                 VALUES (?,'submitted','Application submitted',?,1,?)"
            )->execute([$requestId,$remarks ?: null,$customerId]);
            $this->db->commit();
            return $requestId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function application(int $customerId, int $id): ?array
    {
        $request = $this->one(
            'SELECT r.*,s.title service_title,u.first_name assigned_first_name,u.last_name assigned_last_name
             FROM customer_service_requests r JOIN admin_records s ON s.id=r.service_record_id
             LEFT JOIN users u ON u.id=r.assigned_user_id WHERE r.id=? AND r.customer_id=? LIMIT 1',
            [$id,$customerId]
        );
        if (!$request) return null;
        $request['timeline'] = $this->all(
            'SELECT * FROM customer_application_timeline WHERE service_request_id=? AND visible_to_customer=1 ORDER BY created_at',
            [$id]
        );
        $request['documents'] = $this->all(
            'SELECT * FROM customer_documents WHERE service_request_id=? AND customer_id=? AND deleted_at IS NULL ORDER BY created_at DESC',
            [$id,$customerId]
        );
        return $request;
    }

    public function subscribe(int $customerId, int $planId): int
    {
        $plan = $this->one("SELECT * FROM subscription_plans WHERE id=? AND status='active' AND deleted_at IS NULL", [$planId]);
        if (!$plan) throw new \InvalidArgumentException('Plan not found.');
        $months = ['monthly'=>1,'quarterly'=>3,'half_yearly'=>6,'yearly'=>12,'one_time'=>1200][$plan['billing_cycle']] ?? 12;
        $statement = $this->db->prepare(
            "INSERT INTO customer_subscriptions (customer_id,plan_id,status,starts_at,expires_at,amount)
             VALUES (?,?,'pending',CURDATE(),DATE_ADD(CURDATE(),INTERVAL ? MONTH),?)"
        );
        $statement->execute([$customerId,$planId,$months,$plan['price']]);
        return (int) $this->db->lastInsertId();
    }

    public function startSubscriptionCheckout(int $customerId, int $planId): array
    {
        $plan=$this->plan($planId);
        if(!$plan)throw new \InvalidArgumentException('Subscription plan not found.');
        $offerStatement=$this->db->prepare("SELECT o.*,co.expires_at customer_offer_expires_at FROM customer_offers co JOIN partner_offers o ON o.id=co.offer_id WHERE co.customer_id=? AND o.target_type='subscription' AND o.target_id=? AND co.status='active' AND co.expires_at>NOW() ORDER BY co.applied_at DESC LIMIT 1");$offerStatement->execute([$customerId,$planId]);$appliedOffer=$offerStatement->fetch()?:null;
        $charge=round((float)($appliedOffer?$appliedOffer['offer_price']:($plan['initial_payment']?:$plan['price'])),2);
        if($charge<=0)throw new \InvalidArgumentException('This subscription plan is not available for online checkout.');
        $gstRate=round((float)$plan['gst_rate'],2);
        if((int)($plan['gst_inclusive']??0)===1){
            $total=$charge;
            $taxable=round($total/(1+($gstRate/100)),2);
            $gst=round($total-$taxable,2);
        }else{
            $taxable=$charge;
            $gst=round($taxable*$gstRate/100,2);
            $total=$taxable+$gst;
        }
        $months=['monthly'=>1,'quarterly'=>3,'half_yearly'=>6,'yearly'=>12,'one_time'=>1200][$plan['billing_cycle']]??12;
        $invoiceToken=bin2hex(random_bytes(32));
        $orderToken=bin2hex(random_bytes(32));
        $number='UV/'.date('Y-m').'/' . str_pad((string)((int)$this->scalar('SELECT COUNT(*)+1 FROM customer_invoices')),4,'0',STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(2)));
        $cgst=round($gst/2,2);
        $sgst=round($gst-$cgst,2);
        $this->db->beginTransaction();
        try{
            $this->one("SELECT id FROM users WHERE id=? AND user_type='customer' LIMIT 1 FOR UPDATE",[$customerId]);
            if($this->one("SELECT id FROM customer_subscriptions WHERE customer_id=? AND status='active' AND (expires_at IS NULL OR expires_at>=CURDATE()) LIMIT 1",[$customerId])){
                throw new \InvalidArgumentException('You already have an active subscription. Request a cancellation or pause before choosing another plan.');
            }
            $existing=$this->one(
                "SELECT po.id order_id,po.public_token order_token,po.invoice_id,po.subscription_id,po.amount,po.checkout_url,
                        i.public_token invoice_token
                 FROM customer_payment_orders po JOIN customer_subscriptions cs ON cs.id=po.subscription_id
                 JOIN customer_invoices i ON i.id=po.invoice_id
                 WHERE po.customer_id=? AND cs.plan_id=? AND cs.status='pending' AND po.status IN ('created','pending')
                   AND (po.expires_at IS NULL OR po.expires_at>NOW()) ORDER BY po.id DESC LIMIT 1 FOR UPDATE",
                [$customerId,$planId]
            );
            if($existing&&!empty($existing['checkout_url'])){
                $this->db->commit();
                return array_merge($existing,['currency'=>'INR','plan'=>$plan,'resume'=>true]);
            }
            if($existing){
                $this->db->prepare("UPDATE customer_payment_orders SET status='failed',failure_reason='Gateway checkout was not initialized.' WHERE id=? AND status='created'")->execute([(int)$existing['order_id']]);
                $this->db->prepare("UPDATE customer_invoices SET status='cancelled' WHERE id=? AND status='issued'")->execute([(int)$existing['invoice_id']]);
                $this->db->prepare("UPDATE customer_subscriptions SET status='cancelled' WHERE id=? AND status='pending'")->execute([(int)$existing['subscription_id']]);
            }
            $this->db->prepare("UPDATE customer_subscriptions cs JOIN customer_payment_orders po ON po.subscription_id=cs.id SET cs.status='cancelled',po.status='expired' WHERE cs.customer_id=? AND cs.status='pending' AND po.status IN ('created','pending') AND po.expires_at<=NOW()")
                ->execute([$customerId]);
            $this->db->prepare(
                "INSERT INTO customer_subscriptions (customer_id,plan_id,status,starts_at,expires_at,amount)
                 VALUES (?,?,'pending',CURDATE(),DATE_ADD(CURDATE(),INTERVAL ? MONTH),?)"
            )->execute([$customerId,$planId,$months,$plan['price']]);
            $subscriptionId=(int)$this->db->lastInsertId();
            if($appliedOffer)$this->db->prepare('UPDATE customer_subscriptions SET expires_at=? WHERE id=?')->execute([date('Y-m-d',strtotime((string)$appliedOffer['customer_offer_expires_at'])),$subscriptionId]);
            $this->db->prepare(
                'INSERT INTO customer_invoices
                 (customer_id,subscription_id,invoice_number,public_token,invoice_type,billing_cycle,installment_number,
                  subtotal,taxable_amount,cgst,sgst,total_amount,status,issue_date,due_date,notes)
                 VALUES (?,?,?,?,"subscription",?,1,?,?,?,?,?,"issued",CURDATE(),CURDATE(),?)'
            )->execute([
                $customerId,$subscriptionId,$number,$invoiceToken,$plan['billing_cycle'],$charge,$taxable,
                $cgst,$sgst,$total,
                !empty($plan['followup_payment'])
                    ? 'Initial instalment. A follow-up invoice will be due after '.(int)$plan['followup_due_days'].' days.'
                    : 'Subscription payment for '.$plan['name'].'.',
            ]);
            $invoiceId=(int)$this->db->lastInsertId();
            $this->db->prepare(
                'INSERT INTO customer_invoice_items (invoice_id,description,quantity,unit_price,gst_rate,line_total)
                 VALUES (?,?,1,?,?,?)'
            )->execute([$invoiceId,$plan['name'].(!empty($plan['followup_payment'])?' - Initial instalment':''),$taxable,$gstRate,$total]);
            $this->db->prepare(
                'INSERT INTO customer_payment_orders
                 (customer_id,invoice_id,subscription_id,public_token,amount,status,expires_at)
                 VALUES (?,?,?,?,?,"created",DATE_ADD(NOW(),INTERVAL 30 MINUTE))'
            )->execute([$customerId,$invoiceId,$subscriptionId,$orderToken,$total]);
            $orderId=(int)$this->db->lastInsertId();
            $this->db->commit();
            return [
                'order_id'=>$orderId,'order_token'=>$orderToken,'invoice_id'=>$invoiceId,
                'invoice_token'=>$invoiceToken,'subscription_id'=>$subscriptionId,'amount'=>$total,
                'currency'=>'INR','plan'=>$plan,
            ];
        }catch(\Throwable $e){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $e;
        }
    }

    public function attachGatewayOrder(int $orderId, array $gateway): void
    {
        $statement=$this->db->prepare(
            'UPDATE customer_payment_orders SET provider_order_id=?,provider_session_id=?,checkout_url=?,
             request_payload=?,response_payload=?,status="pending" WHERE id=? AND status="created"'
        );$statement->execute([
            $gateway['provider_order_id']??null,$gateway['provider_session_id']??null,
            $gateway['checkout_url']??null,json_encode($gateway['request']??[],JSON_UNESCAPED_SLASHES),
            json_encode($gateway['response']??[],JSON_UNESCAPED_SLASHES),$orderId,
        ]);
        if($statement->rowCount()!==1)throw new \RuntimeException('The payment order could not be activated. Please start checkout again.');
    }

    public function startInvoiceCheckout(int $customerId, int $invoiceId): array
    {
        $this->db->beginTransaction();
        try{
            $invoice=$this->one(
                "SELECT i.*,sp.name subscription_name,sr.project_name,svc.title service_name
                 FROM customer_invoices i
                 LEFT JOIN customer_subscriptions cs ON cs.id=i.subscription_id
                 LEFT JOIN subscription_plans sp ON sp.id=cs.plan_id
                 LEFT JOIN customer_service_requests sr ON sr.id=i.service_request_id
                 LEFT JOIN admin_records svc ON svc.id=sr.service_record_id
                 WHERE i.id=? AND i.customer_id=? LIMIT 1 FOR UPDATE",
                [$invoiceId,$customerId]
            );
            if(!$invoice)throw new \InvalidArgumentException('Invoice not found.');
            if(!in_array($invoice['status'],['issued','partial','overdue'],true))throw new \InvalidArgumentException('This invoice is not available for payment.');
            $amount=round((float)$invoice['total_amount']-(float)$invoice['paid_amount'],2);
            if($amount<=0)throw new \InvalidArgumentException('This invoice has no outstanding balance.');
            $existing=$this->one(
                "SELECT id order_id,public_token order_token,invoice_id,subscription_id,amount,checkout_url
                 FROM customer_payment_orders WHERE customer_id=? AND invoice_id=? AND status IN ('created','pending')
                   AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY id DESC LIMIT 1 FOR UPDATE",[$customerId,$invoiceId]
            );
            if($existing&&!empty($existing['checkout_url'])){
                $this->db->commit();
                return array_merge($existing,['invoice_token'=>(string)($invoice['public_token']??''),'currency'=>'INR','description'=>$invoice['subscription_name']??$invoice['service_name']??$invoice['project_name']??('Invoice '.$invoice['invoice_number']),'resume'=>true]);
            }
            $invoiceToken=(string)($invoice['public_token']??'');
            if($invoiceToken===''){
                $invoiceToken=bin2hex(random_bytes(32));
                $this->db->prepare('UPDATE customer_invoices SET public_token=? WHERE id=?')->execute([$invoiceToken,$invoiceId]);
            }
            $orderToken=bin2hex(random_bytes(32));
            $this->db->prepare(
                'INSERT INTO customer_payment_orders
                 (customer_id,invoice_id,subscription_id,public_token,amount,status,expires_at)
                 VALUES (?,?,?,?,?,"created",DATE_ADD(NOW(),INTERVAL 30 MINUTE))'
            )->execute([$customerId,$invoiceId,$invoice['subscription_id']?:null,$orderToken,$amount]);
            $orderId=(int)$this->db->lastInsertId();
            $this->db->commit();
            return [
                'order_id'=>$orderId,'order_token'=>$orderToken,'invoice_id'=>$invoiceId,
                'invoice_token'=>$invoiceToken,'subscription_id'=>$invoice['subscription_id']?:null,
                'amount'=>$amount,'currency'=>'INR',
                'description'=>$invoice['subscription_name']??$invoice['service_name']??$invoice['project_name']??('Invoice '.$invoice['invoice_number']),
            ];
        }catch(\Throwable $e){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $e;
        }
    }

    public function paymentOrder(int $customerId, string $token): ?array
    {
        return $this->one(
            "SELECT po.*,i.invoice_number,i.public_token invoice_token,i.total_amount,i.status invoice_status,
                    COALESCE(sp.name,svc.title,sr.project_name,'Udyam Invoice') plan_name,
                    COALESCE(sp.subtitle,'Service Invoice') plan_subtitle,sp.badge plan_badge
             FROM customer_payment_orders po
             JOIN customer_invoices i ON i.id=po.invoice_id
             LEFT JOIN customer_subscriptions cs ON cs.id=po.subscription_id
             LEFT JOIN subscription_plans sp ON sp.id=cs.plan_id
             LEFT JOIN customer_service_requests sr ON sr.id=i.service_request_id
             LEFT JOIN admin_records svc ON svc.id=sr.service_record_id
             WHERE po.customer_id=? AND po.public_token=? LIMIT 1",
            [$customerId,$token]
        );
    }

    public function paymentOrderByProviderId(string $providerOrderId): ?array
    {
        return $this->one(
            'SELECT * FROM customer_payment_orders WHERE provider_order_id=? OR provider_session_id=? LIMIT 1',
            [$providerOrderId,$providerOrderId]
        );
    }

    public function pendingPaymentOrderForCustomer(int $customerId): ?array
    {
        return $this->one(
            "SELECT * FROM customer_payment_orders
             WHERE customer_id=? AND status IN ('created','pending','failed','expired')
               AND provider_order_id IS NOT NULL
               AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)
             ORDER BY id DESC LIMIT 1",
            [$customerId]
        );
    }

    public function completePaymentOrder(int $orderId, string $transactionId, array $payload = []): array
    {
        $this->db->beginTransaction();
        try{
            $order=$this->one('SELECT * FROM customer_payment_orders WHERE id=? LIMIT 1 FOR UPDATE',[$orderId]);
            if(!$order)throw new \InvalidArgumentException('Payment order not found.');
            $invoice=$this->one('SELECT * FROM customer_invoices WHERE id=? LIMIT 1 FOR UPDATE',[(int)$order['invoice_id']]);
            if(!$invoice)throw new \RuntimeException('Invoice not found for payment order.');
            if($order['status']==='paid'){
                // Idempotent callbacks must also heal any legacy partial transition where the
                // order was marked paid but its linked invoice/subscription remained pending.
                $this->db->prepare('UPDATE customer_invoices SET paid_amount=total_amount,status="paid",paid_at=COALESCE(paid_at,NOW()) WHERE id=?')
                    ->execute([(int)$order['invoice_id']]);
                if(!empty($order['subscription_id'])){
                    $this->db->prepare(
                        'UPDATE customer_subscriptions
                         SET expires_at=IF(expires_at IS NULL,NULL,DATE_ADD(CURDATE(),INTERVAL GREATEST(1,DATEDIFF(expires_at,starts_at)) DAY)),
                             starts_at=CURDATE(),status="active"
                         WHERE id=? AND status<>"active"'
                    )
                        ->execute([(int)$order['subscription_id']]);
                }
                $this->db->commit();
                return ['invoice_id'=>(int)$invoice['id'],'invoice_token'=>(string)$invoice['public_token'],'customer_id'=>(int)$order['customer_id'],'already_paid'=>true];
            }
            // Verified provider success is authoritative and may heal an earlier timeout,
            // failed callback, or expiry because gateway events can arrive out of order.
            $amount=round((float)$order['amount'],2);
            $receipt='UVR/'.date('Ymd').'/' . strtoupper(bin2hex(random_bytes(3)));
            $existingPayment=$transactionId!==''?$this->one('SELECT * FROM customer_payments WHERE transaction_id=? LIMIT 1 FOR UPDATE',[$transactionId]):null;
            if($existingPayment&&(int)$existingPayment['invoice_id']!==(int)$order['invoice_id'])throw new \RuntimeException('The gateway transaction is already linked to another invoice.');
            if(!$existingPayment){$this->db->prepare(
                'INSERT INTO customer_payments
                 (customer_id,invoice_id,transaction_id,method,amount,status,payment_date,receipt_number,notes)
                 VALUES (?,?,?,"gateway",?,"successful",NOW(),?,"PayYantra checkout")'
            )->execute([(int)$order['customer_id'],(int)$order['invoice_id'],$transactionId,$amount,$receipt]);}
            $this->db->prepare('UPDATE customer_invoices SET paid_amount=total_amount,status="paid",paid_at=NOW() WHERE id=?')
                ->execute([(int)$order['invoice_id']]);
            $this->db->prepare('UPDATE customer_payment_orders SET status="paid",paid_at=COALESCE(paid_at,NOW()),failure_reason=NULL,callback_payload=? WHERE id=?')
                ->execute([json_encode($payload,JSON_UNESCAPED_SLASHES),$orderId]);
            if(!empty($order['subscription_id'])){
                $this->db->prepare(
                    'UPDATE customer_subscriptions
                     SET expires_at=IF(expires_at IS NULL,NULL,DATE_ADD(CURDATE(),INTERVAL GREATEST(1,DATEDIFF(expires_at,starts_at)) DAY)),
                         starts_at=CURDATE(),status="active" WHERE id=?'
                )
                    ->execute([(int)$order['subscription_id']]);
            }
            $this->db->prepare(
                'INSERT INTO customer_notifications (customer_id,type,title,message,action_url)
                 VALUES (?,"invoice","Payment received",?,?)'
            )->execute([
                (int)$order['customer_id'],'Payment for invoice '.$invoice['invoice_number'].' was successful.',
                '/customer/billing/invoices/'.$invoice['id'],
            ]);
            $this->db->commit();
            return ['invoice_id'=>(int)$invoice['id'],'invoice_token'=>(string)$invoice['public_token'],'customer_id'=>(int)$order['customer_id'],'already_paid'=>false];
        }catch(\Throwable $e){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $e;
        }
    }

    public function failPaymentOrder(int $orderId, string $reason, array $payload = []): void
    {
        $this->db->beginTransaction();
        try{
            $order=$this->one('SELECT * FROM customer_payment_orders WHERE id=? LIMIT 1 FOR UPDATE',[$orderId]);
            if($order&&in_array($order['status'],['created','pending'],true)){
                $this->db->prepare('UPDATE customer_payment_orders SET status="failed",failure_reason=?,callback_payload=? WHERE id=?')
                    ->execute([$reason,json_encode($payload,JSON_UNESCAPED_SLASHES),$orderId]);
                $this->db->prepare('UPDATE customer_invoices SET status="cancelled" WHERE id=? AND status="issued"')
                    ->execute([(int)$order['invoice_id']]);
                if(!empty($order['subscription_id'])){
                    $this->db->prepare('UPDATE customer_subscriptions SET status="cancelled" WHERE id=? AND status="pending"')
                        ->execute([(int)$order['subscription_id']]);
                }
            }
            $this->db->commit();
        }catch(\Throwable $e){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $e;
        }
    }

    public function paymentOrderByToken(string $token): ?array
    {
        return $this->one('SELECT * FROM customer_payment_orders WHERE public_token=? LIMIT 1',[$token]);
    }

    /**
     * Release abandoned checkouts of any age, including legacy rows that predate
     * the normal 48-hour gateway reconciliation window.
     */
    public function releaseExpiredPaymentOrders(int $limit=500): int
    {
        $limit=max(1,min(2000,$limit));
        $orders=$this->all(
            "SELECT id FROM customer_payment_orders
             WHERE status IN ('created','pending')
               AND COALESCE(expires_at,DATE_ADD(created_at,INTERVAL 30 MINUTE))<=NOW()
               AND created_at<DATE_SUB(NOW(),INTERVAL 48 HOUR)
             ORDER BY id ASC LIMIT {$limit}"
        );
        foreach($orders as $order){
            $this->failPaymentOrder(
                (int)$order['id'],
                'Checkout expired without a confirmed successful payment.',
                ['scheduled_cleanup'=>true]
            );
        }
        return count($orders);
    }

    public function reconciliationCandidates(int $limit=100): array
    {
        $limit=max(1,min(500,$limit));
        // Scheduled reconciliation is for current checkouts. Old orders may belong to retired
        // PayYantra credentials/environments and cannot be queried with the current access token.
        // A late verified webhook/return can still heal an older order via completePaymentOrder().
        return $this->all("SELECT * FROM customer_payment_orders WHERE provider_order_id IS NOT NULL AND status IN ('created','pending') AND created_at>=DATE_SUB(NOW(),INTERVAL 48 HOUR) ORDER BY updated_at ASC,id ASC LIMIT {$limit}");
    }

    public function documents(int $customerId, bool $includePrivate = false): array
    {
        return $this->documentsForWorkspace($customerId, null, '', $includePrivate);
    }

    public function documentsForWorkspace(int $customerId, ?int $folderId = null, string $search = '', bool $includePrivate = true): array
    {
        $hasFolders = $this->hasTable('customer_document_folders') && $this->hasColumn('customer_documents', 'folder_id');
        $hasVisibility = $this->hasColumn('customer_documents', 'visibility');

        if ($hasFolders) {
            $this->ensureDefaultFolders($customerId);
        }

        $sql = $hasFolders
            ? "SELECT d.*, f.name AS folder_name, f.slug AS folder_slug, f.visibility AS folder_visibility,
                      COALESCE(NULLIF(CONCAT_WS(' ', up.first_name, up.last_name), ''), IF(d.source='admin','Udyam Ventures','Partner')) AS uploaded_by_name
               FROM customer_documents d
               LEFT JOIN customer_document_folders f ON f.id = d.folder_id AND f.customer_id = d.customer_id
               LEFT JOIN users up ON up.id = d.uploaded_by
               WHERE d.customer_id = :customer_id AND d.deleted_at IS NULL"
            : "SELECT d.*, '' AS folder_name, '' AS folder_slug, 'shared' AS folder_visibility, COALESCE(NULLIF(CONCAT_WS(' ', up.first_name, up.last_name), ''), IF(d.source='admin','Udyam Ventures','Partner')) AS uploaded_by_name
               FROM customer_documents d
               LEFT JOIN users up ON up.id = d.uploaded_by
               WHERE d.customer_id = :customer_id AND d.deleted_at IS NULL";

        $params = ['customer_id' => $customerId];

        if (!$includePrivate && $hasVisibility) {
            $sql .= " AND (d.visibility IS NULL OR d.visibility <> 'private')";
        }
        if (!$includePrivate && $hasFolders) {
            $sql .= " AND (f.id IS NULL OR (f.visibility <> 'private' AND f.is_archived = 0))";
        }
        if ($folderId !== null && $folderId > 0 && $hasFolders) {
            $sql .= ' AND d.folder_id = :folder_id';
            $params['folder_id'] = $folderId;
        }
        $search = trim($search);
        if ($search !== '') {
            $sql .= ' AND (d.title LIKE :search OR d.original_name LIKE :search OR d.category LIKE :search)';
            $params['search'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY d.created_at DESC, d.id DESC';

        return $this->all($sql, $params);
    }

    public function tendersForCustomer(int $page=1,int $perPage=10,array $filters=[]): array
    {
        [$where,$params]=$this->tenderConditions($filters);$offset=max(0,($page-1)*$perPage);$sort=$filters['sort']??'latest';
        $date="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'')";
        $order=in_array($sort,['latest','deadline','ongoing'],true)?"{$date} ASC,created_at DESC":"{$date} DESC,created_at DESC";
        $statement=$this->db->prepare("SELECT * FROM admin_records WHERE {$where} ORDER BY {$order} LIMIT :limit OFFSET :offset");
        foreach($params as $key=>$value)$statement->bindValue($key,$value);$statement->bindValue(':limit',$perPage,\PDO::PARAM_INT);$statement->bindValue(':offset',$offset,\PDO::PARAM_INT);$statement->execute();
        return array_map(function(array $record): array { $data=json_decode((string)($record['data']??''),true); return array_merge($record,is_array($data)?$data:[]); },$statement->fetchAll());
    }

    public function tendersTotal(array $filters=[]): int
    {
        [$where,$params]=$this->tenderConditions($filters);return (int)$this->scalar("SELECT COUNT(*) FROM admin_records WHERE {$where}",$params);
    }

    public function tenderFilterOptions(): array
    {
        $rows=$this->all("SELECT JSON_UNQUOTE(JSON_EXTRACT(data,'$.region')) AS region, JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by')) AS invited_by FROM admin_records WHERE module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL");
        $regions=[];$organisations=[];foreach($rows as $row){$region=trim((string)($row['region']??''));$organisation=trim((string)($row['invited_by']??''));if($region!=='')$regions[$region]=true;if($organisation!=='')$organisations[$organisation]=true;}ksort($regions,SORT_NATURAL|SORT_FLAG_CASE);ksort($organisations,SORT_NATURAL|SORT_FLAG_CASE);
        return ['regions'=>array_keys($regions),'organisations'=>array_keys($organisations)];
    }

    private function tenderConditions(array $filters): array
    {
        $where="module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL";$params=[];
        if(($q=trim((string)($filters['q']??'')))!==''){$where.=" AND (LOWER(title) LIKE :q_title OR LOWER(data) LIKE :q_data)";$term='%'.mb_strtolower($q).'%';$params[':q_title']=$term;$params[':q_data']=$term;}
        if(($region=trim((string)($filters['region']??'')))!==''){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.region'))=:region";$params[':region']=$region;}
        if(($invitedBy=trim((string)($filters['invited_by']??'')))!==''){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by'))=:invited_by";$params[':invited_by']=$invitedBy;}
        $date="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'')";$sort=$filters['sort']??'latest';
        if($sort==='latest')$where.=" AND status IN ('active','published') AND {$date}<>'' AND {$date}>=CURDATE()";
        if($sort==='deadline')$where.=" AND {$date}<>''";
        if($sort==='expired')$where.=" AND {$date}<>'' AND (status='expired' OR {$date}<CURDATE())";
        if($sort==='ongoing')$where.=" AND status IN ('active','published') AND ({$date}='' OR {$date}>=CURDATE())";
        return [$where,$params];
    }

    public function tenderForCustomer(int $id): ?array
    {
        $record=$this->one("SELECT * FROM admin_records WHERE id=? AND module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL LIMIT 1",[$id]);
        if(!$record)return null;$data=json_decode((string)($record['data']??''),true);return array_merge($record,is_array($data)?$data:[]);
    }

    public function addDocument(int $customerId, array $file): int
    {
        $serviceRequestId=(int)($file['service_request_id']??0);
        if($serviceRequestId&&!$this->one('SELECT id FROM customer_service_requests WHERE id=? AND customer_id=?',[$serviceRequestId,$customerId])){
            throw new \InvalidArgumentException('The selected application does not belong to this customer.');
        }

        $folderId = null;
        if ($this->hasTable('customer_document_folders') && $this->hasColumn('customer_documents', 'folder_id')) {
            $this->ensureDefaultFolders($customerId, $customerId);
            $requestedFolder = (int) ($file['folder_id'] ?? 0);
            if ($requestedFolder > 0) {
                $folder = $this->findFolderForCustomer($customerId, $requestedFolder);
                if ($folder && ($folder['visibility'] ?? 'shared') !== 'private') {
                    $folderId = (int) $folder['id'];
                }
            }
            if ($folderId === null) {
                $slug = \App\Config\PartnerOptions::folderSlugForLegacyCategory((string) ($file['category'] ?? 'others'), (string) ($file['document_type'] ?? ''));
                $folder = $this->one('SELECT id FROM customer_document_folders WHERE customer_id=? AND slug=? LIMIT 1', [$customerId, $slug]);
                $folderId = $folder ? (int) $folder['id'] : null;
            }
        }

        if ($this->hasColumn('customer_documents', 'folder_id') && $this->hasColumn('customer_documents', 'visibility')) {
            $visibility = (($file['visibility'] ?? 'shared') === 'private') ? 'private' : 'shared';
            $statement = $this->db->prepare(
                'INSERT INTO customer_documents
                 (customer_id,service_request_id,category,folder_id,document_type,title,description,original_name,stored_name,file_path,mime_type,file_size,source,status,visibility,uploaded_by)
                 VALUES (:customer,:request,:category,:folder_id,:doc_type,:title,:description,:original,:stored,:path,:mime,:size,"customer","uploaded",:visibility,:uploader)'
            );
            $statement->execute([
                'customer'=>$customerId,'request'=>$serviceRequestId ?: null,'category'=>$file['category'],
                'folder_id'=>$folderId,'doc_type'=>($file['document_type'] ?? null) ?: null,
                'title'=>$file['title'],'description'=>($file['description'] ?? null) ?: null,
                'original'=>$file['original_name'],'stored'=>$file['stored_name'],
                'path'=>$file['file_path'],'mime'=>$file['mime_type'],'size'=>$file['file_size'],
                'visibility'=>$visibility,'uploader'=>$customerId,
            ]);
            return (int) $this->db->lastInsertId();
        }

        $statement = $this->db->prepare(
            'INSERT INTO customer_documents
             (customer_id,service_request_id,category,title,original_name,stored_name,file_path,mime_type,file_size,source,uploaded_by)
             VALUES (:customer,:request,:category,:title,:original,:stored,:path,:mime,:size,"customer",:uploader)'
        );
        $statement->execute([
            'customer'=>$customerId,'request'=>$serviceRequestId ?: null,'category'=>$file['category'],
            'title'=>$file['title'],'original'=>$file['original_name'],'stored'=>$file['stored_name'],
            'path'=>$file['file_path'],'mime'=>$file['mime_type'],'size'=>$file['file_size'],'uploader'=>$customerId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function documentForCustomer(int $customerId, int $documentId, bool $includePrivate = false): ?array
    {
        $sql = 'SELECT d.* FROM customer_documents d';
        if ($this->hasTable('customer_document_folders') && $this->hasColumn('customer_documents', 'folder_id')) {
            $sql .= ' LEFT JOIN customer_document_folders f ON f.id = d.folder_id';
        }
        $sql .= ' WHERE d.id=? AND d.customer_id=? AND d.deleted_at IS NULL';
        if (!$includePrivate && $this->hasColumn('customer_documents', 'visibility')) {
            $sql .= " AND (d.visibility IS NULL OR d.visibility <> 'private')";
        }
        if (!$includePrivate && $this->hasTable('customer_document_folders') && $this->hasColumn('customer_documents', 'folder_id')) {
            $sql .= " AND (f.id IS NULL OR f.visibility <> 'private')";
        }
        return $this->one($sql . ' LIMIT 1', [$documentId, $customerId]);
    }

    public function deleteOwnDocument(int $customerId, int $documentId): ?string
    {
        $document = $this->one("SELECT file_path FROM customer_documents WHERE id=? AND customer_id=? AND source='customer' AND deleted_at IS NULL", [$documentId,$customerId]);
        if (!$document) return null;
        $this->db->prepare('UPDATE customer_documents SET deleted_at=NOW() WHERE id=? AND customer_id=?')->execute([$documentId,$customerId]);
        return (string) $document['file_path'];
    }

    public function notifications(int $customerId): array
    {
        return $this->all('SELECT * FROM customer_notifications WHERE customer_id=? AND archived_at IS NULL ORDER BY created_at DESC', [$customerId]);
    }

    public function markNotification(int $customerId, int $id, bool $archive = false): void
    {
        $column = $archive ? 'archived_at' : 'read_at';
        $this->db->prepare("UPDATE customer_notifications SET {$column}=NOW(),read_at=COALESCE(read_at,NOW()) WHERE id=? AND customer_id=?")
            ->execute([$id,$customerId]);
    }

    public function markAllNotifications(int $customerId): void
    {
        $this->db->prepare('UPDATE customer_notifications SET read_at=NOW() WHERE customer_id=? AND read_at IS NULL AND archived_at IS NULL')->execute([$customerId]);
    }

    public function supportTickets(int $customerId): array
    {
        return $this->all('SELECT * FROM customer_support_tickets WHERE customer_id=? ORDER BY created_at DESC LIMIT 50', [$customerId]);
    }

    public function createSupportTicket(int $customerId, string $topic, string $subject, string $message): int
    {
        if (!in_array($topic, ['subscription','billing','application','document','technical','general'], true)) throw new \InvalidArgumentException('Please choose a valid support topic.');
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 255) throw new \InvalidArgumentException('Please enter a clear subject between 3 and 255 characters.');
        if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) throw new \InvalidArgumentException('Please provide at least 10 characters so the team can help you.');
        $statement=$this->db->prepare('INSERT INTO customer_support_tickets (customer_id,topic,subject,message) VALUES (?,?,?,?)');
        $statement->execute([$customerId,$topic,$subject,$message]);
        return (int)$this->db->lastInsertId();
    }

    public function invoices(int $customerId): array
    {
        return $this->all(
            'SELECT i.*,sp.name subscription_name,sr.project_name,svc.title service_name
             FROM customer_invoices i
             LEFT JOIN customer_subscriptions cs ON cs.id=i.subscription_id
             LEFT JOIN subscription_plans sp ON sp.id=cs.plan_id
             LEFT JOIN customer_service_requests sr ON sr.id=i.service_request_id
             LEFT JOIN admin_records svc ON svc.id=sr.service_record_id
             WHERE i.customer_id=? ORDER BY i.issue_date DESC,i.id DESC',
            [$customerId]
        );
    }

    public function invoice(int $customerId, int $invoiceId): ?array
    {
        $invoice = $this->one('SELECT * FROM customer_invoices WHERE id=? AND customer_id=? LIMIT 1', [$invoiceId, $customerId]);
        if (!$invoice) return null;
        $invoice['items'] = $this->all('SELECT * FROM customer_invoice_items WHERE invoice_id=? ORDER BY sort_order,id', [$invoiceId]);
        $invoice['payments'] = $this->all('SELECT * FROM customer_payments WHERE invoice_id=? ORDER BY payment_date', [$invoiceId]);
        return $invoice;
    }

    public function publicInvoice(string $token): ?array
    {
        $invoice=$this->one(
            'SELECT i.*,u.first_name,u.last_name,u.email,p.company_name,p.mobile,p.gst_number,p.pan_number,
                    p.address_line_1,p.address_line_2,p.city,p.state,p.postal_code,p.country,
                    sp.name subscription_name,sr.project_name,svc.title service_name
             FROM customer_invoices i
             JOIN users u ON u.id=i.customer_id
             LEFT JOIN customer_profiles p ON p.user_id=u.id
             LEFT JOIN customer_subscriptions cs ON cs.id=i.subscription_id
             LEFT JOIN subscription_plans sp ON sp.id=cs.plan_id
             LEFT JOIN customer_service_requests sr ON sr.id=i.service_request_id
             LEFT JOIN admin_records svc ON svc.id=sr.service_record_id
             WHERE i.public_token=? LIMIT 1',
            [$token]
        );
        if(!$invoice)return null;
        $invoice['items']=$this->all('SELECT * FROM customer_invoice_items WHERE invoice_id=? ORDER BY sort_order,id',[(int)$invoice['id']]);
        $invoice['payments']=$this->all('SELECT * FROM customer_payments WHERE invoice_id=? ORDER BY payment_date',[(int)$invoice['id']]);
        return $invoice;
    }

    public function payments(int $customerId): array
    {
        return $this->all(
            'SELECT p.*,i.invoice_number FROM customer_payments p JOIN customer_invoices i ON i.id=p.invoice_id
             WHERE p.customer_id=? ORDER BY p.payment_date DESC',
            [$customerId]
        );
    }

    public function subscriptions(int $customerId): array
    {
        return $this->all(
            'SELECT cs.*,sp.name plan_name,sp.billing_cycle,sp.benefits
             FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id
             WHERE cs.customer_id=? ORDER BY FIELD(cs.status,"active","pending","expired","cancelled","suspended"),cs.updated_at DESC',
            [$customerId]
        );
    }

    public function billingSummary(int $customerId): array
    {
        return [
            'totalPaid' => $this->scalar("SELECT COALESCE(SUM(amount),0) FROM customer_payments WHERE customer_id=? AND status='successful'", [$customerId]),
            'pending' => $this->scalar("SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM customer_invoices WHERE customer_id=? AND status IN ('issued','partial','overdue')", [$customerId]),
            'gst' => $this->scalar("SELECT COALESCE(SUM(cgst+sgst+igst),0) FROM customer_invoices WHERE customer_id=? AND status <> 'cancelled'", [$customerId]),
            'lastPayment' => $this->one("SELECT * FROM customer_payments WHERE customer_id=? AND status='successful' ORDER BY payment_date DESC LIMIT 1", [$customerId]),
            'renewal' => $this->one("SELECT cs.expires_at,sp.name FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id WHERE cs.customer_id=? AND cs.status='active' ORDER BY cs.expires_at LIMIT 1", [$customerId]),
        ];
    }

    public function activity(int $customerId): array
    {
        return $this->all('SELECT * FROM customer_activity_logs WHERE customer_id=? ORDER BY created_at DESC LIMIT 100', [$customerId]);
    }

    public function adminWorkspace(int $customerRecordId): ?array
    {
        $record=$this->one("SELECT * FROM admin_records WHERE id=? AND module='customers' AND deleted_at IS NULL",[$customerRecordId]);
        if(!$record)return null;
        $data=json_decode((string)$record['data'],true)?:[];
        $email=(string)($data['email']??'');
        $customer=$email!==''?$this->findCustomerByEmail($email):null;
        if (!$customer && !empty($data['user_id'])) {
            $customer = $this->findCustomer((int) $data['user_id']);
        }
        if (!$customer) {
            $linkedId = $this->ensureCustomerProfileForRecord($customerRecordId, array_merge(['title' => $record['title'], 'status' => $record['status']], $data));
            if ($linkedId !== null) {
                $customer = $this->findCustomer($linkedId);
            }
        }
        $cid = $customer ? (int) $customer['id'] : 0;
        $mouDocId = (int) ($customer['mou_document_id'] ?? 0);
        $mouDocument = ($cid > 0 && $mouDocId > 0) ? $this->documentForCustomer($cid, $mouDocId, true) : null;
        return [
            'record'=>array_merge($record,$data),'customer'=>$customer,
            'dashboard'=>$cid?$this->dashboard($cid):[],
            'applications'=>$cid?$this->applications($cid):[],
            'documents'=>$cid?$this->documents($cid, true):[],
            'folders'=>$cid?$this->foldersForCustomer($cid, true, false):[],
            'archivedFolders'=>$cid?$this->foldersForCustomer($cid, true, true):[],
            'turnoverSummary'=>$cid?$this->turnoverSummary($cid):['current_fy'=>\App\Services\FinancialYearService::current(),'current_amount'=>null,'previous_fy'=>\App\Services\FinancialYearService::previous(),'previous_amount'=>null,'history'=>[]],
            'turnoverLogs'=>$cid?$this->turnoverLogs($cid):[],
            'mouLogs'=>$cid?$this->mouLogs($cid):[],
            'mouDocument'=>$mouDocument,
            'reviews'=>$cid?$this->reviews($cid):[],
            'subscriptions'=>$cid?$this->subscriptions($cid):[],
            'invoices'=>$cid?$this->invoices($cid):[],
            'payments'=>$cid?$this->payments($cid):[],
            'plans'=>$this->plans(),
            'activity'=>$cid?$this->activity($cid):[],
            'notifications'=>$cid?$this->notifications($cid):[],
        ];
    }

    public function customerForAdminRecord(int $customerRecordId): ?array
    {
        $record=$this->one("SELECT data FROM admin_records WHERE id=? AND module='customers' AND deleted_at IS NULL LIMIT 1",[$customerRecordId]);
        if(!$record)return null;
        $data=json_decode((string)$record['data'],true)?:[];
        $email=(string)($data['email']??'');
        return $email!==''?$this->findCustomerByEmail($email):null;
    }

    public function adminPlans(): array
    {
        return $this->all('SELECT * FROM subscription_plans WHERE deleted_at IS NULL ORDER BY sort_order,name');
    }

    public function adminActiveSubscriptions(array $filters=[],int $page=1,int $perPage=25): array
    {
        $page=max(1,$page);$perPage=max(10,min(100,$perPage));$where=["cs.status='active'","u.deleted_at IS NULL"];$params=[];
        if(!empty($filters['plan_id'])){$where[]='cs.plan_id=:plan_id';$params['plan_id']=(int)$filters['plan_id'];}
        if(!empty($filters['billing_cycle'])){$where[]='sp.billing_cycle=:billing_cycle';$params['billing_cycle']=(string)$filters['billing_cycle'];}
        if(!empty($filters['renewal'])){
            if($filters['renewal']==='7_days')$where[]='cs.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)';
            elseif($filters['renewal']==='30_days')$where[]='cs.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)';
            elseif($filters['renewal']==='overdue')$where[]='cs.expires_at<CURDATE()';
        }
        if(!empty($filters['q'])){
            $where[]='(p.company_name LIKE :search OR CONCAT_WS(" ",u.first_name,u.last_name) LIKE :search OR u.email LIKE :search OR p.mobile LIKE :search)';
            $params['search']='%'.(string)$filters['q'].'%';
        }
        $condition=implode(' AND ',$where);$offset=($page-1)*$perPage;
        $count=$this->db->prepare("SELECT COUNT(*) FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id JOIN users u ON u.id=cs.customer_id LEFT JOIN customer_profiles p ON p.user_id=u.id WHERE {$condition}");
        $count->execute($params);$total=(int)$count->fetchColumn();
        $statement=$this->db->prepare(
            "SELECT cs.id,cs.customer_id,cs.plan_id,cs.starts_at,cs.expires_at,cs.amount,cs.updated_at,
                    sp.name plan_name,sp.billing_cycle,u.first_name,u.last_name,u.email,u.status user_status,
                    p.company_name,p.contact_person,p.mobile,p.state,
                    (SELECT ci.due_date FROM customer_invoices ci WHERE ci.subscription_id=cs.id AND ci.status<>'cancelled' ORDER BY ci.id DESC LIMIT 1) due_date
             FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id
             JOIN users u ON u.id=cs.customer_id LEFT JOIN customer_profiles p ON p.user_id=u.id
             WHERE {$condition} ORDER BY cs.expires_at IS NULL,cs.expires_at ASC,cs.id DESC LIMIT {$perPage} OFFSET {$offset}"
        );$statement->execute($params);
        return ['rows'=>$statement->fetchAll(),'total'=>$total,'page'=>$page,'per_page'=>$perPage,'pages'=>max(1,(int)ceil($total/$perPage))];
    }

    public function adminPlan(int $id): ?array
    {
        return $this->plan($id,false);
    }

    public function savePlan(array $data, ?int $id, int $adminId): int
    {
        $params=[
            'name'=>$data['name'],'slug'=>$data['slug'],'category'=>$data['category']?:null,
            'subtitle'=>$data['subtitle']?:null,'badge'=>$data['badge']?:null,
            'description'=>$data['description']?:null,'ideal_for'=>$data['ideal_for']?:null,
            'highlight_text'=>$data['highlight_text']?:null,
            'billing_cycle'=>$data['billing_cycle'],'price'=>$data['price'],'gst_rate'=>$data['gst_rate'],
            'gst_inclusive'=>(int)$data['gst_inclusive'],'initial_payment'=>$data['initial_payment']?:null,
            'followup_payment'=>$data['followup_payment']?:null,'followup_due_days'=>$data['followup_due_days']?:null,
            'featured'=>(int)$data['featured'],'benefits'=>json_encode($this->parseBenefits((string)$data['benefits']),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'disclaimer'=>$data['disclaimer']?:null,'status'=>$data['status'],'sort_order'=>$data['sort_order'],'admin'=>$adminId,
        ];
        if($id){
            $params['id']=$id;
            $this->db->prepare(
                'UPDATE subscription_plans SET name=:name,slug=:slug,category=:category,subtitle=:subtitle,badge=:badge,
                 description=:description,ideal_for=:ideal_for,highlight_text=:highlight_text,billing_cycle=:billing_cycle,
                 price=:price,gst_rate=:gst_rate,gst_inclusive=:gst_inclusive,initial_payment=:initial_payment,
                 followup_payment=:followup_payment,followup_due_days=:followup_due_days,featured=:featured,
                 benefits=:benefits,disclaimer=:disclaimer,status=:status,sort_order=:sort_order,updated_by=:admin WHERE id=:id'
            )->execute($params);
            return $id;
        }
        $this->db->prepare(
            'INSERT INTO subscription_plans
             (name,slug,category,subtitle,badge,description,ideal_for,highlight_text,billing_cycle,price,gst_rate,
              gst_inclusive,initial_payment,followup_payment,followup_due_days,featured,benefits,disclaimer,status,
              sort_order,created_by,updated_by)
             VALUES
             (:name,:slug,:category,:subtitle,:badge,:description,:ideal_for,:highlight_text,:billing_cycle,:price,:gst_rate,
              :gst_inclusive,:initial_payment,:followup_payment,:followup_due_days,:featured,:benefits,:disclaimer,:status,
              :sort_order,:admin,:admin)'
        )->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function archivePlan(int $id, int $adminId): void
    {
        $this->db->prepare('UPDATE subscription_plans SET status="archived",updated_by=? WHERE id=? AND deleted_at IS NULL')
            ->execute([$adminId,$id]);
    }

    public function generateInvoice(int $customerId,array $data,int $adminId): int
    {
        $subtotal=round((float)$data['amount'],2);
        $gstRate=round((float)$data['gst_rate'],2);
        if($subtotal<=0)throw new \InvalidArgumentException('Invoice amount must be greater than zero.');
        if($gstRate<0||$gstRate>100)throw new \InvalidArgumentException('GST rate must be between 0 and 100.');
        $dueDate=\DateTimeImmutable::createFromFormat('!Y-m-d',(string)$data['due_date']);
        if(!$dueDate||$dueDate->format('Y-m-d')!==(string)$data['due_date'])throw new \InvalidArgumentException('Please select a valid due date.');
        if(empty($data['description']))throw new \InvalidArgumentException('Invoice description is required.');
        if(!in_array($data['invoice_type'],['subscription','service'],true))throw new \InvalidArgumentException('Invalid invoice type.');
        $plan=null;
        if($data['invoice_type']==='subscription'&&empty($data['subscription_id'])){
            $plan=$this->plan((int)($data['plan_id']??0));
            if(!$plan)throw new \InvalidArgumentException('Please select an active subscription plan.');
            if($this->one("SELECT id FROM customer_subscriptions WHERE customer_id=? AND status='active' LIMIT 1",[$customerId]))throw new \InvalidArgumentException('This partner already has an active membership.');
        }
        if(!empty($data['subscription_id'])&&!$this->one('SELECT id FROM customer_subscriptions WHERE id=? AND customer_id=?',[(int)$data['subscription_id'],$customerId])){
            throw new \InvalidArgumentException('The selected subscription does not belong to this customer.');
        }
        if(!empty($data['service_request_id'])&&!$this->one('SELECT id FROM customer_service_requests WHERE id=? AND customer_id=?',[(int)$data['service_request_id'],$customerId])){
            throw new \InvalidArgumentException('The selected application does not belong to this customer.');
        }
        $gst=round($subtotal*$gstRate/100,2);$total=$subtotal+$gst;
        $cgst=round($gst/2,2);$sgst=round($gst-$cgst,2);
        $number='UV/'.date('Y-m').'/' . str_pad((string)((int)$this->scalar('SELECT COUNT(*)+1 FROM customer_invoices')),4,'0',STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(2)));
        $publicToken=bin2hex(random_bytes(32));
        $this->db->beginTransaction();
        try{
            $subscriptionId=(int)($data['subscription_id']??0);
            if($data['invoice_type']==='subscription'&&$subscriptionId===0&&$plan){
                $months=$this->cycleMonths((string)$plan['billing_cycle']);
                $this->db->prepare("INSERT INTO customer_subscriptions (customer_id,plan_id,status,starts_at,expires_at,amount) VALUES (?,?,'pending',CURDATE(),DATE_ADD(CURDATE(),INTERVAL ? MONTH),?)")
                    ->execute([$customerId,(int)$plan['id'],$months,(float)$plan['price']]);
                $subscriptionId=(int)$this->db->lastInsertId();
            }
            $this->db->prepare('INSERT INTO customer_invoices (customer_id,subscription_id,service_request_id,invoice_number,public_token,invoice_type,billing_cycle,subtotal,taxable_amount,cgst,sgst,total_amount,status,issue_date,due_date,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,"issued",CURDATE(),?,?,?)')->execute([
                $customerId,$subscriptionId?:null,$data['service_request_id']?:null,$number,$publicToken,$data['invoice_type'],$plan['billing_cycle']??($data['billing_cycle']?:null),$subtotal,$subtotal,$cgst,$sgst,$total,$data['due_date'],$data['notes']?:null,$adminId
            ]);
            $id=(int)$this->db->lastInsertId();
            $this->db->prepare('INSERT INTO customer_invoice_items (invoice_id,description,quantity,unit_price,gst_rate,line_total) VALUES (?,?,1,?,?,?)')->execute([$id,$data['description'],$subtotal,$gstRate,$total]);
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"invoice","New invoice issued",?,?)')->execute([$customerId,'Invoice '.$number.' for ₹'.number_format($total,2).' has been issued.','/customer/billing/invoices/'.$id]);
            $this->db->prepare('INSERT INTO customer_activity_logs (customer_id,actor_id,action,subject_type,subject_id,description) VALUES (?,?,?,?,?,?)')->execute([$customerId,$adminId,'invoice_issued','invoice',$id,'A new invoice was issued by the Udyam team.']);
            $this->db->commit();return $id;
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }

    public function recordPayment(int $customerId,array $data,int $adminId): int
    {
        $this->db->beginTransaction();
        try{
            $invoice=$this->one(
                "SELECT id,subscription_id,total_amount,paid_amount,status FROM customer_invoices
                 WHERE id=? AND customer_id=? AND status NOT IN ('cancelled','refunded') LIMIT 1 FOR UPDATE",
                [(int)$data['invoice_id'],$customerId]
            );
            $amount=round((float)$data['amount'],2);
            if(!$invoice)throw new \InvalidArgumentException('Invoice not found for this customer.');
            if($amount<=0)throw new \InvalidArgumentException('Payment amount must be greater than zero.');
            $outstanding=round((float)$invoice['total_amount']-(float)$invoice['paid_amount'],2);
            if($amount>$outstanding)throw new \InvalidArgumentException('Payment amount cannot exceed the outstanding balance.');
            $receipt='UVR/'.date('Ymd').'/' . strtoupper(bin2hex(random_bytes(2)));
            $this->db->prepare('INSERT INTO customer_payments (customer_id,invoice_id,transaction_id,method,amount,status,payment_date,receipt_number,notes,recorded_by) VALUES (?,?,?,?,?,"successful",?,?,?,?)')->execute([
                $customerId,$data['invoice_id'],$data['transaction_id']?:null,$data['method'],$amount,$data['payment_date'],$receipt,$data['notes']?:null,$adminId
            ]);
            $id=(int)$this->db->lastInsertId();
            $this->db->prepare("UPDATE customer_invoices SET paid_amount=paid_amount+?,status=IF(paid_amount+?>=total_amount,'paid','partial'),paid_at=IF(paid_amount+?>=total_amount,NOW(),paid_at) WHERE id=? AND customer_id=?")->execute([$amount,$amount,$amount,$data['invoice_id'],$customerId]);
            if($amount >= $outstanding && !empty($invoice['subscription_id'])){
                $this->db->prepare('UPDATE customer_subscriptions SET status="active",starts_at=CURDATE() WHERE id=? AND customer_id=? AND status="pending"')->execute([(int)$invoice['subscription_id'],$customerId]);
                $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"subscription","Membership activated","Your payment was confirmed and your subscription is now active.","/customer/subscription")')->execute([$customerId]);
            }
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"invoice","Payment recorded",?,?)')->execute([$customerId,'A payment of ₹'.number_format($amount,2).' has been recorded against your invoice.','/customer/billing/invoices/'.$data['invoice_id']]);
            $this->db->prepare('INSERT INTO customer_activity_logs (customer_id,actor_id,action,subject_type,subject_id,description) VALUES (?,?,?,?,?,?)')->execute([$customerId,$adminId,'payment_recorded','payment',$id,'A payment was recorded by the Udyam team.']);
            $this->db->commit();return $id;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function activatePaidInvoiceSubscription(int $customerId,int $invoiceId,int $planId,int $adminId): void
    {
        $plan=$this->plan($planId);if(!$plan)throw new \InvalidArgumentException('Please select an active subscription plan.');
        $this->db->beginTransaction();
        try{
            $invoice=$this->one('SELECT * FROM customer_invoices WHERE id=? AND customer_id=? LIMIT 1 FOR UPDATE',[$invoiceId,$customerId]);
            if(!$invoice||$invoice['status']!=='paid')throw new \InvalidArgumentException('Only fully paid invoices can activate a membership.');
            if(!empty($invoice['subscription_id']))throw new \InvalidArgumentException('This invoice is already linked to a membership.');
            if($this->one("SELECT id FROM customer_subscriptions WHERE customer_id=? AND status='active' LIMIT 1",[$customerId]))throw new \InvalidArgumentException('This partner already has an active membership.');
            $months=$this->cycleMonths((string)$plan['billing_cycle']);
            $this->db->prepare("INSERT INTO customer_subscriptions (customer_id,plan_id,status,starts_at,expires_at,amount) VALUES (?,?,'active',CURDATE(),DATE_ADD(CURDATE(),INTERVAL ? MONTH),?)")->execute([$customerId,$planId,$months,(float)$plan['price']]);
            $subscriptionId=(int)$this->db->lastInsertId();
            $this->db->prepare('UPDATE customer_invoices SET subscription_id=?,invoice_type="subscription",billing_cycle=? WHERE id=?')->execute([$subscriptionId,$plan['billing_cycle'],$invoiceId]);
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"subscription","Membership activated","Your membership has been activated by the Udyam team.","/customer/subscription")')->execute([$customerId]);
            $this->db->prepare('INSERT INTO customer_activity_logs (customer_id,actor_id,action,subject_type,subject_id,description) VALUES (?,?,?,?,?,?)')->execute([$customerId,$adminId,'subscription_activated','subscription',$subscriptionId,'Membership activated against paid invoice '.$invoice['invoice_number'].'.']);
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    private function cycleMonths(string $cycle): int
    {
        return ['monthly'=>1,'quarterly'=>3,'half_yearly'=>6,'yearly'=>12,'one_time'=>1200][$cycle]??12;
    }

    public function bridgeLegacyRecord(string $module,int $recordId,array $data,string $status):void
    {
        $email=strtolower(trim((string)($data['customer_email']??$data['recipient']??'')));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))return;
        $customer=$this->findCustomerByEmail($email);if(!$customer)return;$customerId=(int)$customer['id'];
        if($module==='notifications'){
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,notification_record_id,type,title,message) VALUES (?,?,"general",?,?)')->execute([$customerId,$recordId,$data['title']??'Notification',$data['message']??'']);
        }elseif($module==='documents'&&!empty($data['file_url'])){
            $path=(string)$data['file_url'];
            $this->db->prepare('INSERT INTO customer_documents (customer_id,document_record_id,category,title,original_name,stored_name,file_path,mime_type,file_size,source,status) VALUES (?,?,"others",?,?,?,?, "application/octet-stream",0,"admin",?)')->execute([$customerId,$recordId,$data['title']??'Document',basename($path),basename($path),$path,$status==='verified'?'verified':'uploaded']);
        }elseif($module==='applications'){
            $service=$this->one("SELECT id,title FROM admin_records WHERE module='services' AND deleted_at IS NULL AND LOWER(title)=LOWER(?) LIMIT 1",[(string)($data['application_type']??'')]);
            if(!$service)return;
            $number=(string)($data['reference']??'')?:'UDY-'.date('Ym').'-'.strtoupper(bin2hex(random_bytes(3)));
            $this->db->prepare('INSERT INTO customer_service_requests (customer_id,service_record_id,application_record_id,application_number,project_name,status,customer_remarks) VALUES (?,?,?,?,?,?,?)')->execute([$customerId,$service['id'],$recordId,$number,$data['title']??$service['title'],$status,$data['notes']??null]);
        }
    }

    public function syncLegacyRecord(string $module,int $recordId,array $data,string $status,?int $adminId=null):void
    {
        if($module!=='applications')return;
        $allowed=['submitted','under_review','information_requested','approved','in_progress','completed','rejected','closed'];
        $portalStatus=in_array($status,$allowed,true)?$status:'under_review';
        $request=$this->one('SELECT id,customer_id,status FROM customer_service_requests WHERE application_record_id=? LIMIT 1',[$recordId]);
        if(!$request)return;
        $this->db->prepare('UPDATE customer_service_requests SET status=?,assigned_user_id=?,admin_remarks=? WHERE id=?')->execute([
            $portalStatus,($data['assigned_staff_id']??'')!==''?(int)$data['assigned_staff_id']:null,$data['customer_visible_update']??$data['notes']??null,$request['id']
        ]);
        if($request['status']!==$portalStatus||!empty($data['customer_visible_update'])){
            $this->db->prepare('INSERT INTO customer_application_timeline (service_request_id,status,title,remarks,visible_to_customer,created_by) VALUES (?,?,?,?,1,?)')->execute([
                $request['id'],$portalStatus,ucwords(str_replace('_',' ',$portalStatus)),$data['customer_visible_update']??null,$adminId
            ]);
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"application",?,?,?)')->execute([
                $request['customer_id'],'Application updated','Your application status is now '.str_replace('_',' ',$portalStatus),'/customer/applications/'.$request['id']
            ]);
        }
    }

    public function log(int $customerId, string $action, string $description, ?string $type = null, ?int $subjectId = null): void
    {
        $this->logForActor($customerId, $customerId, $action, $description, $type, $subjectId);
    }

    public function logForActor(int $customerId, int $actorId, string $action, string $description, ?string $type = null, ?int $subjectId = null): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO customer_activity_logs
             (customer_id,actor_id,action,subject_type,subject_id,description,ip_address,user_agent)
             VALUES (:customer,:actor,:action,:type,:subject,:description,:ip,:agent)'
        );
        $statement->execute([
            'customer' => $customerId, 'actor' => $actorId, 'action' => $action,
            'type' => $type, 'subject' => $subjectId, 'description' => $description,
            'ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
        ]);
    }

    public function updateProfile(int $customerId, array $data): void
    {
        if (array_key_exists('company_type', $data)) {
            $companyType = \App\Config\PartnerOptions::normalizeCompanyType((string) ($data['company_type'] ?? ''));
            $companyTypeOther = $companyType === 'other' ? mb_substr(trim((string) ($data['company_type_other'] ?? '')), 0, 80) : '';
            $data['business_type'] = \App\Config\PartnerOptions::formatStorageValue($companyType, $companyTypeOther);
        }
        $fields = ['company_name','mobile','gst_number','pan_number','address_line_1','address_line_2','city','state','postal_code','country','contact_person','business_type','annual_turnover_range','preferred_communication'];
        if (array_key_exists('organization_registration_year', $data) && $this->hasColumn('customer_profiles', 'organization_registration_year')) {
            $fields[] = 'organization_registration_year';
            $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($data['organization_registration_year']);
            $data['organization_registration_year'] = $regYear;
        }
        $assignments = [];
        $params = ['id' => $customerId];
        foreach ($fields as $field) {
            $assignments[] = "{$field}=:{$field}";
            $params[$field] = ($data[$field] ?? null) !== '' ? ($data[$field] ?? null) : null;
        }
        $this->db->prepare('UPDATE customer_profiles SET ' . implode(',', $assignments) . ' WHERE user_id=:id')->execute($params);
        $extraSelect = $this->hasColumn('customer_profiles', 'organization_registration_year') ? ', organization_registration_year' : '';
        $profile=$this->one("SELECT customer_record_id,company_name,mobile,state,annual_turnover_range,business_type{$extraSelect} FROM customer_profiles WHERE user_id=? LIMIT 1",[$customerId]);
        if(!empty($profile['customer_record_id'])){
            $record=$this->one('SELECT data FROM admin_records WHERE id=? LIMIT 1',[(int)$profile['customer_record_id']]);$recordData=json_decode((string)($record['data']??''),true)?:[];
            $extracted = \App\Config\PartnerOptions::extractCompanyType((string) ($profile['business_type'] ?? ''));
            $recordData=array_merge($recordData,[
                'company'=>$profile['company_name']??null,
                'phone'=>$profile['mobile']??null,
                'state'=>$profile['state']??null,
                'annual_turnover_range'=>$profile['annual_turnover_range']??null,
                'company_type'=>$extracted['company_type']!==''?$extracted['company_type']:null,
                'company_type_other'=>$extracted['company_type_other']!==''?$extracted['company_type_other']:null,
            ]);
            if (array_key_exists('organization_registration_year', $profile)) {
                $recordData['organization_registration_year'] = $profile['organization_registration_year'] ?: null;
            }
            $this->db->prepare('UPDATE admin_records SET data=?,updated_at=NOW() WHERE id=?')->execute([json_encode($recordData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(int)$profile['customer_record_id']]);
        }
    }

    public function syncCustomerProfileFromRecord(int $recordId, array $data): void
    {
        $userId = (int) ($data['user_id'] ?? 0);
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $profile = $this->one('SELECT id,user_id FROM customer_profiles WHERE customer_record_id=? LIMIT 1', [$recordId]);
        if (!$profile && $userId > 0) {
            $profile = $this->one('SELECT id,user_id FROM customer_profiles WHERE user_id=? LIMIT 1', [$userId]);
        }
        if (!$profile && $email !== '') {
            $profile = $this->one(
                "SELECT p.id,p.user_id FROM customer_profiles p JOIN users u ON u.id=p.user_id
                 WHERE LOWER(u.email)=LOWER(?) AND u.user_type='customer' AND u.deleted_at IS NULL LIMIT 1",
                [$email]
            );
        }
        if (!$profile) {
            return;
        }
        $businessType = \App\Config\PartnerOptions::formatStorageValue(
            (string) ($data['company_type'] ?? ''),
            (string) ($data['company_type_other'] ?? '')
        );
        $this->db->prepare(
            'UPDATE customer_profiles
             SET customer_record_id=?,
                 company_name=COALESCE(NULLIF(?,""), company_name),
                 mobile=COALESCE(NULLIF(?,""), mobile),
                 contact_person=COALESCE(NULLIF(?,""), contact_person),
                 state=COALESCE(NULLIF(?,""), state),
                 annual_turnover_range=COALESCE(NULLIF(?,""), annual_turnover_range),
                 business_type=?,
                 updated_at=NOW()
             WHERE id=?'
        )->execute([
            $recordId,
            trim((string) ($data['company'] ?? '')),
            trim((string) ($data['phone'] ?? '')),
            trim((string) ($data['title'] ?? '')),
            trim((string) ($data['state'] ?? '')),
            trim((string) ($data['annual_turnover_range'] ?? '')),
            $businessType !== '' ? $businessType : null,
            (int) $profile['id'],
        ]);
    }

    public function hasActiveSubscription(int $customerId): bool
    {
        return $this->one(
            "SELECT 1 FROM customer_subscriptions WHERE customer_id=? AND status='active'
             AND (expires_at IS NULL OR expires_at >= CURDATE()) LIMIT 1",
            [$customerId]
        ) !== null;
    }

    public function currentSubscription(int $customerId): ?array
    {
        return $this->one(
            "SELECT cs.*,sp.name plan_name,sp.billing_cycle,sp.benefits,sp.description
             FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id
             WHERE cs.customer_id=? AND cs.status IN ('active','suspended')
             ORDER BY FIELD(cs.status,'active','suspended'),cs.updated_at DESC LIMIT 1",
            [$customerId]
        );
    }

    public function subscriptionRequests(int $customerId): array
    {
        return $this->all(
            "SELECT sr.*,sp.name plan_name FROM subscription_requests sr
             JOIN customer_subscriptions cs ON cs.id=sr.subscription_id
             JOIN subscription_plans sp ON sp.id=cs.plan_id
             WHERE sr.customer_id=? ORDER BY sr.created_at DESC",
            [$customerId]
        );
    }

    public function requestSubscriptionAction(int $customerId, int $subscriptionId, string $type, string $reason): int
    {
        if (!in_array($type, ['pause','resume','cancellation'], true)) throw new \InvalidArgumentException('Invalid subscription request.');
        $subscription = $this->one('SELECT id,status FROM customer_subscriptions WHERE id=? AND customer_id=? LIMIT 1', [$subscriptionId, $customerId]);
        if (!$subscription) throw new \InvalidArgumentException('Subscription not found.');
        if ($type === 'resume' && $subscription['status'] !== 'suspended') throw new \InvalidArgumentException('Only paused subscriptions can be resumed.');
        if ($type !== 'resume' && $subscription['status'] !== 'active') throw new \InvalidArgumentException('This subscription is no longer active.');
        if ($this->one("SELECT id FROM subscription_requests WHERE subscription_id=? AND request_type=? AND status='pending' LIMIT 1", [$subscriptionId, $type])) {
            throw new \InvalidArgumentException('A request of this type is already awaiting review.');
        }
        $statement = $this->db->prepare('INSERT INTO subscription_requests (customer_id,subscription_id,request_type,reason) VALUES (?,?,?,?)');
        $statement->execute([$customerId, $subscriptionId, $type, $reason ?: null]);
        return (int) $this->db->lastInsertId();
    }

    public function adminSubscriptionRequests(string $status = 'pending'): array
    {
        $where = in_array($status, ['pending','approved','rejected','cancelled'], true) ? ' AND sr.status=?' : '';
        return $this->all(
            "SELECT sr.*,sp.name plan_name,u.first_name,u.last_name,u.email,cp.company_name
             FROM subscription_requests sr JOIN customer_subscriptions cs ON cs.id=sr.subscription_id
             JOIN subscription_plans sp ON sp.id=cs.plan_id JOIN users u ON u.id=sr.customer_id
             LEFT JOIN customer_profiles cp ON cp.user_id=u.id WHERE 1=1{$where} ORDER BY sr.created_at DESC",
            $where === '' ? [] : [$status]
        );
    }

    public function reviewSubscriptionRequest(int $requestId, bool $approve, string $note, int $adminId): ?array
    {
        $this->db->beginTransaction();
        try {
            $request = $this->one('SELECT * FROM subscription_requests WHERE id=? AND status="pending" LIMIT 1 FOR UPDATE', [$requestId]);
            if (!$request) { $this->db->rollBack(); return null; }
            $status = $approve ? 'approved' : 'rejected';
            $this->db->prepare('UPDATE subscription_requests SET status=?,admin_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$status, $note ?: null, $adminId, $requestId]);
            if ($approve) {
                $subscriptionStatus = $request['request_type'] === 'cancellation' ? 'cancelled' : ($request['request_type'] === 'pause' ? 'suspended' : 'active');
                $this->db->prepare('UPDATE customer_subscriptions SET status=? WHERE id=?')->execute([$subscriptionStatus, $request['subscription_id']]);
            }
            $title = 'Subscription request ' . ($approve ? 'approved' : 'rejected');
            $message = 'Your ' . $request['request_type'] . ' request has been ' . ($approve ? 'approved.' : 'rejected.') . ($note ? ' ' . $note : '');
            $this->db->prepare('INSERT INTO customer_notifications (customer_id,type,title,message,action_url) VALUES (?,"subscription",?,?,"/customer/subscription")')->execute([$request['customer_id'], $title, $message]);
            $this->db->prepare('INSERT INTO customer_activity_logs (customer_id,actor_id,action,subject_type,subject_id,description) VALUES (?,?,?,?,?,?)')->execute([$request['customer_id'],$adminId,'subscription_request_reviewed','subscription_request',$requestId,$message]);
            $this->db->commit();
            return ['customer_id' => (int) $request['customer_id'], 'request_type' => (string) $request['request_type'], 'approved' => $approve];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cross-panel search scoped to a single customer: applications, documents,
     * invoices, notifications and tenders (tenders only for subscribers).
     */
    public function search(int $customerId, string $query, bool $hasSubscription, int $limit = 20): array
    {
        $query = trim(preg_replace('/\s+/', ' ', $query) ?? '');
        if (mb_strlen($query) < 2) {
            return [];
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $per = max(3, (int) ceil($limit / 5));
        $results = [];
        $subscriptionIntent = (bool) preg_match('/\b(subscription|subscriptions|plan|plans|membership|memberships|monthly|annual|yearly|renewal)\b/i', $query);

        foreach ($this->all(
            "SELECT r.id,r.application_number,r.project_name,r.status,a.title service_title
             FROM customer_service_requests r JOIN admin_records a ON a.id=r.service_record_id
             WHERE r.customer_id=? AND (r.application_number LIKE ? ESCAPE '\\\\'
                OR r.project_name LIKE ? ESCAPE '\\\\' OR a.title LIKE ? ESCAPE '\\\\')
             ORDER BY r.updated_at DESC LIMIT {$per}",
            [$customerId, $like, $like, $like]
        ) as $row) {
            $results[] = ['group' => 'Applications', 'icon' => 'clipboard-list', 'title' => (string) ($row['project_name'] ?: $row['service_title']), 'meta' => (string) $row['application_number'] . ' · ' . ucfirst(str_replace('_', ' ', (string) $row['status'])), 'url' => url('/customer/applications/' . (int) $row['id'])];
        }

        $docVisibilitySql = $this->hasColumn('customer_documents', 'visibility')
            ? " AND (d.visibility IS NULL OR d.visibility <> 'private')"
            : '';
        $docFolderJoin = ($this->hasTable('customer_document_folders') && $this->hasColumn('customer_documents', 'folder_id'))
            ? ' LEFT JOIN customer_document_folders f ON f.id = d.folder_id'
            : '';
        $docFolderSql = $docFolderJoin !== ''
            ? " AND (f.id IS NULL OR (f.visibility <> 'private' AND f.is_archived = 0))"
            : '';
        foreach ($this->all(
            "SELECT d.id,d.title,d.category,d.status FROM customer_documents d{$docFolderJoin}
             WHERE d.customer_id=? AND d.deleted_at IS NULL{$docVisibilitySql}{$docFolderSql} AND d.title LIKE ? ESCAPE '\\\\'
             ORDER BY d.updated_at DESC LIMIT {$per}",
            [$customerId, $like]
        ) as $row) {
            $results[] = ['group' => 'Documents', 'icon' => 'folder-open', 'title' => (string) $row['title'], 'meta' => ucfirst((string) $row['category']) . ' · ' . ucfirst((string) $row['status']), 'url' => url('/customer/documents')];
        }

        foreach ($this->all(
            "SELECT id,invoice_number,total_amount,status FROM customer_invoices
             WHERE customer_id=? AND invoice_number LIKE ? ESCAPE '\\\\' ORDER BY issue_date DESC LIMIT {$per}",
            [$customerId, $like]
        ) as $row) {
            $results[] = ['group' => 'Billing', 'icon' => 'receipt-indian-rupee', 'title' => (string) $row['invoice_number'], 'meta' => '₹' . number_format((float) $row['total_amount'], 2) . ' · ' . ucfirst((string) $row['status']), 'url' => url('/customer/billing/invoices/' . (int) $row['id'])];
        }

        $subscriptionSql = "SELECT cs.id,cs.status,cs.expires_at,sp.name,sp.billing_cycle,sp.category,sp.subtitle
            FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id=cs.plan_id
            WHERE cs.customer_id=?";
        $subscriptionParams = [$customerId];
        if (!$subscriptionIntent) {
            $subscriptionSql .= " AND (sp.name LIKE ? ESCAPE '\\\\' OR sp.category LIKE ? ESCAPE '\\\\'
                OR sp.subtitle LIKE ? ESCAPE '\\\\' OR sp.billing_cycle LIKE ? ESCAPE '\\\\')";
            array_push($subscriptionParams, $like, $like, $like, $like);
        }
        $subscriptionSql .= " ORDER BY FIELD(cs.status,'active','pending','expired','cancelled','suspended'), cs.updated_at DESC LIMIT {$per}";
        $seenSubscriptionPlans = [];
        foreach ($this->all($subscriptionSql, $subscriptionParams) as $row) {
            $planKey = (string) $row['name'] . '|' . (string) $row['billing_cycle'];
            if (isset($seenSubscriptionPlans[$planKey])) {
                continue;
            }
            $seenSubscriptionPlans[$planKey] = true;
            $results[] = [
                'group' => 'Subscriptions', 'icon' => 'badge-indian-rupee', 'title' => (string) $row['name'],
                'meta' => ucfirst((string) $row['status']) . ' · ' . ucfirst(str_replace('_', ' ', (string) $row['billing_cycle']))
                    . (!empty($row['expires_at']) ? ' · Renews ' . date('d M Y', strtotime((string) $row['expires_at'])) : ''),
                'url' => url('/customer/plans'),
            ];
        }

        $planSql = "SELECT id,name,category,subtitle,billing_cycle,price
            FROM subscription_plans WHERE status='active' AND deleted_at IS NULL";
        $planParams = [];
        if (!$subscriptionIntent) {
            $planSql .= " AND (name LIKE ? ESCAPE '\\\\' OR category LIKE ? ESCAPE '\\\\'
                OR subtitle LIKE ? ESCAPE '\\\\' OR description LIKE ? ESCAPE '\\\\' OR billing_cycle LIKE ? ESCAPE '\\\\')";
            $planParams = [$like, $like, $like, $like, $like];
        }
        $planSql .= " ORDER BY sort_order,name LIMIT {$per}";
        foreach ($this->all($planSql, $planParams) as $row) {
            $results[] = [
                'group' => 'Available Plans', 'icon' => 'sparkles', 'title' => (string) $row['name'],
                'meta' => '₹' . number_format((float) $row['price'], 0) . ' · '
                    . ucfirst(str_replace('_', ' ', (string) $row['billing_cycle']))
                    . (!empty($row['subtitle']) ? ' · ' . (string) $row['subtitle'] : ''),
                'url' => url('/customer/plans'),
            ];
        }

        foreach ($this->all(
            "SELECT id,title FROM admin_records
             WHERE module='services' AND status IN ('published','active') AND deleted_at IS NULL
               AND title LIKE ? ESCAPE '\\\\' ORDER BY sort_order,title LIMIT {$per}",
            [$like]
        ) as $row) {
            $results[] = [
                'group' => 'Services', 'icon' => 'briefcase-business', 'title' => (string) $row['title'],
                'meta' => 'View service and apply online', 'url' => url('/customer/services/' . (int) $row['id'] . '/apply'),
            ];
        }

        foreach ($this->all(
            "SELECT p.id,p.transaction_id,p.amount,p.status,p.payment_date,i.invoice_number
             FROM customer_payments p JOIN customer_invoices i ON i.id=p.invoice_id
             WHERE p.customer_id=? AND (p.transaction_id LIKE ? ESCAPE '\\\\' OR i.invoice_number LIKE ? ESCAPE '\\\\')
             ORDER BY p.payment_date DESC LIMIT {$per}",
            [$customerId, $like, $like]
        ) as $row) {
            $results[] = [
                'group' => 'Payments', 'icon' => 'circle-check-big',
                'title' => (string) ($row['transaction_id'] ?: $row['invoice_number']),
                'meta' => '₹' . number_format((float) $row['amount'], 2) . ' · ' . ucfirst((string) $row['status']),
                'url' => url('/customer/billing/payments'),
            ];
        }

        foreach ($this->all(
            "SELECT id,title,message FROM customer_notifications
             WHERE customer_id=? AND (title LIKE ? ESCAPE '\\\\' OR message LIKE ? ESCAPE '\\\\')
             ORDER BY created_at DESC LIMIT {$per}",
            [$customerId, $like, $like]
        ) as $row) {
            $results[] = ['group' => 'Notifications', 'icon' => 'bell', 'title' => (string) $row['title'], 'meta' => mb_substr((string) $row['message'], 0, 60), 'url' => url('/customer/notifications')];
        }

        foreach ($this->all(
            "SELECT id,data FROM admin_records
             WHERE module='tenders' AND status IN ('published','active') AND deleted_at IS NULL
               AND data LIKE ? ESCAPE '\\\\' ORDER BY created_at DESC LIMIT {$per}",
            [$like]
        ) as $row) {
            $data = json_decode((string) $row['data'], true) ?: [];
            $results[] = [
                'group' => 'Notices & Tenders',
                'icon' => 'megaphone',
                'title' => (string) ($data['title'] ?? 'Tender'),
                'meta' => $hasSubscription ? ucfirst((string) ($data['type'] ?? '')) : 'Subscribe to view details',
                'url' => $hasSubscription ? ((string) ($data['document_url'] ?? url('/customer/dashboard'))) : url('/customer/plans'),
            ];
        }

        return array_slice($results, 0, $limit);
    }

    private function one(string $sql, array $params = []): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetch() ?: null;
    }

    private function all(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    private function scalar(string $sql, array $params = []): float|int
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $value = $statement->fetchColumn();
        return is_numeric($value) ? (float) $value : 0;
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: ['Customer'];
        return [$parts[0], $parts[1] ?? ''];
    }

    public function parseBenefits(string $value): array
    {
        $benefits=[];
        foreach(preg_split('/\R/',$value)?:[] as $line){
            $line=trim($line);
            if($line==='')continue;
            [$title,$description]=array_pad(array_map('trim',explode('|',$line,2)),2,'');
            $benefits[]=$description!==''?['title'=>$title,'description'=>$description]:$title;
        }
        return $benefits;
    }

    public function ensureCustomerProfileForRecord(int $recordId, array $data = []): ?int
    {
        $record = $this->one("SELECT * FROM admin_records WHERE id=? AND module='customers' AND deleted_at IS NULL LIMIT 1", [$recordId]);
        if (!$record) {
            return null;
        }
        $existingData = json_decode((string) ($record['data'] ?? ''), true) ?: [];
        $merged = array_merge($existingData, $data);

        $userId = (int) ($merged['user_id'] ?? 0);
        $email = strtolower(trim((string) ($merged['email'] ?? '')));
        $customer = $userId > 0 ? $this->findCustomer($userId) : null;
        if (!$customer && $email !== '') {
            $customer = $this->findCustomerByEmail($email);
        }

        if (!$customer) {
            if ($email === '') {
                return null;
            }
            $collision = $this->one('SELECT id, user_type, deleted_at FROM users WHERE LOWER(email)=LOWER(?) LIMIT 1', [$email]);
            if ($collision) {
                if (($collision['user_type'] ?? '') !== 'customer') {
                    return null;
                }
                $userId = (int) $collision['id'];
                if (!empty($collision['deleted_at'])) {
                    $this->db->prepare("UPDATE users SET deleted_at=NULL, status='active', updated_at=NOW() WHERE id=?")->execute([$userId]);
                }
            } else {
                [$firstName, $lastName] = $this->splitName((string) ($merged['title'] ?? $record['title'] ?? 'Partner'));
                $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
                $status = ($record['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
                $this->db->prepare(
                    "INSERT INTO users (first_name, last_name, email, password, user_type, status)
                     VALUES (?, ?, ?, ?, 'customer', ?)"
                )->execute([$firstName, $lastName, $email, $randomHash, $status]);
                $userId = (int) $this->db->lastInsertId();
            }
        } else {
            $userId = (int) $customer['id'];
        }

        $profile = $this->one('SELECT id FROM customer_profiles WHERE user_id=? LIMIT 1', [$userId]);
        $businessType = \App\Config\PartnerOptions::formatStorageValue(
            (string) ($merged['company_type'] ?? ''),
            (string) ($merged['company_type_other'] ?? '')
        );
        $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($merged['organization_registration_year'] ?? null);
        if (!$profile) {
            if ($this->hasColumn('customer_profiles', 'organization_registration_year')) {
                $this->db->prepare(
                    'INSERT INTO customer_profiles (user_id, customer_record_id, company_name, mobile, contact_person, state, business_type, annual_turnover_range, organization_registration_year)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $userId,
                    $recordId,
                    ($merged['company'] ?? '') !== '' ? (string) $merged['company'] : null,
                    ($merged['phone'] ?? '') !== '' ? (string) $merged['phone'] : null,
                    ($merged['title'] ?? $record['title'] ?? '') !== '' ? (string) ($merged['title'] ?? $record['title']) : null,
                    ($merged['state'] ?? '') !== '' ? (string) $merged['state'] : null,
                    $businessType !== '' ? $businessType : null,
                    ($merged['annual_turnover_range'] ?? '') !== '' ? (string) $merged['annual_turnover_range'] : null,
                    $regYear,
                ]);
            } else {
                $this->db->prepare(
                    'INSERT INTO customer_profiles (user_id, customer_record_id, company_name, mobile, contact_person, state, business_type, annual_turnover_range)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $userId,
                    $recordId,
                    ($merged['company'] ?? '') !== '' ? (string) $merged['company'] : null,
                    ($merged['phone'] ?? '') !== '' ? (string) $merged['phone'] : null,
                    ($merged['title'] ?? $record['title'] ?? '') !== '' ? (string) ($merged['title'] ?? $record['title']) : null,
                    ($merged['state'] ?? '') !== '' ? (string) $merged['state'] : null,
                    $businessType !== '' ? $businessType : null,
                    ($merged['annual_turnover_range'] ?? '') !== '' ? (string) $merged['annual_turnover_range'] : null,
                ]);
            }
        } else {
            $this->db->prepare('UPDATE customer_profiles SET customer_record_id=? WHERE id=?')->execute([$recordId, (int) $profile['id']]);
        }

        if ((int) ($existingData['user_id'] ?? 0) !== $userId) {
            $existingData['user_id'] = $userId;
            if (empty($existingData['joined_at']) && !empty($record['created_at'])) {
                $existingData['joined_at'] = substr((string) $record['created_at'], 0, 10);
            }
            $this->db->prepare('UPDATE admin_records SET data=? WHERE id=?')->execute([
                json_encode($existingData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $recordId,
            ]);
        }

        return $userId;
    }

    public function hydrateAdminCustomerRecord(array $record): array
    {
        $customer = $this->customerForAdminRecord((int) ($record['id'] ?? 0));
        if (!$customer && !empty($record['user_id'])) {
            $customer = $this->findCustomer((int) $record['user_id']);
        }
        if ($customer) {
            if (($record['organization_registration_year'] ?? '') === '' && !empty($customer['organization_registration_year'])) {
                $record['organization_registration_year'] = (string) $customer['organization_registration_year'];
            }
            $summary = $this->turnoverSummary((int) $customer['id']);
            if ($summary['previous_amount'] !== null) {
                $record['previous_fy_turnover'] = (string) $summary['previous_amount'];
            }
        }
        return $record;
    }

    public function syncCustomerEnhancementsFromAdminForm(int $recordId, array $data, int $adminId, string $mode = 'update'): void
    {
        $customerId = $this->ensureCustomerProfileForRecord($recordId, $data);
        if ($customerId === null) {
            return;
        }

        if ($this->hasColumn('customer_profiles', 'organization_registration_year')) {
            $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($data['organization_registration_year'] ?? null);
            $this->db->prepare('UPDATE customer_profiles SET organization_registration_year=?, updated_at=NOW() WHERE user_id=?')
                ->execute([$regYear, $customerId]);
        }

        $previousFy = \App\Services\FinancialYearService::previous();
        $amount = \App\Services\FinancialYearService::parseAmount($data['previous_fy_turnover'] ?? null);
        if ($amount !== null) {
            $this->upsertTurnover(
                $customerId,
                $previousFy,
                $amount,
                $adminId > 0 ? $adminId : null,
                'admin',
                'INR',
                $mode === 'create' ? 'Entered during partner creation' : 'Updated via partner edit form'
            );
        }
    }

    public function turnovers(int $customerId): array
    {
        if (!$this->hasTable('partner_turnovers')) {
            return [];
        }
        return $this->all(
            "SELECT t.*, COALESCE(NULLIF(CONCAT_WS(' ', u.first_name, u.last_name), ''), 'System') AS updated_by_name
             FROM partner_turnovers t
             LEFT JOIN users u ON u.id = t.updated_by
             WHERE t.customer_id = ?
             ORDER BY t.financial_year DESC, t.updated_at DESC",
            [$customerId]
        );
    }

    public function turnoverSummary(int $customerId): array
    {
        $currentFy = \App\Services\FinancialYearService::current();
        $previousFy = \App\Services\FinancialYearService::previous();
        $history = $this->turnovers($customerId);

        $currentAmount = null;
        $previousAmount = null;
        $currentRow = null;
        $previousRow = null;

        foreach ($history as $row) {
            $normalized = \App\Services\FinancialYearService::normalize((string) ($row['financial_year'] ?? ''));
            if ($normalized === $currentFy && $currentRow === null) {
                $currentRow = $row;
                $currentAmount = (float) $row['amount'];
            } elseif ($normalized === $previousFy && $previousRow === null) {
                $previousRow = $row;
                $previousAmount = (float) $row['amount'];
            }
        }

        return [
            'current_fy' => $currentFy,
            'current_amount' => $currentAmount,
            'current_row' => $currentRow,
            'previous_fy' => $previousFy,
            'previous_amount' => $previousAmount,
            'previous_row' => $previousRow,
            'history' => $history,
        ];
    }

    public function turnoverLogs(int $customerId): array
    {
        if (!$this->hasTable('partner_turnover_logs')) {
            return [];
        }
        return $this->all(
            "SELECT l.*, COALESCE(NULLIF(CONCAT_WS(' ', u.first_name, u.last_name), ''), IF(l.source='customer','Partner','Udyam Admin')) AS updated_by_name
             FROM partner_turnover_logs l
             LEFT JOIN users u ON u.id = l.updated_by
             WHERE l.customer_id = ?
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT 100",
            [$customerId]
        );
    }

    public function upsertTurnover(
        int $customerId,
        string $financialYear,
        float $amount,
        ?int $actorId,
        string $source = 'admin',
        string $currency = 'INR',
        ?string $notes = null
    ): void {
        if (!$this->hasTable('partner_turnovers')) {
            throw new \RuntimeException('Turnover tracking table is not installed yet. Please run the Partner Management database update.');
        }

        $fy = \App\Services\FinancialYearService::normalize($financialYear);
        if ($fy === null) {
            throw new \InvalidArgumentException('Please specify a valid financial year.');
        }
        $startYear = \App\Services\FinancialYearService::startYear($fy);
        if ($startYear === null || $startYear > \App\Services\FinancialYearService::currentStartYear()) {
            throw new \InvalidArgumentException('Future financial years cannot be entered yet.');
        }
        if ($amount < 0) {
            throw new \InvalidArgumentException('Turnover amount cannot be negative.');
        }

        $amount = round($amount, 2);
        $currency = strtoupper(trim($currency)) ?: 'INR';
        $notes = $notes !== null ? mb_substr(trim($notes), 0, 500) : null;
        if ($notes === '') {
            $notes = null;
        }

        $existing = $this->one(
            'SELECT id, amount FROM partner_turnovers WHERE customer_id=? AND financial_year=? LIMIT 1',
            [$customerId, $fy]
        );
        $previousAmount = $existing !== null ? round((float) $existing['amount'], 2) : null;
        $changed = $previousAmount === null || abs($previousAmount - $amount) > 0.009;

        $this->db->prepare(
            'INSERT INTO partner_turnovers (customer_id, financial_year, amount, currency, notes, updated_by)
             VALUES (:customer_id, :fy, :amount, :currency, :notes, :updated_by)
             ON DUPLICATE KEY UPDATE
                amount = VALUES(amount),
                currency = VALUES(currency),
                notes = COALESCE(VALUES(notes), notes),
                updated_by = VALUES(updated_by),
                updated_at = NOW()'
        )->execute([
            'customer_id' => $customerId,
            'fy' => $fy,
            'amount' => $amount,
            'currency' => $currency,
            'notes' => $notes,
            'updated_by' => $actorId,
        ]);

        if ($changed && $this->hasTable('partner_turnover_logs')) {
            $this->db->prepare(
                'INSERT INTO partner_turnover_logs (customer_id, financial_year, previous_amount, new_amount, currency, source, updated_by, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$customerId, $fy, $previousAmount, $amount, $currency, $source, $actorId, $notes]);
        }

        if ($fy === \App\Services\FinancialYearService::previous()) {
            $bucket = \App\Services\FinancialYearService::bucketForAmount($amount);
            $this->db->prepare('UPDATE customer_profiles SET annual_turnover_range=? WHERE user_id=?')->execute([$bucket, $customerId]);
            $profile = $this->one('SELECT customer_record_id FROM customer_profiles WHERE user_id=? LIMIT 1', [$customerId]);
            if (!empty($profile['customer_record_id'])) {
                $rec = $this->one('SELECT data FROM admin_records WHERE id=? LIMIT 1', [(int) $profile['customer_record_id']]);
                if ($rec) {
                    $recData = json_decode((string) $rec['data'], true) ?: [];
                    $recData['annual_turnover_range'] = $bucket;
                    $recData['previous_fy_turnover'] = number_format($amount, 2, '.', '');
                    $recData['previous_fy'] = $fy;
                    $this->db->prepare('UPDATE admin_records SET data=? WHERE id=?')->execute([
                        json_encode($recData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        (int) $profile['customer_record_id'],
                    ]);
                }
            }
        }

        if ($changed) {
            $formatted = \App\Services\FinancialYearService::formatInr($amount);
            $this->logForActor(
                $customerId,
                $actorId ?: $customerId,
                'turnover_updated',
                "Annual turnover for FY {$fy} saved as {$formatted}.",
                'turnover',
                $customerId
            );
        }
    }

    public function updateMou(int $customerId, array $input, int $adminId, ?int $signedDocumentId = null): void
    {
        if (!$this->hasColumn('customer_profiles', 'mou_status')) {
            throw new \RuntimeException('MOU columns are not installed yet. Please run the Partner Management database update.');
        }

        $current = $this->findCustomer($customerId);
        if (!$current) {
            throw new \InvalidArgumentException('Partner account not found.');
        }

        $previousStatus = \App\Config\PartnerOptions::normalizeMouStatus((string) ($current['mou_status'] ?? 'not_signed'));
        $newStatus = \App\Config\PartnerOptions::normalizeMouStatus((string) ($input['mou_status'] ?? 'not_signed'));

        $canManageReason = (bool) ($input['can_manage_reason'] ?? true);
        $signedDate = $this->normalizeSqlDate($input['mou_signed_date'] ?? null);
        $lastFollowup = $this->normalizeSqlDate($input['mou_last_followup_date'] ?? null);
        $nextFollowup = $this->normalizeSqlDate($input['mou_next_followup_date'] ?? null);
        $pendingWith = $newStatus === 'pending'
            ? \App\Config\PartnerOptions::normalizePendingWith((string) ($input['mou_pending_with'] ?? ''))
            : null;
        if ($pendingWith === '') {
            $pendingWith = null;
        }

        if ($canManageReason) {
            $pendingReason = $newStatus === 'pending' ? trim((string) ($input['mou_pending_reason'] ?? '')) : null;
            if ($pendingReason === '') {
                $pendingReason = null;
            }
        } else {
            $pendingReason = $current['mou_pending_reason'] ?? null;
        }

        $remarks = trim((string) ($input['mou_remarks'] ?? ''));
        if ($remarks === '') {
            $remarks = null;
        }

        if ($newStatus === 'signed' && $signedDate === null) {
            $signedDate = date('Y-m-d');
        }
        if ($newStatus !== 'signed' && empty($input['keep_signed_date'])) {
            $signedDate = null;
        }

        $docId = $signedDocumentId ?: (!empty($input['mou_document_id']) ? (int) $input['mou_document_id'] : (!empty($current['mou_document_id']) ? (int) $current['mou_document_id'] : null));
        if ($docId !== null && $docId > 0) {
            $docCheck = $this->documentForCustomer($customerId, $docId, true);
            if (!$docCheck) {
                $docId = null;
            }
        } else {
            $docId = null;
        }

        $this->db->prepare(
            'UPDATE customer_profiles
             SET mou_status = :mou_status,
                 mou_signed_date = :mou_signed_date,
                 mou_pending_with = :mou_pending_with,
                 mou_pending_reason = :mou_pending_reason,
                 mou_last_followup_date = :mou_last_followup_date,
                 mou_next_followup_date = :mou_next_followup_date,
                 mou_remarks = :mou_remarks,
                 mou_document_id = :mou_document_id,
                 updated_at = NOW()
             WHERE user_id = :customer_id'
        )->execute([
            'mou_status' => $newStatus,
            'mou_signed_date' => $signedDate,
            'mou_pending_with' => $pendingWith,
            'mou_pending_reason' => $pendingReason,
            'mou_last_followup_date' => $lastFollowup,
            'mou_next_followup_date' => $nextFollowup,
            'mou_remarks' => $remarks,
            'mou_document_id' => $docId,
            'customer_id' => $customerId,
        ]);

        if ($this->hasTable('partner_mou_logs')) {
            $this->db->prepare(
                'INSERT INTO partner_mou_logs (customer_id, previous_status, new_status, pending_with, pending_reason, signed_date, last_followup_date, next_followup_date, remarks, mou_document_id, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $customerId,
                $previousStatus,
                $newStatus,
                $pendingWith,
                $pendingReason,
                $signedDate,
                $lastFollowup,
                $nextFollowup,
                $remarks,
                $docId,
                $adminId,
            ]);
        }

        if (!empty($current['customer_record_id'])) {
            $rec = $this->one('SELECT data FROM admin_records WHERE id=? LIMIT 1', [(int) $current['customer_record_id']]);
            if ($rec) {
                $recData = json_decode((string) $rec['data'], true) ?: [];
                $recData['mou_status'] = $newStatus;
                $recData['mou_pending_with'] = $pendingWith;
                $this->db->prepare('UPDATE admin_records SET data=? WHERE id=?')->execute([
                    json_encode($recData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    (int) $current['customer_record_id'],
                ]);
            }
        }

        // Log non-sensitive status transition in shared activity log (never include internal remarks/reasons).
        $statusLabel = \App\Config\PartnerOptions::mouStatusLabel($newStatus);
        $this->logForActor(
            $customerId,
            $adminId,
            'mou_status_updated',
            "MOU status updated to {$statusLabel}.",
            'mou',
            $customerId
        );
    }

    public function mouLogs(int $customerId): array
    {
        if (!$this->hasTable('partner_mou_logs')) {
            return [];
        }
        return $this->all(
            "SELECT l.*, COALESCE(NULLIF(CONCAT_WS(' ', u.first_name, u.last_name), ''), 'Administrator') AS updated_by_name,
                    d.title AS document_title, d.original_name AS document_filename
             FROM partner_mou_logs l
             LEFT JOIN users u ON u.id = l.updated_by
             LEFT JOIN customer_documents d ON d.id = l.mou_document_id AND d.deleted_at IS NULL
             WHERE l.customer_id = ?
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT 100",
            [$customerId]
        );
    }

    public function reviews(int $customerId): array
    {
        if (!$this->hasTable('partner_reviews')) {
            return [];
        }
        return $this->all(
            "SELECT r.*, COALESCE(NULLIF(CONCAT_WS(' ', u.first_name, u.last_name), ''), 'Administrator') AS reviewed_by_name
             FROM partner_reviews r
             LEFT JOIN users u ON u.id = r.reviewed_by
             WHERE r.customer_id = ?
             ORDER BY r.reviewed_at DESC, r.id DESC
             LIMIT 100",
            [$customerId]
        );
    }

    public function addReview(int $customerId, array $input, int $adminId): int
    {
        if (!$this->hasTable('partner_reviews')) {
            throw new \RuntimeException('Rating table is not installed yet. Please run the Partner Management database update.');
        }

        $reason = trim((string) ($input['review_reason'] ?? ''));
        if ($reason === '') {
            throw new \InvalidArgumentException('Review Reason is required when submitting an internal rating.');
        }

        $criteriaScores = [];
        $parsedCriteria = [];
        foreach (array_keys(\App\Config\PartnerOptions::RATING_CRITERIA) as $key) {
            $val = isset($input[$key]) && $input[$key] !== '' ? (int) $input[$key] : null;
            if ($val !== null) {
                $val = max(1, min(5, $val));
                $criteriaScores[] = $val;
            }
            $parsedCriteria[$key] = $val;
        }

        $overallRaw = $input['overall_rating'] ?? '';
        if ($overallRaw !== '' && is_numeric($overallRaw)) {
            $overall = max(1.0, min(5.0, round((float) $overallRaw, 2)));
        } elseif ($criteriaScores !== []) {
            $overall = round(array_sum($criteriaScores) / count($criteriaScores), 2);
        } else {
            throw new \InvalidArgumentException('Select an overall star rating between 1 and 5.');
        }

        $feedback = trim((string) ($input['feedback'] ?? ''));
        $visibility = (($input['visibility'] ?? 'internal') === 'published') ? 'published' : 'internal';

        $this->db->prepare(
            'INSERT INTO partner_reviews
             (customer_id, overall_rating, cooperation_rating, behaviour_rating, payment_rating, documentation_rating, relationship_rating, review_reason, feedback, visibility, reviewed_by, reviewed_at)
             VALUES (:customer_id, :overall, :coop, :behav, :pay, :doc, :rel, :reason, :feedback, :visibility, :reviewed_by, NOW())'
        )->execute([
            'customer_id' => $customerId,
            'overall' => $overall,
            'coop' => $parsedCriteria['cooperation_rating'],
            'behav' => $parsedCriteria['behaviour_rating'],
            'pay' => $parsedCriteria['payment_rating'],
            'doc' => $parsedCriteria['documentation_rating'],
            'rel' => $parsedCriteria['relationship_rating'],
            'reason' => mb_substr($reason, 0, 500),
            'feedback' => $feedback !== '' ? $feedback : null,
            'visibility' => $visibility,
            'reviewed_by' => $adminId,
        ]);
        $id = (int) $this->db->lastInsertId();

        if ($this->hasColumn('customer_profiles', 'udyam_rating')) {
            $this->db->prepare('UPDATE customer_profiles SET udyam_rating=?, updated_at=NOW() WHERE user_id=?')
                ->execute([$overall, $customerId]);
        }

        return $id;
    }

    public function ensureDefaultFolders(int $customerId, ?int $actorId = null): void
    {
        if (!$this->hasTable('customer_document_folders') || $customerId <= 0) {
            return;
        }

        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO customer_document_folders (customer_id, name, slug, is_default, visibility, is_archived, sort_order, created_by)
             VALUES (?, ?, ?, 1, 'shared', 0, ?, ?)"
        );
        foreach (\App\Config\PartnerOptions::DEFAULT_DOCUMENT_FOLDERS as $folder) {
            $stmt->execute([$customerId, $folder['name'], $folder['slug'], $folder['sort_order'], $actorId]);
        }

        if ($this->hasColumn('customer_documents', 'folder_id')) {
            $unassigned = $this->all(
                'SELECT id, category, document_type FROM customer_documents WHERE customer_id=? AND deleted_at IS NULL AND folder_id IS NULL',
                [$customerId]
            );
            if ($unassigned !== []) {
                $folderRows = $this->all('SELECT id, slug FROM customer_document_folders WHERE customer_id=?', [$customerId]);
                $slugMap = [];
                foreach ($folderRows as $fRow) {
                    $slugMap[(string) $fRow['slug']] = (int) $fRow['id'];
                }
                $updateStmt = $this->db->prepare('UPDATE customer_documents SET folder_id=? WHERE id=?');
                foreach ($unassigned as $doc) {
                    $targetSlug = \App\Config\PartnerOptions::folderSlugForLegacyCategory((string) ($doc['category'] ?? ''), (string) ($doc['document_type'] ?? ''));
                    $targetId = $slugMap[$targetSlug] ?? ($slugMap['other'] ?? null);
                    if ($targetId !== null) {
                        $updateStmt->execute([$targetId, (int) $doc['id']]);
                    }
                }
            }
        }
    }

    public function foldersForCustomer(int $customerId, bool $includePrivate = true, bool $archivedOnly = false): array
    {
        if (!$this->hasTable('customer_document_folders') || $customerId <= 0) {
            return [];
        }
        $this->ensureDefaultFolders($customerId);

        $visSql = (!$includePrivate && $this->hasColumn('customer_documents', 'visibility'))
            ? " AND (d.visibility IS NULL OR d.visibility <> 'private')"
            : '';
        $folderVisSql = !$includePrivate ? " AND f.visibility <> 'private'" : '';
        $archVal = $archivedOnly ? 1 : 0;

        return $this->all(
            "SELECT f.*,
                    COUNT(d.id) AS document_count,
                    MAX(COALESCE(d.updated_at, d.created_at)) AS last_document_at
             FROM customer_document_folders f
             LEFT JOIN customer_documents d ON d.folder_id = f.id AND d.customer_id = f.customer_id AND d.deleted_at IS NULL{$visSql}
             WHERE f.customer_id = ? AND f.is_archived = ?{$folderVisSql}
             GROUP BY f.id
             ORDER BY f.sort_order ASC, f.name ASC",
            [$customerId, $archVal]
        );
    }

    public function findFolderForCustomer(int $customerId, int $folderId): ?array
    {
        if (!$this->hasTable('customer_document_folders')) {
            return null;
        }
        return $this->one('SELECT * FROM customer_document_folders WHERE id=? AND customer_id=? LIMIT 1', [$folderId, $customerId]);
    }

    public function createFolder(int $customerId, string $name, int $actorId, string $visibility = 'shared'): int
    {
        if (!$this->hasTable('customer_document_folders')) {
            throw new \RuntimeException('Document folder table is not installed yet.');
        }
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Folder name must be between 2 and 100 characters.');
        }
        $this->ensureDefaultFolders($customerId, $actorId);
        $baseSlug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-')) ?: 'folder';
        $slug = substr($baseSlug, 0, 100);
        $counter = 1;
        while ($this->one('SELECT id FROM customer_document_folders WHERE customer_id=? AND slug=? LIMIT 1', [$customerId, $slug])) {
            $counter++;
            $slug = substr($baseSlug, 0, 90) . '-' . $counter;
        }
        $vis = $visibility === 'private' ? 'private' : 'shared';
        $this->db->prepare(
            'INSERT INTO customer_document_folders (customer_id, name, slug, is_default, visibility, is_archived, sort_order, created_by, updated_by)
             VALUES (?, ?, ?, 0, ?, 0, 200, ?, ?)'
        )->execute([$customerId, $name, $slug, $vis, $actorId, $actorId]);

        return (int) $this->db->lastInsertId();
    }

    public function renameFolder(int $customerId, int $folderId, string $name, int $actorId): void
    {
        $folder = $this->findFolderForCustomer($customerId, $folderId);
        if (!$folder) {
            throw new \InvalidArgumentException('Folder not found for this partner.');
        }
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Folder name must be between 2 and 100 characters.');
        }
        $this->db->prepare('UPDATE customer_document_folders SET name=?, updated_by=?, updated_at=NOW() WHERE id=? AND customer_id=?')
            ->execute([$name, $actorId, $folderId, $customerId]);
    }

    public function archiveFolder(int $customerId, int $folderId, int $actorId, bool $archived = true): void
    {
        $folder = $this->findFolderForCustomer($customerId, $folderId);
        if (!$folder) {
            throw new \InvalidArgumentException('Folder not found for this partner.');
        }
        $this->db->prepare('UPDATE customer_document_folders SET is_archived=?, updated_by=?, updated_at=NOW() WHERE id=? AND customer_id=?')
            ->execute([$archived ? 1 : 0, $actorId, $folderId, $customerId]);
    }

    public function moveDocumentToFolder(int $customerId, int $documentId, int $folderId, int $actorId): void
    {
        if (!$this->hasColumn('customer_documents', 'folder_id')) {
            throw new \RuntimeException('Folder column is not installed yet.');
        }
        $doc = $this->documentForCustomer($customerId, $documentId, true);
        if (!$doc) {
            throw new \InvalidArgumentException('Document not found for this partner.');
        }
        $folder = $this->findFolderForCustomer($customerId, $folderId);
        if (!$folder || (int) $folder['is_archived'] === 1) {
            throw new \InvalidArgumentException('Select an active destination folder.');
        }
        $this->db->prepare('UPDATE customer_documents SET folder_id=?, updated_at=NOW() WHERE id=? AND customer_id=?')
            ->execute([$folderId, $documentId, $customerId]);
        $this->logForActor(
            $customerId,
            $actorId,
            'document_moved',
            "Moved document '{$doc['title']}' into folder '{$folder['name']}'.",
            'document',
            $documentId
        );
    }

    public function updateDocumentInWorkspace(int $customerId, int $documentId, array $data, int $actorId): void
    {
        $doc = $this->documentForCustomer($customerId, $documentId, true);
        if (!$doc) {
            throw new \InvalidArgumentException('Document not found.');
        }
        $title = mb_substr(trim((string) ($data['title'] ?? $doc['title'])), 0, 255) ?: (string) $doc['title'];
        $status = (string) ($data['status'] ?? $doc['status']);
        $expiresAt = $this->normalizeSqlDate($data['expires_at'] ?? ($doc['expires_at'] ?? null));
        $visibility = (($data['visibility'] ?? ($doc['visibility'] ?? 'shared')) === 'private') ? 'private' : 'shared';
        $folderId = isset($data['folder_id']) && (int) $data['folder_id'] > 0 ? (int) $data['folder_id'] : ($doc['folder_id'] ?? null);
        if ($folderId !== null && !$this->findFolderForCustomer($customerId, (int) $folderId)) {
            $folderId = $doc['folder_id'] ?? null;
        }

        if ($this->hasColumn('customer_documents', 'folder_id') && $this->hasColumn('customer_documents', 'visibility')) {
            $this->db->prepare(
                'UPDATE customer_documents SET title=?, folder_id=?, status=?, expires_at=?, visibility=?, updated_at=NOW() WHERE id=? AND customer_id=?'
            )->execute([$title, $folderId, $status, $expiresAt, $visibility, $documentId, $customerId]);
        } else {
            $this->db->prepare(
                'UPDATE customer_documents SET title=?, status=?, updated_at=NOW() WHERE id=? AND customer_id=?'
            )->execute([$title, $status, $documentId, $customerId]);
        }
    }

    public function deleteDocumentInWorkspace(int $customerId, int $documentId): ?array
    {
        $doc = $this->documentForCustomer($customerId, $documentId, true);
        if (!$doc) {
            return null;
        }
        $this->db->prepare('UPDATE customer_documents SET deleted_at=NOW() WHERE id=? AND customer_id=?')->execute([$documentId, $customerId]);
        return $doc;
    }

    public function createAdminDocument(int $customerId, array $data, int $adminId): int
    {
        $hasFolderCol = $this->hasColumn('customer_documents', 'folder_id');
        $hasVisCol = $this->hasColumn('customer_documents', 'visibility');
        $folderId = null;
        if ($hasFolderCol && $this->hasTable('customer_document_folders')) {
            $this->ensureDefaultFolders($customerId, $adminId);
            $requestedFolderId = (int) ($data['folder_id'] ?? 0);
            if ($requestedFolderId > 0) {
                $folder = $this->findFolderForCustomer($customerId, $requestedFolderId);
                if ($folder) {
                    $folderId = (int) $folder['id'];
                }
            }
            if ($folderId === null) {
                $slug = \App\Config\PartnerOptions::folderSlugForLegacyCategory((string) ($data['category'] ?? 'others'), (string) ($data['document_type'] ?? ''));
                $folder = $this->one('SELECT id FROM customer_document_folders WHERE customer_id=? AND slug=? LIMIT 1', [$customerId, $slug]);
                $folderId = $folder ? (int) $folder['id'] : null;
            }
        }

        if ($hasFolderCol && $hasVisCol) {
            $visibility = (($data['visibility'] ?? 'shared') === 'private') ? 'private' : 'shared';
            $stmt = $this->db->prepare(
                "INSERT INTO customer_documents
                 (customer_id, service_request_id, category, folder_id, document_type, title, description, original_name, stored_name, file_path, mime_type, file_size, source, status, visibility, expires_at, uploaded_by)
                 VALUES (:customer, :request, :category, :folder_id, :doc_type, :title, :description, :original, :stored, :path, :mime, :size, 'admin', :status, :visibility, :expires, :uploader)"
            );
            $stmt->execute([
                'customer' => $customerId,
                'request' => ($data['service_request_id'] ?? 0) ?: null,
                'category' => $data['category'] ?? 'others',
                'folder_id' => $folderId,
                'doc_type' => ($data['document_type'] ?? '') ?: null,
                'title' => $data['title'],
                'description' => ($data['description'] ?? '') ?: null,
                'original' => $data['original_name'],
                'stored' => $data['stored_name'],
                'path' => $data['file_path'],
                'mime' => $data['mime_type'],
                'size' => $data['file_size'],
                'status' => $data['status'] ?? 'verified',
                'visibility' => $visibility,
                'expires' => $this->normalizeSqlDate($data['expires_at'] ?? null),
                'uploader' => $adminId,
            ]);
            return (int) $this->db->lastInsertId();
        }

        $stmt = $this->db->prepare(
            "INSERT INTO customer_documents
             (customer_id, service_request_id, category, title, original_name, stored_name, file_path, mime_type, file_size, source, status, uploaded_by)
             VALUES (:customer, :request, :category, :title, :original, :stored, :path, :mime, :size, 'admin', :status, :uploader)"
        );
        $stmt->execute([
            'customer' => $customerId,
            'request' => ($data['service_request_id'] ?? 0) ?: null,
            'category' => $data['category'] ?? 'others',
            'title' => $data['title'],
            'original' => $data['original_name'],
            'stored' => $data['stored_name'],
            'path' => $data['file_path'],
            'mime' => $data['mime_type'],
            'size' => $data['file_size'],
            'status' => $data['status'] ?? 'verified',
            'uploader' => $adminId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    private function normalizeSqlDate(mixed $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $ts = strtotime($raw);
        return $ts === false ? null : date('Y-m-d', $ts);
    }
}
