<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Config\Database;

/**
 * A deliberately narrow, authenticated migration runner for hosting accounts
 * without shell access. It runs only the additive ERP extension; database
 * folders remain blocked from public web access by .htaccess.
 */
final class SystemMigrationController extends AdminController
{
    private const ERP_MIGRATION = BASE_PATH . '/database/migrations/20260807_enterprise_erp_extension.sql';
    private const STAFF_MIGRATION = BASE_PATH . '/database/migrations/20260807_staff_business_cards.sql';
    private const OFFERS_MIGRATION = BASE_PATH . '/database/migrations/20260813_partner_offers.sql';
    private const REPORTING_MIGRATION = BASE_PATH . '/database/migrations/20260902_admin_reporting_documents.sql';
    private const PARTNER_ENHANCEMENTS_MIGRATION = BASE_PATH . '/database/migrations/20261203_partner_management_enhancements.sql';
    private const STAFF_HR_MIGRATION = BASE_PATH . '/database/migrations/20261212_staff_operations_hr.sql';

    public function index(): void
    {
        $this->render('system/migrations', [
            'title' => 'System Updates',
            'erpInstalled' => $this->tableExists('customer_support_tickets')
                && $this->tableExists('admin_notifications')
                && $this->tableExists('subscription_requests')
                && $this->tableExists('tender_deadline_events'),
            'staffInstalled' => $this->columnExists('users', 'employee_code')
                && $this->tableExists('roles')
                && $this->tableExists('digital_business_cards')
                && $this->tableExists('digital_card_events'),
            'offersInstalled'=>$this->tableExists('partner_offers')&&$this->tableExists('customer_offers'),
            'reportingInstalled'=>$this->tableExists('admin_activity_logs')&&$this->columnExists('users','last_login_at')&&$this->columnExists('customer_documents','document_type')&&$this->columnExists('customer_documents','expires_at'),
            'partnerEnhancementsInstalled' => $this->columnExists('customer_profiles', 'organization_registration_year')
                && $this->columnExists('customer_profiles', 'mou_status')
                && $this->columnExists('customer_profiles', 'udyam_rating')
                && $this->columnExists('customer_documents', 'folder_id')
                && $this->tableExists('partner_turnovers')
                && $this->tableExists('partner_turnover_logs')
                && $this->tableExists('partner_mou_logs')
                && $this->tableExists('partner_reviews')
                && $this->tableExists('customer_document_folders'),
            'staffHrInstalled' => $this->tableExists('staff_attendance_sessions')
                && $this->tableExists('staff_attendance_reconciliations')
                && $this->tableExists('staff_attendance_offline_logs')
                && $this->tableExists('admin_notification_user_states')
                && $this->tableExists('staff_roster_entries')
                && $this->tableExists('staff_todos')
                && $this->tableExists('staff_todo_logs')
                && $this->tableExists('staff_leave_requests')
                && $this->columnExists('users', 'hr_exempt'),
        ]);
    }
    public function applyStaffHr(): never
    {
        if (!csrf_validate() || trim((string) ($_POST['confirmation'] ?? '')) !== 'RUN HR MIGRATION') {
            $this->redirectError('/admin/system/migrations', 'Type RUN HR MIGRATION to confirm.');
        }

        try {
            $this->hr->ensureSchema();
            $this->redirectSuccess('/admin/system/migrations', 'Staff Operations, Attendance, Roster, To-Do & Leave schema installed successfully.');
        } catch (\Throwable $exception) {
            error_log('Staff HR migration failed: ' . $exception->getMessage());
            $this->redirectError('/admin/system/migrations', 'Staff HR migration failed. Check the server error log.');
        }
    }
    public function applyPartnerEnhancements(): never
    {
        if (!csrf_validate() || trim((string) ($_POST['confirmation'] ?? '')) !== 'RUN PARTNER MIGRATION') {
            $this->redirectError('/admin/system/migrations', 'Type RUN PARTNER MIGRATION to confirm.');
        }

        try {
            $pdo = Database::connection();
            $sql = (string) file_get_contents(self::PARTNER_ENHANCEMENTS_MIGRATION);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;

            $profileColumns = [
                'organization_registration_year' => 'ALTER TABLE customer_profiles ADD COLUMN organization_registration_year SMALLINT UNSIGNED NULL',
                'mou_status' => "ALTER TABLE customer_profiles ADD COLUMN mou_status VARCHAR(24) NOT NULL DEFAULT 'not_signed'",
                'mou_signed_date' => 'ALTER TABLE customer_profiles ADD COLUMN mou_signed_date DATE NULL',
                'mou_pending_with' => 'ALTER TABLE customer_profiles ADD COLUMN mou_pending_with VARCHAR(40) NULL',
                'mou_pending_reason' => 'ALTER TABLE customer_profiles ADD COLUMN mou_pending_reason TEXT NULL',
                'mou_last_followup_date' => 'ALTER TABLE customer_profiles ADD COLUMN mou_last_followup_date DATE NULL',
                'mou_next_followup_date' => 'ALTER TABLE customer_profiles ADD COLUMN mou_next_followup_date DATE NULL',
                'mou_remarks' => 'ALTER TABLE customer_profiles ADD COLUMN mou_remarks TEXT NULL',
                'mou_document_id' => 'ALTER TABLE customer_profiles ADD COLUMN mou_document_id BIGINT UNSIGNED NULL',
                'udyam_rating' => 'ALTER TABLE customer_profiles ADD COLUMN udyam_rating DECIMAL(3,2) NULL',
            ];
            foreach ($profileColumns as $column => $ddl) {
                if (!$this->columnExists('customer_profiles', $column)) {
                    $pdo->exec($ddl);
                }
            }

            $documentColumns = [
                'folder_id' => 'ALTER TABLE customer_documents ADD COLUMN folder_id BIGINT UNSIGNED NULL',
                'visibility' => "ALTER TABLE customer_documents ADD COLUMN visibility VARCHAR(24) NOT NULL DEFAULT 'shared'",
            ];
            foreach ($documentColumns as $column => $ddl) {
                if (!$this->columnExists('customer_documents', $column)) {
                    $pdo->exec($ddl);
                }
            }

            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (stripos($statement, 'CREATE TABLE') === 0) {
                    $pdo->exec($statement);
                }
            }

            if (!$this->indexExists('customer_profiles', 'idx_customer_profiles_enhancements')) {
                $pdo->exec('ALTER TABLE customer_profiles ADD INDEX idx_customer_profiles_enhancements (organization_registration_year, mou_status, mou_pending_with, udyam_rating)');
            }
            if (!$this->indexExists('customer_documents', 'idx_customer_documents_folder')) {
                $pdo->exec('ALTER TABLE customer_documents ADD INDEX idx_customer_documents_folder (customer_id, folder_id, visibility, deleted_at)');
            }

            $this->redirectSuccess('/admin/system/migrations', 'Partner management enhancements (Turnover, Folders, MOU & Internal Rating) installed successfully.');
        } catch (\Throwable $exception) {
            error_log('Partner enhancement migration failed: ' . $exception->getMessage());
            $this->redirectError('/admin/system/migrations', 'Partner enhancement update failed. Check the server error log.');
        }
    }
    public function applyReporting():never
    {
        if(!csrf_validate()||trim((string)($_POST['confirmation']??''))!=='RUN REPORTING MIGRATION')$this->redirectError('/admin/system/migrations','Type RUN REPORTING MIGRATION to confirm.');
        try{$sql=(string)file_get_contents(self::REPORTING_MIGRATION);$sql=preg_replace('/^\s*--.*$/m','',$sql)??$sql;foreach(array_filter(array_map('trim',explode(';',$sql)))as$statement)Database::connection()->exec($statement);$index=Database::connection()->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='customer_documents' AND index_name='idx_customer_documents_admin_filters'");$index->execute();if((int)$index->fetchColumn()===0)Database::connection()->exec('ALTER TABLE customer_documents ADD INDEX idx_customer_documents_admin_filters(customer_id,status,source,created_at,deleted_at)');$this->redirectSuccess('/admin/system/migrations','Reporting, audit and partner document enhancements installed successfully.');}catch(\Throwable$e){error_log('Reporting migration failed: '.$e->getMessage());$this->redirectError('/admin/system/migrations','Reporting update failed. Check the server log.');}
    }
    public function applyOffers():never
    {
        if(!csrf_validate()||trim((string)($_POST['confirmation']??''))!=='RUN OFFERS MIGRATION')$this->redirectError('/admin/system/migrations','Type RUN OFFERS MIGRATION to confirm.');
        try{$sql=(string)file_get_contents(self::OFFERS_MIGRATION);$sql=preg_replace('/^\s*--.*$/m','',$sql)??$sql;foreach(array_filter(array_map('trim',explode(';',$sql)))as$statement)Database::connection()->exec($statement);$this->redirectSuccess('/admin/system/migrations','Partner Offers installed successfully.');}catch(\Throwable $e){error_log('Offers migration failed: '.$e->getMessage());$this->redirectError('/admin/system/migrations','Offers update failed. Check the server log.');}
    }

    public function applyStaffManagement(): never
    {
        if (!csrf_validate()) {
            $this->redirectError('/admin/system/migrations', 'Your session expired. Please refresh and try again.');
        }
        if (trim((string) ($_POST['confirmation'] ?? '')) !== 'RUN STAFF MIGRATION') {
            $this->redirectError('/admin/system/migrations', 'Type RUN STAFF MIGRATION to confirm the database update.');
        }
        try {
            $sql = (string) file_get_contents(self::STAFF_MIGRATION);
            if ($sql === '') { throw new \RuntimeException('The Staff migration file could not be read.'); }
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) { Database::connection()->exec($statement); }
            $this->redirectSuccess('/admin/system/migrations', 'Staff Management and Digital Business Card tables were installed successfully.');
        } catch (\Throwable $exception) {
            error_log('Staff migration runner failed: ' . $exception->getMessage());
            $this->redirectError('/admin/system/migrations', 'The Staff Management update could not be completed. Check the server error log.');
        }
    }

    public function applyEnterpriseExtension(): never
    {
        if (!csrf_validate()) {
            $this->redirectError('/admin/system/migrations', 'Your session expired. Please refresh and try again.');
        }

        if (trim((string) ($_POST['confirmation'] ?? '')) !== 'RUN ERP MIGRATION') {
            $this->redirectError('/admin/system/migrations', 'Type RUN ERP MIGRATION to confirm the database update.');
        }

        try {
            $sql = (string) file_get_contents(self::ERP_MIGRATION);
            if ($sql === '') {
                throw new \RuntimeException('The ERP migration file could not be read.');
            }

            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                Database::connection()->exec($statement);
            }

            $this->redirectSuccess('/admin/system/migrations', 'Enterprise ERP and tender deadline automation tables were updated successfully.');
        } catch (\Throwable $exception) {
            error_log('ERP migration runner failed: ' . $exception->getMessage());
            $this->redirectError('/admin/system/migrations', 'The update could not be completed. Check database credentials and contact support if it continues.');
        }
    }

    private function tableExists(string $table): bool
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $statement->execute([$table]);
        return (int) $statement->fetchColumn() > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $statement->execute([$table, $column]);
        return (int) $statement->fetchColumn() > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $statement = Database::connection()->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');
        $statement->execute([$table, $index]);
        return (int) $statement->fetchColumn() > 0;
    }
}
