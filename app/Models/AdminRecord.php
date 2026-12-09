<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class AdminRecord extends Model
{
    protected string $table = 'admin_records';
    private array $schemaCache = [];

    private function hasTable(string $table): bool
    {
        $key = 't:' . $table;
        if (array_key_exists($key, $this->schemaCache)) {
            return $this->schemaCache[$key];
        }
        $s = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $s->execute([$table]);
        return $this->schemaCache[$key] = (int) $s->fetchColumn() > 0;
    }

    private function hasColumn(string $table, string $column): bool
    {
        $key = 'c:' . $table . '.' . $column;
        if (array_key_exists($key, $this->schemaCache)) {
            return $this->schemaCache[$key];
        }
        $s = $this->db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $s->execute([$table, $column]);
        return $this->schemaCache[$key] = (int) $s->fetchColumn() > 0;
    }

    public function paginate(string $module, int $page, int $perPage, string $search = ''): array
    {
        $offset = ($page - 1) * $perPage;
        $sql = 'SELECT * FROM admin_records WHERE module = :module AND deleted_at IS NULL';
        $params = ['module' => $module];
        if ($search !== '') {
            $sql .= ' AND (title LIKE :title_search OR data LIKE :data_search)';
            $term = '%' . $search . '%';
            $params['title_search'] = $term;
            $params['data_search'] = $term;
        }
        $sql .= ' ORDER BY sort_order ASC, created_at DESC LIMIT :limit OFFSET :offset';
        $statement = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function total(string $module, string $search = ''): int
    {
        $sql = 'SELECT COUNT(*) FROM admin_records WHERE module = :module AND deleted_at IS NULL';
        $params = ['module' => $module];
        if ($search !== '') {
            $sql .= ' AND (title LIKE :title_search OR data LIKE :data_search)';
            $term = '%' . $search . '%';
            $params['title_search'] = $term;
            $params['data_search'] = $term;
        }
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    public function paginateTenders(int $page, int $perPage, array $filters): array
    {
        [$where,$params]=$this->tenderConditions($filters);$offset=($page-1)*$perPage;$sort=$filters['sort']??'latest';
        $date="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'')";
        $order=in_array($sort,['latest','deadline','ongoing'],true)
            ? "{$date} ASC, created_at DESC"
            : "{$date} DESC, created_at DESC";
        $statement=$this->db->prepare("SELECT * FROM admin_records WHERE {$where} ORDER BY {$order} LIMIT :limit OFFSET :offset");
        foreach($params as $key=>$value)$statement->bindValue(':'.$key,$value);$statement->bindValue(':limit',$perPage,PDO::PARAM_INT);$statement->bindValue(':offset',$offset,PDO::PARAM_INT);$statement->execute();
        return array_map([$this,'hydrate'],$statement->fetchAll());
    }

    public function exportTenders(array $filters):array
    {
        [$where,$params]=$this->tenderConditions($filters);
        $date="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'')";
        $statement=$this->db->prepare("SELECT * FROM admin_records WHERE {$where} ORDER BY CASE WHEN {$date}='' THEN 1 ELSE 0 END,{$date} ASC,created_at DESC");
        $statement->execute($params);
        return array_map([$this,'hydrate'],$statement->fetchAll());
    }

    public function tendersTotal(array $filters): int
    {
        [$where,$params]=$this->tenderConditions($filters);$statement=$this->db->prepare("SELECT COUNT(*) FROM admin_records WHERE {$where}");$statement->execute($params);return (int)$statement->fetchColumn();
    }

    public function tenderFilterOptions(): array
    {
        $statement=$this->db->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(data,'$.region')) AS region, JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by')) AS invited_by FROM admin_records WHERE module='tenders' AND deleted_at IS NULL");$regions=[];$organisations=[];
        foreach($statement->fetchAll() as $row){$region=trim((string)($row['region']??''));$organisation=trim((string)($row['invited_by']??''));if($region!=='')$regions[$region]=true;if($organisation!=='')$organisations[$organisation]=true;}ksort($regions,SORT_NATURAL|SORT_FLAG_CASE);ksort($organisations,SORT_NATURAL|SORT_FLAG_CASE);
        return ['regions'=>array_keys($regions),'organisations'=>array_keys($organisations)];
    }

    public function paginatePartners(int $page, int $perPage, array $filters): array
    {
        [$where, $params] = $this->partnerConditions($filters);
        $offset = ($page - 1) * $perPage;
        $sql = $this->partnerSelectSql() . " WHERE {$where} ORDER BY COALESCE(NULLIF(cp.company_name,''),ar.title),ar.created_at DESC LIMIT :limit OFFSET :offset";
        $statement = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function exportPartners(array $filters): array
    {
        [$where, $params] = $this->partnerConditions($filters);
        $sql = $this->partnerSelectSql() . " WHERE {$where} ORDER BY COALESCE(NULLIF(cp.company_name,''),ar.title),ar.created_at DESC LIMIT 10000";
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    private function partnerSelectSql(): string
    {
        $hasEnhancements = $this->hasColumn('customer_profiles', 'mou_status');
        $hasTurnovers = $this->hasTable('partner_turnovers');
        $hasReviews = $this->hasTable('partner_reviews');
        $prevFy = \App\Services\FinancialYearService::previous();
        $currFy = \App\Services\FinancialYearService::current();

        $extraCols = $hasEnhancements
            ? ", cp.organization_registration_year, cp.mou_status, cp.mou_signed_date, cp.mou_pending_with, cp.mou_pending_reason, cp.udyam_rating"
            : '';
        $turnoverCols = $hasTurnovers
            ? ", (SELECT pt.amount FROM partner_turnovers pt WHERE pt.customer_id = u.id AND pt.financial_year = " . $this->db->quote($prevFy) . " LIMIT 1) AS previous_fy_amount
               , (SELECT pt.amount FROM partner_turnovers pt WHERE pt.customer_id = u.id AND pt.financial_year = " . $this->db->quote($currFy) . " LIMIT 1) AS current_fy_amount"
            : '';
        $reviewCol = $hasReviews
            ? ", (SELECT pr.review_reason FROM partner_reviews pr WHERE pr.customer_id = u.id ORDER BY pr.reviewed_at DESC, pr.id DESC LIMIT 1) AS latest_review_reason"
            : '';

        return "SELECT ar.*, u.id customer_user_id, u.first_name, u.last_name, u.email user_email, u.status user_status,
                       cp.company_name, cp.mobile, cp.state, cp.city, cp.annual_turnover_range, cp.contact_person, cp.business_type
                       {$extraCols}{$turnoverCols}{$reviewCol},
                       (SELECT COUNT(*) FROM customer_documents cd WHERE cd.customer_id = u.id AND cd.deleted_at IS NULL) AS documents_count,
                       (SELECT sp.name FROM customer_subscriptions cs JOIN subscription_plans sp ON sp.id = cs.plan_id WHERE cs.customer_id = u.id AND cs.status = 'active' ORDER BY cs.expires_at DESC LIMIT 1) AS active_plan_name,
                       (SELECT cs.status FROM customer_subscriptions cs WHERE cs.customer_id = u.id ORDER BY FIELD(cs.status,'active','pending','suspended','expired','cancelled'), cs.updated_at DESC LIMIT 1) AS active_subscription_status
                FROM admin_records ar
                LEFT JOIN customer_profiles cp ON cp.customer_record_id = ar.id
                LEFT JOIN users u ON u.id = cp.user_id AND u.deleted_at IS NULL";
    }

    public function partnersTotal(array $filters): int
    {
        [$where,$params]=$this->partnerConditions($filters);
        $statement=$this->db->prepare("SELECT COUNT(*) FROM admin_records ar LEFT JOIN customer_profiles cp ON cp.customer_record_id=ar.id LEFT JOIN users u ON u.id=cp.user_id AND u.deleted_at IS NULL WHERE {$where}");
        $statement->execute($params);return (int)$statement->fetchColumn();
    }

    public function partnerFilterOptions(): array
    {
        $states=$this->db->query("SELECT DISTINCT state FROM customer_profiles WHERE state IS NOT NULL AND TRIM(state)<>'' ORDER BY state")->fetchAll(PDO::FETCH_COLUMN);
        $years = [];
        if ($this->hasColumn('customer_profiles', 'organization_registration_year')) {
            $years = $this->db->query('SELECT DISTINCT organization_registration_year FROM customer_profiles WHERE organization_registration_year IS NOT NULL ORDER BY organization_registration_year DESC')->fetchAll(PDO::FETCH_COLUMN);
        }
        return ['states'=>$states,'reg_years'=>$years,'turnovers'=>[
            'under_25_lakh'=>'Under ₹25 lakh','25_lakh_1_crore'=>'₹25 lakh – ₹1 crore','1_5_crore'=>'₹1 – ₹5 crore',
            '5_25_crore'=>'₹5 – ₹25 crore','25_100_crore'=>'₹25 – ₹100 crore','above_100_crore'=>'Above ₹100 crore','not_disclosed'=>'Not disclosed',
        ]];
    }

    private function partnerConditions(array $filters): array
    {
        $where="ar.module='customers' AND ar.deleted_at IS NULL";$params=[];
        if(($search=trim((string)($filters['search']??'')))!==''){
            $where.=" AND (ar.title LIKE :search OR ar.data LIKE :data_search OR REPLACE(ar.data,'_',' ') LIKE :data_space_search OR cp.company_name LIKE :company_search OR cp.contact_person LIKE :cp_search OR cp.mobile LIKE :mobile_search OR cp.state LIKE :state_search OR cp.city LIKE :city_search OR cp.business_type LIKE :business_search OR REPLACE(cp.business_type,'_',' ') LIKE :business_space_search OR u.email LIKE :email_search OR CONCAT_WS(' ',u.first_name,u.last_name) LIKE :name_search)";
            $term='%'.$search.'%';foreach(['search','data_search','data_space_search','company_search','cp_search','mobile_search','state_search','city_search','business_search','business_space_search','email_search','name_search'] as $key)$params[$key]=$term;
        }
        if(($state=trim((string)($filters['state']??'')))!==''){$where.=' AND cp.state=:state';$params['state']=$state;}
        if(($turnover=trim((string)($filters['turnover']??'')))!==''){$where.=' AND cp.annual_turnover_range=:turnover';$params['turnover']=$turnover;}
        $companyType=trim((string)($filters['company_type']??''));
        if($companyType!==''&&\App\Config\PartnerOptions::isValidCompanyType($companyType)){
            $effectiveType="COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.company_type')),''),cp.business_type,'')";
            $normalizedExpr="LOWER(REPLACE(REPLACE(TRIM({$effectiveType}),' ','_'),'-','_'))";
            if($companyType==='other'){
                $where.=" AND TRIM({$effectiveType})<>'' AND (LOWER(TRIM({$effectiveType}))='other' OR LOWER(TRIM({$effectiveType})) LIKE 'other:%' OR {$normalizedExpr} NOT IN ('government','ngo','semi_government','trust','private'))";
            }else{
                $where.=" AND {$normalizedExpr}=:company_type";
                $params['company_type']=$companyType;
            }
        }
        if ($this->hasColumn('customer_profiles', 'mou_status')) {
            if (($mouStatus = trim((string) ($filters['mou_status'] ?? ''))) !== '' && array_key_exists($mouStatus, \App\Config\PartnerOptions::MOU_STATUSES)) {
                $where .= " AND COALESCE(NULLIF(cp.mou_status,''),'not_signed') = :mou_status";
                $params['mou_status'] = $mouStatus;
            }
            if (($pendingWith = trim((string) ($filters['pending_with'] ?? ''))) !== '' && array_key_exists($pendingWith, \App\Config\PartnerOptions::MOU_PENDING_WITH)) {
                $where .= ' AND cp.mou_pending_with = :pending_with';
                $params['pending_with'] = $pendingWith;
            }
        }
        if ($this->hasColumn('customer_profiles', 'organization_registration_year')) {
            $regExpr = "COALESCE(cp.organization_registration_year, NULLIF(CAST(JSON_UNQUOTE(JSON_EXTRACT(ar.data,'$.organization_registration_year')) AS UNSIGNED), 0))";
            if (($regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($filters['reg_year'] ?? null)) !== null) {
                $where .= " AND {$regExpr} = :reg_year";
                $params['reg_year'] = $regYear;
            }
            if (($regFrom = \App\Config\PartnerOptions::normalizeRegistrationYear($filters['reg_year_from'] ?? null)) !== null) {
                $where .= " AND {$regExpr} >= :reg_year_from";
                $params['reg_year_from'] = $regFrom;
            }
            if (($regTo = \App\Config\PartnerOptions::normalizeRegistrationYear($filters['reg_year_to'] ?? null)) !== null) {
                $where .= " AND {$regExpr} <= :reg_year_to";
                $params['reg_year_to'] = $regTo;
            }
        }
        if ($this->hasColumn('customer_profiles', 'udyam_rating')) {
            if (isset($filters['rating_min']) && $filters['rating_min'] !== '' && is_numeric($filters['rating_min'])) {
                $where .= ' AND cp.udyam_rating >= :rating_min';
                $params['rating_min'] = (float) $filters['rating_min'];
            }
            if (isset($filters['rating_max']) && $filters['rating_max'] !== '' && is_numeric($filters['rating_max'])) {
                $where .= ' AND cp.udyam_rating <= :rating_max';
                $params['rating_max'] = (float) $filters['rating_max'];
            }
        }
        return [$where,$params];
    }

    private function tenderConditions(array $filters): array
    {
        $where="module='tenders' AND deleted_at IS NULL";$params=[];
        if(($search=trim((string)($filters['search']??'')))!==''){$where.=' AND (title LIKE :title_search OR data LIKE :data_search)';$term='%'.$search.'%';$params['title_search']=$term;$params['data_search']=$term;}
        if(($region=trim((string)($filters['region']??'')))!==''){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.region'))=:region";$params['region']=$region;}
        if(($invitedBy=trim((string)($filters['invited_by']??'')))!==''){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by'))=:invited_by";$params['invited_by']=$invitedBy;}
        $date="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'')";$sort=$filters['sort']??'latest';
        if($sort==='latest')$where.=" AND status IN ('active','published') AND {$date}<>'' AND {$date}>=CURDATE()";
        if($sort==='deadline')$where.=" AND {$date}<>''";
        if($sort==='expired')$where.=" AND {$date}<>'' AND (status='expired' OR {$date}<CURDATE())";
        if($sort==='ongoing')$where.=" AND status IN ('active','published') AND ({$date}='' OR {$date}>=CURDATE())";
        return [$where,$params];
    }

    public function countByStatuses(string $module, array $statuses): int
    {
        if ($statuses === []) return 0;
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $statement = $this->db->prepare(
            "SELECT COUNT(*) FROM admin_records
             WHERE module = ? AND status IN ({$placeholders}) AND deleted_at IS NULL"
        );
        $statement->execute(array_merge([$module], array_values($statuses)));
        return (int) $statement->fetchColumn();
    }

    public function updateStatuses(string $module, array $fromStatuses, string $toStatus): void
    {
        if ($fromStatuses === []) return;
        $placeholders = implode(',', array_fill(0, count($fromStatuses), '?'));
        $statement = $this->db->prepare(
            "UPDATE admin_records SET status = ?, updated_at = CURRENT_TIMESTAMP
             WHERE module = ? AND status IN ({$placeholders}) AND deleted_at IS NULL"
        );
        $statement->execute(array_merge([$toStatus, $module], array_values($fromStatuses)));
    }

    public function findForModule(string $module, int $id): ?array
    {
        if ($module === 'customers') {
            $statement = $this->db->prepare(
                'SELECT ar.*, cp.company_name AS profile_company_name, cp.business_type AS profile_business_type, cp.state AS profile_state, cp.annual_turnover_range AS profile_annual_turnover_range
                 FROM admin_records ar
                 LEFT JOIN customer_profiles cp ON cp.customer_record_id = ar.id
                 WHERE ar.id = :id AND ar.module = :module AND ar.deleted_at IS NULL LIMIT 1'
            );
        } else {
            $statement = $this->db->prepare(
                'SELECT * FROM admin_records WHERE id = :id AND module = :module AND deleted_at IS NULL LIMIT 1'
            );
        }
        $statement->execute(['id' => $id, 'module' => $module]);
        $record = $statement->fetch();
        return $record ? $this->hydrate($record) : null;
    }

    public function publishedForModule(string $module, int $limit = 12): array
    {
        $statement = $this->db->prepare(
            "SELECT * FROM admin_records
             WHERE module = :module AND status IN ('published', 'active') AND deleted_at IS NULL
             ORDER BY sort_order, created_at DESC LIMIT :limit"
        );
        $statement->bindValue(':module', $module);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function deleteManyForModule(string $module, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->db->prepare("UPDATE admin_records SET deleted_at = NOW() WHERE module = ? AND deleted_at IS NULL AND id IN ({$placeholders})");
        $statement->execute(array_merge([$module], $ids));
        return $statement->rowCount();
    }

    public function publicTenders(int $page = 1, int $perPage = 12, array $filters = []): array
    {
        [$where, $params] = $this->publicTenderConditions($filters);
        $offset = max(0, ($page - 1) * $perPage);
        $date = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'null'),'')";
        $timeline = (string) ($filters['timeline'] ?? 'all');

        $order = match ($timeline) {
            'closed' => "{$date} DESC, created_at DESC",
            default => "CASE WHEN status='expired' OR ({$date}<>'' AND {$date}<CURDATE()) THEN 1 ELSE 0 END ASC, CASE WHEN {$date}='' THEN 1 ELSE 0 END ASC, {$date} ASC, sort_order ASC, created_at DESC",
        };

        $statement = $this->db->prepare("SELECT * FROM admin_records WHERE {$where} ORDER BY {$order} LIMIT :limit OFFSET :offset");
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function publicTendersTotal(array $filters = []): int
    {
        [$where, $params] = $this->publicTenderConditions($filters);
        $statement = $this->db->prepare("SELECT COUNT(*) FROM admin_records WHERE {$where}");
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    private function normalizedTenderTypeExpr(): string
    {
        $rawType = "LOWER(COALESCE(NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.type')),''),'null'),'tender'))";
        return "CASE
            WHEN {$rawType} IN ('notice','notices') THEN 'notice'
            WHEN {$rawType} IN ('corrigendum','corrigenda') THEN 'corrigendum'
            ELSE 'tender'
        END";
    }

    public function publicTenderStats(): array
    {
        $date = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'null'),'')";
        $typeExpr = $this->normalizedTenderTypeExpr();
        $row = $this->db->query(
            "SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN {$typeExpr}='tender' THEN 1 ELSE 0 END) AS tender_count,
                SUM(CASE WHEN {$typeExpr}='notice' THEN 1 ELSE 0 END) AS notice_count,
                SUM(CASE WHEN {$typeExpr}='corrigendum' THEN 1 ELSE 0 END) AS corrigendum_count,
                SUM(CASE WHEN status IN ('active','published') AND ({$date}='' OR {$date}>=CURDATE()) THEN 1 ELSE 0 END) AS open_count
             FROM admin_records
             WHERE module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL"
        )->fetch() ?: [];

        return [
            'all' => (int) ($row['total_count'] ?? 0),
            'tender' => (int) ($row['tender_count'] ?? 0),
            'notice' => (int) ($row['notice_count'] ?? 0),
            'corrigendum' => (int) ($row['corrigendum_count'] ?? 0),
            'open' => (int) ($row['open_count'] ?? 0),
        ];
    }

    public function publicTenderFilterOptions(): array
    {
        $rows = $this->db->query(
            "SELECT
                JSON_UNQUOTE(JSON_EXTRACT(data,'$.region')) AS region,
                COALESCE(NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by')),''),'null'), NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.department')),''),'null'), '') AS authority
             FROM admin_records
             WHERE module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL"
        )->fetchAll();

        $regions = [];
        $authorities = [];
        foreach ($rows as $row) {
            $region = trim((string) ($row['region'] ?? ''));
            $authority = trim((string) ($row['authority'] ?? ''));
            if ($region !== '' && strtolower($region) !== 'null') $regions[$region] = true;
            if ($authority !== '' && strtolower($authority) !== 'null') $authorities[$authority] = true;
        }
        ksort($regions, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($authorities, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'regions' => array_keys($regions),
            'authorities' => array_keys($authorities),
        ];
    }

    public function findPublicTender(int $id): ?array
    {
        $statement = $this->db->prepare(
            "SELECT * FROM admin_records
             WHERE id = ? AND module = 'tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL
             LIMIT 1"
        );
        $statement->execute([$id]);
        $record = $statement->fetch();
        return $record ? $this->hydrate($record) : null;
    }

    private function publicTenderConditions(array $filters): array
    {
        $where = "module='tenders' AND status IN ('published','active','expired') AND deleted_at IS NULL";
        $params = [];

        $type = strtolower(trim((string) ($filters['type'] ?? 'all')));
        if (in_array($type, ['tender', 'notice', 'corrigendum'], true)) {
            $where .= " AND (" . $this->normalizedTenderTypeExpr() . ") = :type";
            $params['type'] = $type;
        }

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $where .= ' AND (LOWER(title) LIKE :q_title OR LOWER(data) LIKE :q_data)';
            $term = '%' . mb_strtolower($q) . '%';
            $params['q_title'] = $term;
            $params['q_data'] = $term;
        }

        if (($region = trim((string) ($filters['region'] ?? ''))) !== '') {
            $where .= " AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.region')) = :region";
            $params['region'] = $region;
        }

        $authorityExpr = "COALESCE(NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.invited_by')),''),'null'), NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.department')),''),'null'), '')";
        if (($authority = trim((string) ($filters['authority'] ?? ''))) !== '') {
            $where .= " AND {$authorityExpr} = :authority";
            $params['authority'] = $authority;
        }

        $date = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data,'$.closing_date')),'null'),'')";
        $timeline = (string) ($filters['timeline'] ?? 'all');
        if ($timeline === 'open') {
            $where .= " AND status IN ('active','published') AND ({$date}='' OR {$date}>=CURDATE())";
        } elseif ($timeline === 'upcoming') {
            $where .= " AND status IN ('active','published') AND {$date}<>'' AND {$date}>=CURDATE()";
        } elseif ($timeline === 'closed') {
            $where .= " AND ({$date}<>'' AND (status='expired' OR {$date}<CURDATE()))";
        }

        return [$where, $params];
    }

    private function hydrate(array $record): array
    {
        $data = json_decode((string) $record['data'], true);
        $hydrated = array_merge($record, is_array($data) ? $data : []);
        if (($hydrated['module'] ?? '') === 'customers') {
            if (empty($hydrated['company']) && !empty($hydrated['profile_company_name'])) {
                $hydrated['company'] = $hydrated['profile_company_name'];
            }
            if (empty($hydrated['state']) && !empty($hydrated['profile_state'])) {
                $hydrated['state'] = $hydrated['profile_state'];
            }
            if (empty($hydrated['annual_turnover_range']) && !empty($hydrated['profile_annual_turnover_range'])) {
                $hydrated['annual_turnover_range'] = $hydrated['profile_annual_turnover_range'];
            }
            $rawType = (string) (($hydrated['company_type'] ?? '') !== '' ? $hydrated['company_type'] : ($hydrated['business_type'] ?? ($hydrated['profile_business_type'] ?? '')));
            $extracted = \App\Config\PartnerOptions::extractCompanyType($rawType, (string) ($hydrated['company_type_other'] ?? ''));
            $hydrated['company_type'] = $extracted['company_type'];
            $hydrated['company_type_other'] = $extracted['company_type_other'];
        }
        return $hydrated;
    }
}
