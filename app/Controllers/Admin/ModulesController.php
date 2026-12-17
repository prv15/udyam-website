<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Session;
use App\Models\AdminRecord;
use App\Repositories\CustomerPortalRepository;
use Dompdf\Dompdf;
use Dompdf\Options;

final class ModulesController extends AdminController
{
    private array $modules;

    public function __construct(private readonly AdminRecord $records, private readonly Request $request, private readonly CustomerPortalRepository $customerPortal)
    {
        parent::__construct();
        $this->modules = require CONFIG_PATH . '/modules.php';
    }

    public function index(string $module): void
    {
        $definition = $this->definition($module);
        if ($module === 'contact-messages') {
            $this->records->updateStatuses('contact-messages', ['new', 'active'], 'in_progress');
            $this->shared['unreadContactCount'] = 0;
        }
        $page = max(1, $this->request->integer('page', 1));
        $perPage = $this->perPage();
        $search = $this->request->string('search');
        $tenderFilters=['search'=>$search,'region'=>$this->request->string('region'),'invited_by'=>$this->request->string('invited_by'),'sort'=>in_array($this->request->string('sort','latest'),['latest','deadline','expired','ongoing'],true)?$this->request->string('sort','latest'):'latest'];
        $companyType = $module === 'customers' ? $this->request->string('company_type') : '';
        if ($companyType !== '' && !\App\Config\PartnerOptions::isValidCompanyType($companyType)) {
            $companyType = '';
        }
        $partnerFilters = $module === 'customers' ? $this->partnerFilters($search, $companyType) : [];
        $canViewRating = $this->permissions->can($this->shared['user'], 'customers', 'view_rating');
        $canViewMouReasons = $this->permissions->can($this->shared['user'], 'customers', 'view_mou_reasons');
        $canExport = $this->permissions->can($this->shared['user'], $module, 'export');
        $attendanceSettings = $module === 'settings'
            ? (new \App\Services\AttendanceSettingsService(\App\Config\Database::connection()))->get()
            : [];
        $canManageAttendanceSettings = $module === 'settings' && $this->permissions->can($this->shared['user'], 'settings', 'edit');
        $total=$module==='tenders'?$this->records->tendersTotal($tenderFilters):($module==='customers'?$this->records->partnersTotal($partnerFilters):$this->records->total($module,$search));
        $pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);
        $this->render('modules/index', [
            'title' => $definition['title'], 'module' => $module, 'definition' => $definition,
            'records' => $module==='tenders'?$this->records->paginateTenders($page,$perPage,$tenderFilters):($module==='customers'?$this->records->paginatePartners($page,$perPage,$partnerFilters):$this->records->paginate($module,$page,$perPage,$search)),
            'total' => $total, 'page' => $page, 'perPage' => $perPage, 'search' => $search,
            'tenderFilters'=>$tenderFilters,'tenderFilterOptions'=>$module==='tenders'?$this->records->tenderFilterOptions():[],
            'partnerFilters'=>$partnerFilters,'partnerFilterOptions'=>$module==='customers'?$this->records->partnerFilterOptions():[],
            'canViewRating' => $canViewRating,
            'canViewMouReasons' => $canViewMouReasons,
            'canExport' => $canExport,
            'attendanceSettings' => $attendanceSettings,
            'canManageAttendanceSettings' => $canManageAttendanceSettings,
        ]);
    }

    public function exportModule(string $module, string $format): never
    {
        if ($module === 'tenders') {
            $this->exportTenders($format);
        }
        if ($module !== 'customers') {
            $this->abort404();
        }
        $this->requirePermission('customers', 'export');
        $format = strtolower($format);
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            $this->abort404();
        }

        $filters = $this->partnerFilters($this->request->string('search'), $this->request->string('company_type'));
        $rows = $this->records->exportPartners($filters);
        $user = $this->shared['user'];
        $canViewRating = $this->permissions->can($user, 'customers', 'view_rating');
        $canViewRatingHistory = $this->permissions->can($user, 'customers', 'view_rating_history');
        $canViewMouReasons = $this->permissions->can($user, 'customers', 'view_mou_reasons');

        $prevFy = \App\Services\FinancialYearService::previous();
        $currFy = \App\Services\FinancialYearService::current();

        $columns = [
            'company' => 'Company',
            'mou_status_label' => 'MOU Status',
            'mou_pending_with_label' => 'Pending With',
            'partner_name' => 'Contact Person',
            'email' => 'Email',
            'phone' => 'Phone',
            'company_type_label' => 'Company Type',
            'reg_year' => 'Organization Registration Year',
            'prev_fy_turnover' => "Previous FY Turnover ({$prevFy})",
            'curr_fy_turnover' => "Current FY Turnover ({$currFy})",
            'state' => 'State',
            'status' => 'Status',
        ];
        if ($canViewMouReasons) {
            $columns['mou_pending_reason'] = 'MOU Pending Reason';
        }
        if ($canViewRating) {
            $columns['udyam_rating_label'] = 'Overall Udyam Rating';
        }
        if ($canViewRating && $canViewRatingHistory) {
            $columns['rating_reason'] = 'Rating Reason';
        }

        $exportRows = [];
        foreach ($rows as $record) {
            $mouStatus = \App\Config\PartnerOptions::normalizeMouStatus((string) ($record['mou_status'] ?? 'not_signed'));
            $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($record['organization_registration_year'] ?? null);
            $row = [
                'company' => trim((string) ($record['company_name'] ?? $record['company'] ?? '')) ?: 'Company not provided',
                'mou_status_label' => \App\Config\PartnerOptions::mouPillLabel($mouStatus),
                'mou_pending_with_label' => \App\Config\PartnerOptions::mouPendingWithLabel((string) ($record['mou_pending_with'] ?? '')),
                'partner_name' => trim((string) ($record['contact_person'] ?? $record['title'] ?? '')),
                'email' => (string) ($record['user_email'] ?? $record['email'] ?? ''),
                'phone' => (string) ($record['mobile'] ?? $record['phone'] ?? ''),
                'company_type_label' => \App\Config\PartnerOptions::companyTypeLabel((string) ($record['company_type'] ?? ''), (string) ($record['company_type_other'] ?? '')),
                'reg_year' => $regYear !== null ? (string) $regYear : '',
                'prev_fy_turnover' => isset($record['previous_fy_amount']) && $record['previous_fy_amount'] !== null ? \App\Services\FinancialYearService::formatInr($record['previous_fy_amount']) : '',
                'curr_fy_turnover' => isset($record['current_fy_amount']) && $record['current_fy_amount'] !== null ? \App\Services\FinancialYearService::formatInr($record['current_fy_amount']) : '',
                'state' => (string) ($record['state'] ?? ''),
                'status' => ucfirst((string) ($record['user_status'] ?? $record['status'] ?? '')),
            ];
            if ($canViewMouReasons) {
                $row['mou_pending_reason'] = (string) ($record['mou_pending_reason'] ?? '');
            }
            if ($canViewRating) {
                $row['udyam_rating_label'] = isset($record['udyam_rating']) && $record['udyam_rating'] !== null ? number_format((float) $record['udyam_rating'], 1) . ' / 5' : '';
            }
            if ($canViewRating && $canViewRatingHistory) {
                $row['rating_reason'] = (string) ($record['latest_review_reason'] ?? '');
            }
            $exportRows[] = $row;
        }

        (new \App\Services\AuditService(\App\Config\Database::connection()))->log(
            (int) ($user['id'] ?? 0),
            'partners_exported',
            'customers',
            null,
            null,
            ['format' => $format, 'filters' => $filters]
        );

        $exporter = new \App\Services\ExportService();
        $exporter->download(
            $format,
            'Partners Directory',
            $columns,
            $exportRows,
            array_filter([
                'Search' => $filters['search'],
                'Company Type' => $filters['company_type'],
                'MOU Status' => $filters['mou_status'],
                'Pending With' => $filters['pending_with'],
                'Reg. Year' => $filters['reg_year'],
                'Reg. Year From' => $filters['reg_year_from'],
                'Reg. Year To' => $filters['reg_year_to'],
                'State' => $filters['state'],
                'Turnover' => $filters['turnover'],
            ]),
            'udyam-partners-' . date('Y-m-d'),
            trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? '')) ?: 'Administrator'
        );
    }

    private function partnerFilters(string $search, string $companyType): array
    {
        if ($companyType !== '' && !\App\Config\PartnerOptions::isValidCompanyType($companyType)) {
            $companyType = '';
        }
        $mouStatus = $this->request->string('mou_status');
        if ($mouStatus !== '' && !array_key_exists($mouStatus, \App\Config\PartnerOptions::MOU_STATUSES)) {
            $mouStatus = '';
        }
        $pendingWith = $this->request->string('pending_with');
        if ($pendingWith !== '' && !array_key_exists($pendingWith, \App\Config\PartnerOptions::MOU_PENDING_WITH)) {
            $pendingWith = '';
        }
        $canViewRating = $this->permissions->can($this->shared['user'], 'customers', 'view_rating');
        return [
            'search' => $search,
            'state' => $this->request->string('state'),
            'turnover' => $this->request->string('turnover'),
            'company_type' => $companyType,
            'mou_status' => $mouStatus,
            'pending_with' => $pendingWith,
            'reg_year' => $this->request->string('reg_year'),
            'reg_year_from' => $this->request->string('reg_year_from'),
            'reg_year_to' => $this->request->string('reg_year_to'),
            'rating_min' => $canViewRating ? $this->request->string('rating_min') : '',
            'rating_max' => $canViewRating ? $this->request->string('rating_max') : '',
        ];
    }

    public function create(string $module): void
    {
        $definition = $this->definition($module);
        $this->render('modules/form', [
            'title' => 'Create ' . $definition['singular'], 'module' => $module,
            'definition' => $definition, 'record' => [], 'mode' => 'create',
            'statusOptions' => $this->statusOptions($module),
        ]);
    }

    public function importForm(): void
    {
        $module = 'tenders';
        $definition = $this->definition($module);
        $this->render('modules/tender-import', [
            'title' => 'Bulk Import Tenders & Notices', 'module' => $module, 'definition' => $definition,
        ]);
    }

    public function import(): void
    {
        $module = 'tenders';
        $this->definition($module);
        $this->csrf();
        $upload = $this->request->file('import_file');
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            Session::set('import_errors', ['Choose a valid CSV file to import.']);
            $this->redirect('/admin/tenders/import');
        }
        if (($upload['size'] ?? 0) > 5 * 1024 * 1024 || strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv') {
            Session::set('import_errors', ['Only CSV files up to 5 MB can be imported.']);
            $this->redirect('/admin/tenders/import');
        }
        $handle = fopen((string) $upload['tmp_name'], 'rb');
        $header = $handle ? fgetcsv($handle, 0, ',', '"', '\\') : false;
        $normalize = static fn (string $value): string => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $value), '_'));
        $headers = is_array($header) ? array_map(static fn ($value): string => $normalize((string) $value), $header) : [];
        $required = ['state_region', 'invited_by', 'tender_project_details', 'last_date', 'time', 'submission_mode'];
        if ($handle === false || array_diff($required, $headers) !== []) {
            if ($handle !== false) fclose($handle);
            Session::set('import_errors', ['The CSV header must include: State / Region, Invited By, Tender / Project Details, Last Date, Time, Submission Mode.']);
            $this->redirect('/admin/tenders/import');
        }
        $index = array_flip($headers);
        $value = static fn (array $row, string $key): string => isset($index[$key]) ? trim((string) ($row[$index[$key]] ?? '')) : '';
        $created = 0;
        $skipped = [];
        $rowNumber = 1;
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rowNumber++;
            if ($row === [null] || $row === []) continue;
            $title = $value($row, 'tender_project_details');
            if ($title === '') {
                $skipped[] = 'Row ' . $rowNumber . ': Tender / Project Details is required.';
                continue;
            }
            $deadline = $value($row, 'last_date');
            $date = $this->importDate($deadline);
            $type = strtolower($value($row, 'record_type'));
            if (!in_array($type, ['tender', 'notice', 'corrigendum'], true)) $type = 'tender';
            $data = [
                'type' => $type, 'region' => $value($row, 'state_region'), 'invited_by' => $value($row, 'invited_by'),
                'department' => $value($row, 'invited_by'), 'title' => $title, 'deadline_label' => $deadline,
                'closing_date' => $date, 'submission_time' => $value($row, 'time'),
                'submission_mode' => $value($row, 'submission_mode'), 'document_url' => $value($row, 'document_url'),
                'description' => $value($row, 'additional_notes'),
            ];
            $this->records->create([
                'module' => 'tenders', 'title' => $title, 'slug' => null, 'status' => 'published',
                'sort_order' => 0, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_by' => (int) (Session::get('user')['id'] ?? 0), 'updated_by' => (int) (Session::get('user')['id'] ?? 0),
            ]);
            $created++;
        }
        fclose($handle);
        Session::set('success', $created . ' tender/notice record' . ($created === 1 ? '' : 's') . ' imported successfully.');
        if ($skipped !== []) Session::set('import_errors', array_slice($skipped, 0, 10));
        $this->redirect('/admin/tenders');
    }

    public function importTemplate(): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="udyam-tenders-notices-import-template.csv"');
        $output = fopen('php://output', 'wb');
        fputcsv($output, ['Record Type', 'State / Region', 'Invited By', 'Tender / Project Details', 'Last Date', 'Time', 'Submission Mode', 'Document URL', 'Additional Notes']);
        fputcsv($output, ['Tender', 'PAN INDIA', 'Example Ministry / Organisation', 'Brief tender or project details', '31 August 2026', '05:00 PM', 'Online', 'https://example.gov.in/tender', 'Optional internal note']);
        fputcsv($output, ['Notice', 'Odisha', 'Example Directorate', 'Open empanelment / notice details', 'Open Throughout Year', '–', 'Online', '', '']);
        fclose($output);
        exit;
    }

    public function exportTenders(string $format):never
    {
        $this->definition('tenders');
        $format=strtolower($format);
        if(!in_array($format,['excel','pdf'],true))$this->abort404();
        $filters=$this->tenderFilters(true);
        $records=$this->records->exportTenders($filters);
        $stamp=date('Y-m-d-His');

        if($format==='excel'){
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="udyam-tenders-notices-'.$stamp.'.xls"');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo "\xEF\xBB\xBF";
            echo '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>';
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Styles><Style ss:ID="Header"><Font ss:Bold="1"/><Interior ss:Color="#DCE6F1" ss:Pattern="Solid"/><Alignment ss:WrapText="1"/></Style><Style ss:ID="Wrap"><Alignment ss:Vertical="Top" ss:WrapText="1"/></Style></Styles><Worksheet ss:Name="Tenders and Notices"><Table>';
            $headings=['Type','State / Region','Invited By','Tender / Project Details','Last Date','Time','Submission Mode','Status','Document URL','Additional Notes','Created'];
            echo '<Row>';foreach($headings as $heading)echo '<Cell ss:StyleID="Header"><Data ss:Type="String">'.$this->xml($heading).'</Data></Cell>';echo '</Row>';
            foreach($records as $record){echo '<Row>';foreach($this->tenderExportRow($record) as $value)echo '<Cell ss:StyleID="Wrap"><Data ss:Type="String">'.$this->xml($value).'</Data></Cell>';echo '</Row>';}
            echo '</Table></Worksheet></Workbook>';
            exit;
        }

        $options=new Options();$options->set('isRemoteEnabled',false);$options->set('defaultFont','DejaVu Sans');
        $pdf=new Dompdf($options);
        $generatedAt=date('d M Y, h:i A');
        ob_start();require VIEW_PATH.'/admin/modules/tender-export-pdf.php';$html=(string)ob_get_clean();
        $pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();
        $pdf->stream('udyam-tenders-notices-'.$stamp.'.pdf',['Attachment'=>true]);
        exit;
    }

    public function store(string $module): void
    {
        $definition = $this->definition($module);
        $this->csrf();
        [$data, $errors] = $this->validatedData($definition);
        if ($module === 'tenders') $data = $this->normalizeTenderData($data);
        if ($module === 'customers') {
            $data = $this->normalizeCustomerData($data);
            $data['joined_at'] = date('Y-m-d H:i:s');
        }
        if ($errors !== []) {
            Session::set('errors', $errors);
            Session::set('old', $data);
            $this->redirect('/admin/' . $module . '/create');
        }
        $recordId = $this->records->create([
            'module' => $module, 'title' => (string) ($data['title'] ?? reset($data)),
            'slug' => ($data['slug'] ?? null) ?: null, 'status' => $this->validStatus($module),
            'sort_order' => max(0, $this->request->integer('sort_order')),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_by' => (int) Session::get('user')['id'], 'updated_by' => (int) Session::get('user')['id'],
        ]);
        if ($module === 'customers') {
            $this->customerPortal->syncCustomerProfileFromRecord($recordId, $data);
            $this->customerPortal->syncCustomerEnhancementsFromAdminForm($recordId, $data, (int) (Session::get('user')['id'] ?? 0), 'create');
        }
        if (in_array($module, ['applications','documents','notifications'], true)) {
            $this->customerPortal->bridgeLegacyRecord($module,$recordId,$data,$this->validStatus($module));
        }
        $this->redirectSuccess('/admin/' . $module, $definition['singular'] . ' created successfully.');
    }

    public function edit(string $module, int $id): void
    {
        $definition = $this->definition($module);
        $record = $this->records->findForModule($module, $id);
        if ($record === null) {
            $this->abort404();
        }
        if ($module === 'customers') {
            $record = $this->customerPortal->hydrateAdminCustomerRecord($record);
        }
        $this->render('modules/form', [
            'title' => 'Edit ' . $definition['singular'], 'module' => $module,
            'definition' => $definition, 'record' => $record, 'mode' => 'edit',
            'statusOptions' => $this->statusOptions($module),
        ]);
    }

    public function update(string $module, int $id): void
    {
        $definition = $this->definition($module);
        $this->csrf();
        $existingRecord = $this->records->findForModule($module, $id);
        if ($existingRecord === null) {
            $this->abort404();
        }
        [$data, $errors] = $this->validatedData($definition);
        if ($module === 'tenders') $data = $this->normalizeTenderData($data);
        if ($module === 'customers') {
            if (!empty($existingRecord['user_id'])) {
                $data['user_id'] = (int) $existingRecord['user_id'];
            }
            if (!empty($existingRecord['joined_at'])) {
                $data['joined_at'] = (string) $existingRecord['joined_at'];
            }
            $data = $this->normalizeCustomerData($data);
        }
        if ($errors !== []) {
            Session::set('errors', $errors);
            Session::set('old', $data);
            $this->redirect('/admin/' . $module . '/edit/' . $id);
        }
        $this->records->update($id, [
            'title' => (string) ($data['title'] ?? reset($data)), 'slug' => ($data['slug'] ?? null) ?: null,
            'status' => $this->validStatus($module),
            'sort_order' => max(0, $this->request->integer('sort_order')),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_by' => (int) Session::get('user')['id'],
        ]);
        if ($module === 'customers') {
            $this->customerPortal->syncCustomerProfileFromRecord($id, $data);
            $this->customerPortal->syncCustomerEnhancementsFromAdminForm($id, $data, (int) (Session::get('user')['id'] ?? 0), 'update');
        }
        $this->customerPortal->syncLegacyRecord($module,$id,$data,$this->validStatus($module),(int)Session::get('user')['id']);
        $this->redirectSuccess('/admin/' . $module, $definition['singular'] . ' updated successfully.');
    }

    public function destroy(string $module, int $id): void
    {
        $this->definition($module);
        $this->csrf();
        if($module==='customers'){
            $this->customerPortal->deleteCustomerRecords([$id]);
        }elseif ($this->records->findForModule($module, $id) !== null) {
            $this->records->delete($id);
        }
        $this->redirectSuccess('/admin/' . $module, 'Record deleted successfully.');
    }

    public function bulkDelete(string $module): void
    {
        $definition = $this->definition($module);
        $this->csrf();
        $ids = $this->request->input('record_ids', []);
        $selected=is_array($ids)?$ids:[];
        $deleted=$module==='customers'
            ?$this->customerPortal->deleteCustomerRecords($selected)
            :$this->records->deleteManyForModule($module,$selected);
        if ($deleted === 0) {
            $this->redirectSuccess('/admin/' . $module, 'No records were selected.');
        }
        $this->redirectSuccess('/admin/' . $module, $deleted . ' ' . strtolower($definition['singular']) . ($deleted === 1 ? ' was' : 's were') . ' deleted.');
    }

    private function definition(string $module): array
    {
        if (!isset($this->modules[$module])) {
            $this->abort404();
        }
        return $this->modules[$module];
    }

    private function validatedData(array $definition): array
    {
        $data = [];
        $errors = [];
        foreach ($definition['fields'] as $name => $field) {
            $value = $this->request->string($name);
            $data[$name] = $value;
            if (($field['required'] ?? false) && $value === '') {
                $errors[$name][] = $field['label'] . ' is required.';
            }
            if (($field['type'] ?? '') === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$name][] = 'Please enter a valid email address.';
            }
            if (isset($field['maxlength']) && mb_strlen($value) > $field['maxlength']) {
                $errors[$name][] = $field['label'] . ' is too long.';
            }
            if (isset($field['options']) && $value !== '' && !array_key_exists($value, $field['options'])) {
                $errors[$name][] = $field['label'] . ' contains an invalid value.';
            }
            if ($name === 'organization_registration_year' && $value !== '') {
                $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($value);
                if ($regYear === null) {
                    $errors[$name][] = 'Enter a valid 4-digit registration year between 1800 and ' . date('Y') . ' (cannot be a future year).';
                }
            }
            if ($name === 'previous_fy_turnover' && $value !== '') {
                if (\App\Services\FinancialYearService::parseAmount($value) === null) {
                    $errors[$name][] = 'Enter a valid non-negative turnover amount in INR.';
                }
            }
        }
        return [$data, $errors];
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            http_response_code(419);
            exit('Your session expired. Please refresh the page and try again.');
        }
    }

    private function validStatus(string $module): string
    {
        $options = $this->statusOptions($module);
        $status = $this->request->string('status', (string) array_key_first($options));
        if ($module === 'tenders' && $status === 'custom') {
            $custom = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $this->request->string('custom_status')), '-'));
            return $custom !== '' ? substr($custom, 0, 60) : 'active';
        }
        return array_key_exists($status, $options) ? $status : (string) array_key_first($options);
    }

    private function statusOptions(string $module): array
    {
        return match ($module) {
            'applications' => [
                'submitted' => 'Submitted', 'under_review' => 'Under Review',
                'information_requested' => 'Information Requested', 'approved' => 'Approved',
                'in_progress' => 'In Progress', 'completed' => 'Completed',
                'rejected' => 'Rejected', 'closed' => 'Closed',
            ],
            'documents' => [
                'pending' => 'Pending Verification', 'verified' => 'Verified',
                'rejected' => 'Rejected', 'expired' => 'Expired',
            ],
            'notifications' => [
                'draft' => 'Draft', 'scheduled' => 'Scheduled', 'sent' => 'Sent', 'failed' => 'Failed',
            ],
            'contact-messages' => [
                'new' => 'New', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'spam' => 'Spam',
            ],
            'newsletter' => [
                'active' => 'Subscribed', 'unsubscribed' => 'Unsubscribed', 'bounced' => 'Bounced',
            ],
            'tenders' => ['active' => 'Active', 'expired' => 'Expired', 'cancelled' => 'Cancelled'],
            'services', 'focus-areas', 'blog', 'testimonials', 'faqs', 'team', 'partners', 'menu', 'seo' => [
                'draft' => 'Draft', 'published' => 'Published', 'inactive' => 'Inactive',
            ],
            default => ['active' => 'Active', 'inactive' => 'Inactive'],
        };
    }

    private function perPage(): int
    {
        $value=$this->request->integer('per_page',10);
        return in_array($value,[10,50,100],true)?$value:10;
    }

    private function tenderFilters(bool $allByDefault=false):array
    {
        $allowed=['all','latest','deadline','expired','ongoing'];
        $default=$allByDefault?'all':'latest';$sort=$this->request->string('sort',$default);
        return ['search'=>$this->request->string('search'),'region'=>$this->request->string('region'),'invited_by'=>$this->request->string('invited_by'),'sort'=>in_array($sort,$allowed,true)?$sort:$default];
    }

    private function tenderExportRow(array $record):array
    {
        return [ucfirst((string)($record['type']??'tender')),(string)($record['region']??''),(string)($record['invited_by']??$record['department']??''),(string)($record['title']??''),(string)($record['deadline_label']??$record['closing_date']??''),(string)($record['submission_time']??''),(string)($record['submission_mode']??''),ucwords(str_replace(['-','_'],' ',(string)($record['status']??''))),(string)($record['document_url']??''),(string)($record['description']??''),(string)($record['created_at']??'')];
    }

    private function xml(string $value):string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',$value)??'',ENT_XML1|ENT_QUOTES,'UTF-8');
    }

    private function importDate(string $value): string
    {
        if ($value === '' || stripos($value, 'open throughout') !== false) return '';
        $timestamp = strtotime($value);
        return $timestamp === false ? '' : date('Y-m-d', $timestamp);
    }

    private function normalizeTenderData(array $data): array
    {
        $data['department'] = $data['invited_by'] ?? '';
        if (($data['closing_date'] ?? '') === '' && ($data['deadline_label'] ?? '') !== '') {
            $data['closing_date'] = $data['deadline_label'];
        }
        if (($data['deadline_label'] ?? '') === '' && ($data['closing_date'] ?? '') !== '') {
            $data['deadline_label'] = $data['closing_date'];
        }
        return $data;
    }

    private function normalizeCustomerData(array $data): array
    {
        $companyType = \App\Config\PartnerOptions::normalizeCompanyType((string) ($data['company_type'] ?? ''));
        $data['company_type'] = $companyType;
        $data['company_type_other'] = $companyType === 'other'
            ? mb_substr($this->request->string('company_type_other'), 0, 80)
            : '';
        $regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($data['organization_registration_year'] ?? null);
        $data['organization_registration_year'] = $regYear !== null ? (string) $regYear : '';

        $amount = \App\Services\FinancialYearService::parseAmount($data['previous_fy_turnover'] ?? null);
        if ($amount !== null) {
            $data['previous_fy_turnover'] = number_format($amount, 2, '.', '');
            $data['previous_fy'] = \App\Services\FinancialYearService::previous();
            $data['annual_turnover_range'] = \App\Services\FinancialYearService::bucketForAmount($amount);
        } else {
            $data['previous_fy_turnover'] = '';
            $data['previous_fy'] = \App\Services\FinancialYearService::previous();
        }
        return $data;
    }
}
