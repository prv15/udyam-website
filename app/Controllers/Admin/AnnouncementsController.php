<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Services\AnnouncementTickerService;
use App\Services\AuditService;

final class AnnouncementsController extends AdminController
{
    public function __construct(
        private readonly AnnouncementTickerService $ticker,
        private readonly AuditService $audit,
        private readonly Request $request
    ) {
        parent::__construct();
    }

    public function index(): void
    {
        $user = $this->shared['user'];
        $this->render('announcements/index', [
            'title' => 'Announcements & Alerts',
            'announcements' => $this->ticker->allForAdmin(),
            'tickerSettings' => $this->ticker->settings(),
            'previewPayload' => $this->ticker->publicTickerPayload(),
            'todayDate' => AnnouncementTickerService::todayDate(),
            'gradientThemes' => AnnouncementTickerService::GRADIENT_THEMES,
            'canCreate' => $this->permissions->can($user, 'announcements', 'create'),
            'canEdit' => $this->permissions->can($user, 'announcements', 'edit'),
            'canDelete' => $this->permissions->can($user, 'announcements', 'delete'),
            'canManageSettings' => $this->permissions->can($user, 'announcements', 'manage'),
        ]);
    }

    public function create(): void
    {
        $this->requirePermission('announcements', 'create');
        $this->render('announcements/form', [
            'title' => 'Create Announcement / Alert',
            'record' => [],
            'mode' => 'create',
            'types' => AnnouncementTickerService::ALERT_TYPES,
        ]);
    }

    public function store(): never
    {
        $this->csrf();
        $this->requirePermission('announcements', 'create');

        try {
            $id = $this->ticker->createAnnouncement($this->announcementInput(), (int) $this->shared['user']['id']);
        } catch (\InvalidArgumentException $e) {
            $this->redirectError('/admin/announcements/create', $e->getMessage());
        }

        $this->audit->log((int) $this->shared['user']['id'], 'announcement_created', 'announcements', 'announcement', $id);
        $this->redirectSuccess('/admin/announcements', 'Announcement added to the website ticker.');
    }

    public function edit(int $id): void
    {
        $this->requirePermission('announcements', 'edit');
        $record = $this->ticker->findForAdmin($id);
        if ($record === null) {
            $this->abort404();
        }

        $this->render('announcements/form', [
            'title' => 'Edit Announcement / Alert',
            'record' => $record,
            'mode' => 'edit',
            'types' => AnnouncementTickerService::ALERT_TYPES,
        ]);
    }

    public function update(int $id): never
    {
        $this->csrf();
        $this->requirePermission('announcements', 'edit');
        if ($this->ticker->findForAdmin($id) === null) {
            $this->abort404();
        }

        try {
            $this->ticker->updateAnnouncement($id, $this->announcementInput(), (int) $this->shared['user']['id']);
        } catch (\InvalidArgumentException $e) {
            $this->redirectError('/admin/announcements/edit/' . $id, $e->getMessage());
        }

        $this->audit->log((int) $this->shared['user']['id'], 'announcement_updated', 'announcements', 'announcement', $id);
        $this->redirectSuccess('/admin/announcements', 'Announcement updated.');
    }

    public function status(int $id): never
    {
        $this->csrf();
        $this->requirePermission('announcements', 'edit');
        $next = $this->ticker->toggleStatus($id, (int) $this->shared['user']['id']);
        if ($next === null) {
            $this->abort404();
        }

        $this->audit->log((int) $this->shared['user']['id'], 'announcement_status_changed', 'announcements', 'announcement', $id, ['status' => $next]);
        $this->redirectSuccess('/admin/announcements', 'Announcement marked ' . $next . '.');
    }

    public function destroy(int $id): never
    {
        $this->csrf();
        $this->requirePermission('announcements', 'delete');
        if ($this->ticker->findForAdmin($id) === null) {
            $this->abort404();
        }

        $this->ticker->deleteAnnouncement($id, (int) $this->shared['user']['id']);
        $this->audit->log((int) $this->shared['user']['id'], 'announcement_deleted', 'announcements', 'announcement', $id);
        $this->redirectSuccess('/admin/announcements', 'Announcement removed.');
    }

    public function saveSettings(): never
    {
        $this->csrf();
        $this->requirePermission('announcements', 'manage');

        $this->ticker->saveSettings([
            'is_enabled' => $this->request->boolean('is_enabled'),
            'badge_text' => $this->request->string('badge_text'),
            'calling_number' => $this->request->string('calling_number'),
            'call_prefix' => $this->request->string('call_prefix'),
            'call_suffix' => $this->request->string('call_suffix'),
            'scroll_speed' => $this->request->integer('scroll_speed', 28),
            'pause_on_hover' => $this->request->boolean('pause_on_hover'),
            'show_without_alerts' => $this->request->boolean('show_without_alerts'),
            'gradient_theme' => $this->request->string('gradient_theme', 'royal_purple'),
        ], (int) $this->shared['user']['id']);

        $this->audit->log((int) $this->shared['user']['id'], 'announcement_settings_updated', 'announcements', 'announcement_settings', null);
        $this->redirectSuccess('/admin/announcements', 'Ticker settings and calling number saved.');
    }

    private function announcementInput(): array
    {
        return [
            'title' => $this->request->string('title'),
            'alert_type' => $this->request->string('alert_type', 'announcement'),
            'badge_label' => $this->request->string('badge_label'),
            'visible_from' => $this->request->string('visible_from'),
            'visible_till' => $this->request->string('visible_till'),
            'link_url' => $this->request->string('link_url'),
            'link_label' => $this->request->string('link_label'),
            'open_new_tab' => $this->request->boolean('open_new_tab'),
            'sort_order' => $this->request->integer('sort_order', 0),
            'status' => $this->request->string('status', 'active'),
        ];
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            http_response_code(419);
            exit('Your session expired. Please refresh and try again.');
        }
    }
}
