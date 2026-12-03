<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class AdminRecord extends Model
{
    protected string $table = 'admin_records';
    private ?bool $hasCustomerProfiles = null;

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

    public function paginateCustomers(int $page, int $perPage, string $search = '', string $companyType = ''): array
    {
        $withProfiles = $this->hasCustomerProfilesTable();
        [$where, $params] = $this->customerConditions($search, $companyType, $withProfiles);
        $offset = ($page - 1) * $perPage;
        $select = $withProfiles
            ? 'ar.*, cp.company_name AS profile_company_name, cp.business_type AS profile_business_type'
            : 'ar.*';
        $join = $withProfiles
            ? ' LEFT JOIN customer_profiles cp ON cp.customer_record_id = ar.id'
            : '';
        $sql = "SELECT {$select} FROM admin_records ar{$join} WHERE {$where} ORDER BY ar.sort_order ASC, ar.created_at DESC LIMIT :limit OFFSET :offset";
        $statement = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map([$this, 'hydrate'], $statement->fetchAll());
    }

    public function customersTotal(string $search = '', string $companyType = ''): int
    {
        $withProfiles = $this->hasCustomerProfilesTable();
        [$where, $params] = $this->customerConditions($search, $companyType, $withProfiles);
        $join = $withProfiles
            ? ' LEFT JOIN customer_profiles cp ON cp.customer_record_id = ar.id'
            : '';
        $statement = $this->db->prepare("SELECT COUNT(*) FROM admin_records ar{$join} WHERE {$where}");
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    private function customerConditions(string $search, string $companyType, bool $withProfiles): array
    {
        $where = "ar.module = 'customers' AND ar.deleted_at IS NULL";
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $term = '%' . $search . '%';
            $where .= " AND (ar.title LIKE :title_search OR ar.data LIKE :data_search OR REPLACE(ar.data, '_', ' ') LIKE :data_space_search";
            $params['title_search'] = $term;
            $params['data_search'] = $term;
            $params['data_space_search'] = $term;
            if ($withProfiles) {
                $where .= " OR cp.company_name LIKE :profile_company OR cp.business_type LIKE :profile_business OR REPLACE(cp.business_type, '_', ' ') LIKE :profile_business_space";
                $params['profile_company'] = $term;
                $params['profile_business'] = $term;
                $params['profile_business_space'] = $term;
            }
            $where .= ')';
        }
        $companyType = trim($companyType);
        if ($companyType !== '' && \App\Config\PartnerOptions::isValidCompanyType($companyType)) {
            $effectiveType = $withProfiles
                ? "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ar.data, '$.company_type')), ''), cp.business_type, '')"
                : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ar.data, '$.company_type')), '')";
            $normalizedExpr = "LOWER(REPLACE(REPLACE(TRIM({$effectiveType}), ' ', '_'), '-', '_'))";
            if ($companyType === 'other') {
                $where .= " AND TRIM({$effectiveType}) <> '' AND (LOWER(TRIM({$effectiveType})) = 'other' OR LOWER(TRIM({$effectiveType})) LIKE 'other:%' OR {$normalizedExpr} NOT IN ('government','ngo','semi_government','trust','private'))";
            } else {
                $where .= " AND {$normalizedExpr} = :company_type";
                $params['company_type'] = $companyType;
            }
        }

        return [$where, $params];
    }

    private function hasCustomerProfilesTable(): bool
    {
        if ($this->hasCustomerProfiles !== null) {
            return $this->hasCustomerProfiles;
        }
        $statement = $this->db->query("SHOW TABLES LIKE 'customer_profiles'");
        $this->hasCustomerProfiles = (bool) $statement->fetchColumn();
        return $this->hasCustomerProfiles;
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
        if ($module === 'customers' && $this->hasCustomerProfilesTable()) {
            $statement = $this->db->prepare(
                'SELECT ar.*, cp.company_name AS profile_company_name, cp.business_type AS profile_business_type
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

    private function hydrate(array $record): array
    {
        $data = json_decode((string) $record['data'], true);
        $hydrated = array_merge($record, is_array($data) ? $data : []);
        if (($hydrated['module'] ?? '') === 'customers') {
            if (empty($hydrated['company']) && !empty($hydrated['profile_company_name'])) {
                $hydrated['company'] = $hydrated['profile_company_name'];
            }
            $extracted = \App\Config\PartnerOptions::extractCompanyType(
                (string) (($hydrated['company_type'] ?? '') !== '' ? $hydrated['company_type'] : ($hydrated['profile_business_type'] ?? '')),
                (string) ($hydrated['company_type_other'] ?? '')
            );
            $hydrated['company_type'] = $extracted['company_type'];
            $hydrated['company_type_other'] = $extracted['company_type_other'];
        }
        return $hydrated;
    }
}
