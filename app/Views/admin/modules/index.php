<?php
$totalPages = max(1, (int) ceil($total / $perPage));
$tenderFilters = $tenderFilters ?? ['search' => $search, 'region' => '', 'invited_by' => '', 'sort' => 'latest'];
$tenderFilterOptions = $tenderFilterOptions ?? ['regions' => [], 'organisations' => []];
$partnerFilters = $partnerFilters ?? [
    'search' => $search, 'state' => '', 'turnover' => '', 'company_type' => '',
    'mou_status' => '', 'pending_with' => '', 'reg_year' => '', 'reg_year_from' => '', 'reg_year_to' => '',
    'rating_min' => '', 'rating_max' => '',
];
$partnerFilterOptions = $partnerFilterOptions ?? ['states' => [], 'turnovers' => [], 'reg_years' => []];
$canViewRating = (bool) ($canViewRating ?? false);
$canViewMouReasons = (bool) ($canViewMouReasons ?? false);
$canExport = (bool) ($canExport ?? true);
$prevFyLabel = \App\Services\FinancialYearService::previous();
$pageQuery = static function (int $targetPage) use ($module, $search, $perPage, $tenderFilters, $partnerFilters): string {
    $params = $module === 'tenders'
        ? array_merge($tenderFilters, ['page' => $targetPage, 'per_page' => $perPage])
        : ($module === 'customers' ? array_merge($partnerFilters, ['page' => $targetPage, 'per_page' => $perPage]) : ['page' => $targetPage, 'per_page' => $perPage, 'search' => $search]);
    return '?' . http_build_query($params);
};
$turnoverLabel = static fn (string $value): string => (string) ($partnerFilterOptions['turnovers'][$value] ?? 'Not provided');
$partnerFilterActive = $module === 'customers' && (
    $search !== '' || ($partnerFilters['state'] ?? '') !== '' || ($partnerFilters['turnover'] ?? '') !== ''
    || ($partnerFilters['company_type'] ?? '') !== '' || ($partnerFilters['mou_status'] ?? '') !== ''
    || ($partnerFilters['pending_with'] ?? '') !== '' || ($partnerFilters['reg_year'] ?? '') !== ''
    || ($partnerFilters['reg_year_from'] ?? '') !== '' || ($partnerFilters['reg_year_to'] ?? '') !== ''
    || ($partnerFilters['rating_min'] ?? '') !== ''
);
?>
<section class="module-management-page">
<div class="page-header">
    <div>
        <h2><?= htmlspecialchars($definition['title']) ?></h2>
        <p><?= $module==='customers'?'Search, segment and manage every partner relationship.':'Manage '.htmlspecialchars(strtolower($definition['title'])).'.' ?></p>
    </div>
    <div class="page-actions tender-page-actions">
        <?php if ($module === 'tenders'): $exportQuery=http_build_query(['search'=>$tenderFilters['search'],'region'=>$tenderFilters['region'],'invited_by'=>$tenderFilters['invited_by'],'sort'=>'all']); ?><a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/tenders/export/excel').'?'.$exportQuery) ?>"><i data-lucide="sheet"></i> Export Excel</a><a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/tenders/export/pdf').'?'.$exportQuery) ?>"><i data-lucide="file-text"></i> Export PDF</a><a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/tenders/import')) ?>"><i data-lucide="upload"></i> Bulk import CSV</a><?php endif; ?>
        <?php if ($module === 'customers' && $canExport): $partnerExportQuery = http_build_query($partnerFilters); ?><a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/customers/export/xlsx') . '?' . $partnerExportQuery) ?>"><i data-lucide="sheet"></i> Export Excel</a><a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/customers/export/pdf') . '?' . $partnerExportQuery) ?>"><i data-lucide="file-text"></i> Export PDF</a><?php endif; ?>
        <a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/' . $module . '/create')) ?>">
            <i data-lucide="plus"></i> Add <?= htmlspecialchars($definition['singular']) ?>
        </a>
    </div>
</div>

<div class="card<?= $module === 'tenders' ? ' tender-module-card' : '' ?>">
    <form id="module-filters" method="get" action="<?= htmlspecialchars(url('/admin/' . $module)) ?>" class="filters-bar module-live-search-form<?= $module === 'customers' ? ' partner-filter-bar' : '' ?>" data-live-search-form>
        <div class="module-search-field"><i data-lucide="search"></i><input class="form-control" type="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="<?= $module === 'customers' ? 'Search partners by name, company, type, email or phone…' : 'Search this section…' ?>" autocomplete="off" data-live-search></div>
        <span class="module-live-result" data-live-result aria-live="polite">Live search</span>
        <?php if($module==='tenders'): ?><span class="admin-tender-filter-label"><i data-lucide="sliders-horizontal"></i> Filters</span><select class="admin-tender-filter" name="region" aria-label="Filter by state" onchange="this.form.submit()"><option value="">All states</option><?php foreach($tenderFilterOptions['regions'] as $region): ?><option value="<?=htmlspecialchars($region)?>" <?= $tenderFilters['region']===$region?'selected':'' ?>><?=htmlspecialchars($region)?></option><?php endforeach;?></select><select class="admin-tender-filter" name="invited_by" aria-label="Filter by organisation" onchange="this.form.submit()"><option value="">All organisations</option><?php foreach($tenderFilterOptions['organisations'] as $organisation): ?><option value="<?=htmlspecialchars($organisation)?>" <?= $tenderFilters['invited_by']===$organisation?'selected':'' ?>><?=htmlspecialchars($organisation)?></option><?php endforeach;?></select><select class="admin-tender-filter" name="sort" aria-label="Sort or filter records" onchange="this.form.submit()"><option value="latest" <?= $tenderFilters['sort']==='latest'?'selected':'' ?>>Latest Date First</option><option value="deadline" <?= $tenderFilters['sort']==='deadline'?'selected':'' ?>>All Dated Tenders</option><option value="expired" <?= $tenderFilters['sort']==='expired'?'selected':'' ?>>Expired</option><option value="ongoing" <?= $tenderFilters['sort']==='ongoing'?'selected':'' ?>>Ongoing</option></select><?php endif; ?>
        <?php if($module==='customers'): ?>
            <span class="admin-tender-filter-label"><i data-lucide="sliders-horizontal"></i> Filters</span>
            <select class="admin-tender-filter" name="company_type" aria-label="Filter partners by company type" onchange="this.form.submit()">
                <option value="">All company types</option>
                <?php foreach(\App\Config\PartnerOptions::companyTypes() as $value=>$label):?>
                    <option value="<?=htmlspecialchars($value)?>" <?= ($partnerFilters['company_type']??'')===$value?'selected':''?>><?=htmlspecialchars($label)?></option>
                <?php endforeach;?>
            </select>
            <select class="admin-tender-filter" name="mou_status" aria-label="Filter partners by MOU status" onchange="this.form.submit()">
                <option value="">All MOU statuses</option>
                <?php foreach(\App\Config\PartnerOptions::MOU_STATUSES as $mKey => $mLabel): ?>
                    <option value="<?= htmlspecialchars($mKey) ?>" <?= ($partnerFilters['mou_status'] ?? '') === $mKey ? 'selected' : '' ?>><?= htmlspecialchars($mLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="admin-tender-filter" name="pending_with" aria-label="Filter by MOU pending party" onchange="this.form.submit()">
                <option value="">Pending with (Any)</option>
                <?php foreach(\App\Config\PartnerOptions::MOU_PENDING_WITH as $pwKey => $pwLabel): ?>
                    <option value="<?= htmlspecialchars($pwKey) ?>" <?= ($partnerFilters['pending_with'] ?? '') === $pwKey ? 'selected' : '' ?>><?= htmlspecialchars($pwLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="admin-tender-filter" name="state" aria-label="Filter partners by state" onchange="this.form.submit()">
                <option value="">All states</option>
                <?php foreach($partnerFilterOptions['states'] as $state):?>
                    <option value="<?=htmlspecialchars((string)$state)?>" <?= $partnerFilters['state']===$state?'selected':''?>><?=htmlspecialchars((string)$state)?></option>
                <?php endforeach;?>
            </select>
            <select class="admin-tender-filter" name="turnover" aria-label="Filter partners by annual turnover" onchange="this.form.submit()">
                <option value="">All turnover ranges</option>
                <?php foreach($partnerFilterOptions['turnovers'] as $value=>$label):?>
                    <option value="<?=htmlspecialchars($value)?>" <?= $partnerFilters['turnover']===$value?'selected':''?>><?=htmlspecialchars($label)?></option>
                <?php endforeach;?>
            </select>
            <input class="admin-tender-filter partner-year-input" type="number" name="reg_year" min="1800" max="<?= (int) date('Y') ?>" value="<?= htmlspecialchars((string) ($partnerFilters['reg_year'] ?? '')) ?>" placeholder="Reg. Year" aria-label="Exact registration year" title="Specific registration year" onchange="this.form.submit()">
            <input class="admin-tender-filter partner-year-input" type="number" name="reg_year_from" min="1800" max="<?= (int) date('Y') ?>" value="<?= htmlspecialchars((string) ($partnerFilters['reg_year_from'] ?? '')) ?>" placeholder="From Yr" aria-label="Registration year from" title="Registration year from">
            <input class="admin-tender-filter partner-year-input" type="number" name="reg_year_to" min="1800" max="<?= (int) date('Y') ?>" value="<?= htmlspecialchars((string) ($partnerFilters['reg_year_to'] ?? '')) ?>" placeholder="To Yr" aria-label="Registration year to" title="Registration year to">
            <?php if ($canViewRating): ?>
                <select class="admin-tender-filter" name="rating_min" aria-label="Minimum internal rating" onchange="this.form.submit()">
                    <option value="">All ratings</option>
                    <?php for ($r = 5; $r >= 1; $r--): ?>
                        <option value="<?= $r ?>" <?= ($partnerFilters['rating_min'] ?? '') === (string) $r ? 'selected' : '' ?>><?= $r ?>★ &amp; above</option>
                    <?php endfor; ?>
                </select>
            <?php endif; ?>
            <button type="submit" class="btn btn-sm partner-apply-filter">Apply</button>
            <?php if($partnerFilterActive):?><a class="partner-filter-reset" href="<?=htmlspecialchars(url('/admin/customers'))?>">Clear</a><?php endif;?>
        <?php endif; ?>
        <label class="table-page-size">Show <select name="per_page" onchange="this.form.submit()"><option value="10" <?= $perPage===10?'selected':'' ?>>10</option><option value="50" <?= $perPage===50?'selected':'' ?>>50</option><option value="100" <?= $perPage===100?'selected':'' ?>>100</option></select></label>
    </form>
    <form id="bulk-delete-form" method="post" action="<?= htmlspecialchars(url('/admin/' . $module . '/bulk-delete')) ?>" onsubmit="return confirm('Delete the selected records? This can be restored only from the database.')">
        <?= csrf_field() ?>
    </form>
    <div class="module-bulk-toolbar" data-bulk-toolbar hidden><span><i data-lucide="check-square"></i><b data-bulk-count>0</b> selected</span><button class="module-bulk-delete" type="submit" form="bulk-delete-form" disabled><i data-lucide="trash-2"></i> Delete selected</button></div>
    <div class="table-responsive">
        <?php if ($module === 'tenders'): ?>
        <table class="table tender-admin-table">
            <thead><tr><th class="module-select-column"><input type="checkbox" aria-label="Select all records" data-bulk-all></th><th>State / Region</th><th>Invited By</th><th>Tender / Project Details</th><th>Last Date</th><th>Time</th><th>Mode</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody><?php if ($records === []): ?><tr><td colspan="9">No records found.</td></tr><?php else: foreach ($records as $record): ?>
                <tr data-live-row><td class="module-select-column"><input form="bulk-delete-form" name="record_ids[]" value="<?= (int) $record['id'] ?>" type="checkbox" aria-label="Select <?= htmlspecialchars((string) $record['title']) ?>" data-bulk-item></td><td><span class="tender-region"><i data-lucide="map-pin"></i><?= htmlspecialchars((string) ($record['region'] ?? '—')) ?></span></td><td><span class="tender-inviter"><?= htmlspecialchars((string) ($record['invited_by'] ?? $record['department'] ?? '—')) ?></span></td><td><div class="tender-project"><strong><?= htmlspecialchars((string) $record['title']) ?></strong><span class="tender-type tender-type-<?= htmlspecialchars((string) ($record['type'] ?? 'tender')) ?>"><?= htmlspecialchars(ucfirst((string) ($record['type'] ?? 'tender'))) ?></span></div></td><td><span class="tender-deadline"><i data-lucide="calendar-days"></i><?= htmlspecialchars((string) ($record['deadline_label'] ?? $record['closing_date'] ?? '—')) ?></span></td><td><?= htmlspecialchars((string) ($record['submission_time'] ?? '—')) ?></td><td><span class="tender-mode"><?= htmlspecialchars((string) ($record['submission_mode'] ?? '—')) ?></span></td><td><span class="badge tender-status"><?= htmlspecialchars(ucfirst((string) $record['status'])) ?></span></td><td><div class="tender-actions"><a class="tender-action tender-action-edit" href="<?= htmlspecialchars(url('/admin/tenders/edit/' . $record['id'])) ?>" aria-label="Edit tender or notice" title="Edit"><i data-lucide="pencil"></i></a><form method="post" action="<?= htmlspecialchars(url('/admin/tenders/delete/' . $record['id'])) ?>" onsubmit="return confirm('Delete this record?')"><?= csrf_field() ?><button class="tender-action tender-action-delete" type="submit" aria-label="Delete tender or notice" title="Delete"><i data-lucide="trash-2"></i></button></form></div></td>
                </tr>
            <?php endforeach; endif; ?></tbody>
            <tbody><tr class="module-live-empty" data-live-empty hidden><td colspan="9">No matching records in this section.</td></tr></tbody>
        </table>
        <?php elseif ($module === 'customers'): ?>
        <table class="table partner-admin-table">
            <thead><tr><th class="module-select-column"><input type="checkbox" aria-label="Select all partners" data-bulk-all></th><th>Company</th><th>MOU Status</th><th>User contact</th><th>Company type</th><th>Registration Year</th><th>Annual turnover</th><th>State</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody><?php if($records===[]):?><tr><td colspan="10">No partners match these filters.</td></tr><?php else:foreach($records as $record):
                $company=trim((string)($record['company_name']??$record['company']??''))?:'Company not provided';
                $contact=trim((string)($record['contact_person']??$record['title']??''))?:'—';
                $initials=strtoupper(substr(preg_replace('/[^A-Za-z0-9]/','',$company)?:'P',0,2));
                $companyTypeLabel=\App\Config\PartnerOptions::companyTypeLabel((string)($record['company_type']??''),(string)($record['company_type_other']??''));
                $mouStatus=\App\Config\PartnerOptions::normalizeMouStatus((string)($record['mou_status']??'not_signed'));
                $mouPill=\App\Config\PartnerOptions::mouPillLabel($mouStatus);
                $mouPendingWith=\App\Config\PartnerOptions::mouPendingWithLabel((string)($record['mou_pending_with']??''));
                $regYear=\App\Config\PartnerOptions::normalizeRegistrationYear($record['organization_registration_year']??null);
                $prevTurnoverAmount=isset($record['previous_fy_amount'])&&$record['previous_fy_amount']!==null?(float)$record['previous_fy_amount']:null;
                $turnoverDisplay=$prevTurnoverAmount!==null?\App\Services\FinancialYearService::formatInr($prevTurnoverAmount):$turnoverLabel((string)($record['annual_turnover_range']??''));
                $partnerCode='PTN-'.str_pad((string)(int)$record['id'],4,'0',STR_PAD_LEFT);
                $locationDisplay=trim((string)($record['city']??'').', '.(string)($record['state']??''),', ')?: 'Not provided';
                $subName=trim((string)($record['active_plan_name']??''));
                $subStatus=trim((string)($record['active_subscription_status']??''));
                $quickPayload=[
                    'id'=>(int)$record['id'],
                    'code'=>$partnerCode,
                    'initials'=>$initials,
                    'company'=>$company,
                    'contact'=>$contact,
                    'status'=>ucfirst((string)($record['user_status']??$record['status']??'Active')),
                    'companyType'=>$companyTypeLabel?:'Partner',
                    'phone'=>(string)($record['mobile']??$record['phone']??'Not provided'),
                    'email'=>(string)($record['user_email']??$record['email']??'Not provided'),
                    'location'=>$locationDisplay,
                    'regYear'=>$regYear!==null?(string)$regYear:'Not recorded',
                    'mouStatus'=>$mouStatus,
                    'mouLabel'=>$mouPill,
                    'mouPendingWith'=>$mouPendingWith,
                    'mouSignedDate'=>!empty($record['mou_signed_date'])?date('d M Y',strtotime((string)$record['mou_signed_date'])):'',
                    'planName'=>$subName?:'No active subscription',
                    'planStatus'=>$subStatus?ucfirst($subStatus):'None',
                    'turnover'=>$prevTurnoverAmount!==null?\App\Services\FinancialYearService::formatInr($prevTurnoverAmount):'—',
                    'turnoverCaption'=>'FY '.$prevFyLabel.' Turnover',
                    'docsCount'=>(int)($record['documents_count']??0),
                    'rating'=>$canViewRating&&isset($record['udyam_rating'])&&$record['udyam_rating']!==null?number_format((float)$record['udyam_rating'],1):'',
                    'workspaceUrl'=>url('/admin/customers/workspace/'.$record['id']),
                ];
            ?>
            <tr data-live-row><td class="module-select-column"><input form="bulk-delete-form" name="record_ids[]" value="<?=(int)$record['id']?>" type="checkbox" aria-label="Select <?=htmlspecialchars($company)?>" data-bulk-item></td>
            <td>
                <button type="button" class="partner-company-cell partner-quickview-trigger" data-partner-quickview="<?= htmlspecialchars(json_encode($quickPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                    <span class="partner-company-avatar"><?=htmlspecialchars($initials)?></span>
                    <span><strong><?=htmlspecialchars($company)?></strong><small><?= htmlspecialchars($partnerCode) ?><?= $regYear !== null ? ' · Est. ' . (int) $regYear : '' ?></small></span>
                    <i data-lucide="chevron-right"></i>
                </button>
            </td>
            <td>
                <span class="mou-pill mou-<?= htmlspecialchars($mouStatus) ?>"><?= htmlspecialchars($mouPill) ?></span>
                <?php if ($mouStatus === 'pending' && $mouPendingWith !== ''): ?>
                    <small style="display:block;margin-top:3px;color:#9a3412;font-size:9.5px;">With: <?= htmlspecialchars($mouPendingWith) ?></small>
                <?php endif; ?>
            </td>
            <td><div class="partner-contact-cell"><strong><?=htmlspecialchars($contact)?></strong><a href="mailto:<?=htmlspecialchars((string)($record['user_email']??$record['email']??''))?>"><?=htmlspecialchars((string)($record['user_email']??$record['email']??'—'))?></a><small><?=htmlspecialchars((string)($record['mobile']??$record['phone']??'—'))?></small></div></td>
            <td><?php if($companyTypeLabel!==''):?><span class="badge"><?=htmlspecialchars($companyTypeLabel)?></span><?php else:?>—<?php endif;?></td>
            <td><span class="partner-reg-year"><?= $regYear !== null ? (int) $regYear : '—' ?></span></td>
            <td><span class="partner-turnover" title="FY <?= htmlspecialchars($prevFyLabel) ?>"><?=htmlspecialchars($turnoverDisplay)?></span><?php if($prevTurnoverAmount!==null):?><small style="display:block;margin-top:3px;color:#64748b;font-size:9.5px;">FY <?= htmlspecialchars($prevFyLabel) ?></small><?php endif;?></td>
            <td><span class="partner-state"><i data-lucide="map-pin"></i><?=htmlspecialchars((string)($record['state']??'Not provided'))?></span></td>
            <td><span class="badge"><?=htmlspecialchars(ucfirst((string)($record['user_status']??$record['status'])))?></span></td>
            <td><div class="tender-actions"><a class="tender-action tender-action-edit" href="<?=htmlspecialchars(url('/admin/customers/workspace/'.$record['id']))?>" title="Open workspace"><i data-lucide="layout-dashboard"></i></a><?php if(($user['user_type']??'')==='admin'&&!empty($record['customer_user_id'])&&($record['user_status']??'')==='active'):?><form method="post" action="<?=htmlspecialchars(url('/admin/subscriptions/impersonate/'.$record['customer_user_id']))?>"><?=csrf_field()?><button class="tender-action partner-login-action" type="submit" title="Login as partner" aria-label="Login as partner"><i data-lucide="log-in"></i></button></form><?php endif;?><a class="tender-action" href="<?=htmlspecialchars(url('/admin/customers/edit/'.$record['id']))?>" title="Edit"><i data-lucide="pencil"></i></a><form method="post" action="<?=htmlspecialchars(url('/admin/customers/delete/'.$record['id']))?>" onsubmit="return confirm('Delete this partner?')"><?=csrf_field()?><button class="tender-action tender-action-delete" type="submit" title="Delete"><i data-lucide="trash-2"></i></button></form></div></td></tr>
            <?php endforeach;endif;?></tbody><tbody><tr class="module-live-empty" data-live-empty hidden><td colspan="10">No matching partners on this page.</td></tr></tbody>
        </table>

        <div class="partner-quickview-popover" id="partner-quickview-popover" hidden role="dialog" aria-label="Partner quick summary">
            <div class="pqv-header">
                <div class="pqv-avatar" data-pqv="initials">PA</div>
                <div class="pqv-title-wrap">
                    <h3 data-pqv="company">Partner Name</h3>
                    <span class="pqv-code" data-pqv="code">PTN-0001</span>
                    <div class="pqv-badges">
                        <span class="pqv-status-pill" data-pqv="status">Active</span>
                        <span class="pqv-type-pill" data-pqv="companyType">Private</span>
                    </div>
                </div>
                <button type="button" class="pqv-close" data-pqv-close aria-label="Close">&times;</button>
            </div>
            <ul class="pqv-details">
                <li><i data-lucide="phone"></i><span data-pqv="phone">—</span></li>
                <li><i data-lucide="mail"></i><span data-pqv="email">—</span></li>
                <li><i data-lucide="map-pin"></i><span data-pqv="location">—</span></li>
                <li><i data-lucide="calendar"></i><span>Registered Year: <strong data-pqv="regYear">—</strong></span></li>
            </ul>
            <div class="pqv-divider"></div>
            <div class="pqv-mou-section">
                <div class="pqv-section-label">MOU &amp; Subscription</div>
                <div class="pqv-mou-row">
                    <span class="mou-pill" data-pqv="mouPill">MOU Not Signed</span>
                    <small data-pqv="mouNote"></small>
                </div>
                <div class="pqv-sub-row">
                    <i data-lucide="badge-indian-rupee"></i>
                    <span data-pqv="planSummary">No active subscription</span>
                </div>
                <div class="pqv-rating-row" data-pqv-rating-wrap hidden>
                    <i data-lucide="star"></i>
                    <span>Udyam Rating: <strong data-pqv="ratingValue"></strong></span>
                </div>
            </div>
            <div class="pqv-metrics">
                <div class="pqv-tile">
                    <i data-lucide="indian-rupee"></i>
                    <strong data-pqv="turnover">—</strong>
                    <span data-pqv="turnoverCaption">Previous FY Turnover</span>
                </div>
                <div class="pqv-tile">
                    <i data-lucide="folder-open"></i>
                    <strong data-pqv="docsCount">0</strong>
                    <span>Documents</span>
                </div>
            </div>
            <a class="pqv-profile-btn" href="#" data-pqv="profileLink"><i data-lucide="external-link"></i> View Full Profile</a>
        </div>
        <?php else: ?>
        <table class="table">
            <thead><tr><th class="module-select-column"><input type="checkbox" aria-label="Select all records" data-bulk-all></th><th>Title</th><th>Status</th><th>Order</th><th>Updated</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if ($records === []): ?>
                <tr><td colspan="6">No records found.</td></tr>
            <?php else: foreach ($records as $record): ?>
                <tr data-live-row><td class="module-select-column"><input form="bulk-delete-form" name="record_ids[]" value="<?= (int) $record['id'] ?>" type="checkbox" aria-label="Select <?= htmlspecialchars((string) $record['title']) ?>" data-bulk-item></td>
                    <td>
                        <?php if ($module === 'customers'): ?>
                            <a class="module-partner-link" href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'])) ?>">
                                <?= htmlspecialchars((string) $record['title']) ?><i data-lucide="arrow-up-right"></i>
                            </a>
                        <?php else: ?>
                            <?= htmlspecialchars((string) $record['title']) ?>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge"><?= htmlspecialchars(ucfirst((string) $record['status'])) ?></span></td>
                    <td><?= (int) $record['sort_order'] ?></td>
                    <td><?= htmlspecialchars((string) $record['updated_at']) ?></td>
                    <td>
                        <?php if ($module === 'customers'): ?><a class="btn btn-sm btn-primary" href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'])) ?>">Open workspace</a><?php endif; ?>
                        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/' . $module . '/edit/' . $record['id'])) ?>">Edit</a>
                        <form method="post" action="<?= htmlspecialchars(url('/admin/' . $module . '/delete/' . $record['id'])) ?>" class="d-inline" onsubmit="return confirm('Delete this record?')">
                            <?= csrf_field() ?><button class="btn btn-sm btn-danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
            <tbody><tr class="module-live-empty" data-live-empty hidden><td colspan="6">No matching records in this section.</td></tr></tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination erp-pagination" aria-label="Table pages">
            <span class="erp-pagination-summary">Showing <?= min($total, (($page - 1) * $perPage) + 1) ?>–<?= min($total, $page * $perPage) ?> of <?= $total ?></span>
            <div class="erp-pagination-pages">
            <a class="erp-pagination-arrow <?= $page <= 1 ? 'is-disabled' : '' ?>" <?= $page <= 1 ? 'aria-disabled="true"' : 'href="' . htmlspecialchars($pageQuery($page-1)) . '"' ?> aria-label="Previous page">‹</a>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a class="<?= $i === $page ? 'active' : '' ?>" href="<?=htmlspecialchars($pageQuery($i))?>"><?= $i ?></a>
            <?php endfor; ?>
            <a class="erp-pagination-arrow <?= $page >= $totalPages ? 'is-disabled' : '' ?>" <?= $page >= $totalPages ? 'aria-disabled="true"' : 'href="' . htmlspecialchars($pageQuery($page+1)) . '"' ?> aria-label="Next page">›</a>
            </div>
        </nav>
    <?php endif; ?>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{const search=document.querySelector('[data-live-search]'),rows=[...document.querySelectorAll('[data-live-row]')],empty=document.querySelector('[data-live-empty]'),result=document.querySelector('[data-live-result]');const filter=()=>{const query=(search?.value||'').trim().toLowerCase();let visible=0;rows.forEach(row=>{const match=!query||row.textContent.toLowerCase().includes(query);row.hidden=!match;if(match)visible++;});if(empty)empty.hidden=visible!==0;if(result)result.textContent=query?`${visible} match${visible===1?'':'es'}`:'Live search';};search?.addEventListener('input',filter);filter();const items=[...document.querySelectorAll('[data-bulk-item]')],all=document.querySelector('[data-bulk-all]'),toolbar=document.querySelector('[data-bulk-toolbar]'),count=document.querySelector('[data-bulk-count]'),button=document.querySelector('.module-bulk-delete');const refresh=()=>{const selected=items.filter(item=>item.checked).length;if(toolbar)toolbar.hidden=selected===0;if(count)count.textContent=selected;if(button)button.disabled=selected===0;if(all)all.checked=items.length>0&&selected===items.length;};all?.addEventListener('change',()=>{items.forEach(item=>item.checked=all.checked);refresh();});items.forEach(item=>item.addEventListener('change',refresh));refresh();
const popover=document.getElementById('partner-quickview-popover');
if(popover){
  const closePopover=()=>{popover.hidden=true;};
  document.querySelector('[data-pqv-close]')?.addEventListener('click',closePopover);
  document.addEventListener('keydown',(e)=>{if(e.key==='Escape')closePopover();});
  document.addEventListener('click',(e)=>{if(!popover.hidden&&!popover.contains(e.target)&&!e.target.closest('.partner-quickview-trigger'))closePopover();});
  document.querySelectorAll('.partner-quickview-trigger').forEach(btn=>{
    btn.addEventListener('click',(e)=>{
      e.preventDefault();
      e.stopPropagation();
      const d=JSON.parse(btn.getAttribute('data-partner-quickview')||'{}');
      popover.querySelector('[data-pqv="initials"]').textContent=d.initials||'PA';
      popover.querySelector('[data-pqv="company"]').textContent=d.company||'Partner';
      popover.querySelector('[data-pqv="code"]').textContent=d.code||'';
      popover.querySelector('[data-pqv="status"]').textContent=d.status||'Active';
      popover.querySelector('[data-pqv="companyType"]').textContent=d.companyType||'Partner';
      popover.querySelector('[data-pqv="phone"]').textContent=d.phone||'—';
      popover.querySelector('[data-pqv="email"]').textContent=d.email||'—';
      popover.querySelector('[data-pqv="location"]').textContent=d.location||'—';
      popover.querySelector('[data-pqv="regYear"]').textContent=d.regYear||'Not recorded';
      const mouPill=popover.querySelector('[data-pqv="mouPill"]');
      mouPill.className='mou-pill mou-'+(d.mouStatus||'not_signed');
      mouPill.textContent=d.mouLabel||'MOU Not Signed';
      const mouNote=popover.querySelector('[data-pqv="mouNote"]');
      mouNote.textContent=d.mouStatus==='pending'&&d.mouPendingWith?('Pending with '+d.mouPendingWith):(d.mouStatus==='signed'&&d.mouSignedDate?('Signed '+d.mouSignedDate):'');
      popover.querySelector('[data-pqv="planSummary"]').textContent=d.planName+(d.planStatus&&d.planStatus!=='None'?' · '+d.planStatus:'');
      const rWrap=popover.querySelector('[data-pqv-rating-wrap]');
      if(d.rating){rWrap.hidden=false;popover.querySelector('[data-pqv="ratingValue"]').textContent=d.rating+' / 5 ★';}else{rWrap.hidden=true;}
      popover.querySelector('[data-pqv="turnover"]').textContent=d.turnover||'—';
      popover.querySelector('[data-pqv="turnoverCaption"]').textContent=d.turnoverCaption||'Turnover';
      popover.querySelector('[data-pqv="docsCount"]').textContent=String(d.docsCount??0);
      popover.querySelector('[data-pqv="profileLink"]').href=d.workspaceUrl||'#';
      popover.hidden=false;
      const rect=btn.getBoundingClientRect();
      const popW=popover.offsetWidth||316;
      const popH=popover.offsetHeight||420;
      const vw=window.innerWidth;
      const vh=window.innerHeight;
      if(vw<640){
        popover.style.left='50%';popover.style.top='50%';popover.style.transform='translate(-50%,-50%)';
      }else{
        popover.style.transform='none';
        let left=rect.left+window.scrollX;
        if(rect.left+popW>vw-18){left=Math.max(14,vw-popW-18)+window.scrollX;}
        let top=rect.bottom+window.scrollY+8;
        if(rect.bottom+popH+18>vh){top=Math.max(window.scrollY+14,rect.top+window.scrollY-popH-8);}
        popover.style.left=left+'px';popover.style.top=top+'px';
      }
    });
  });
}
});</script>
</section>
