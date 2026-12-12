<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\DashboardService;

class DashboardController extends AdminController
{
    public function __construct(private readonly DashboardService $dashboard)
    {
        parent::__construct();
    }

    public function index(): void
    {
        $user = $this->shared['user'];
        $canViewTeamTodos = $this->permissions->can($user, 'todos', 'view');
        $canViewHrActivity = $this->permissions->can($user, 'hr_activity', 'view');
        $canViewTimesheets = $this->permissions->can($user, 'attendance', 'view');
        $canViewRoster = $this->permissions->can($user, 'roster', 'view');
        $canViewLeave = $this->permissions->can($user, 'leave', 'view');

        $this->render(
            'dashboard/index',
            [
                'title' => 'Dashboard',
                'stats' => $this->dashboard->summary(),
                'business' => $this->dashboard->businessInsights(),
                'revenueTrend' => $this->dashboard->revenueTrend(),
                'subscriptionMix' => $this->dashboard->subscriptionMix(),
                'applicationPipeline' => $this->dashboard->applicationPipeline(),
                'latestCustomers' => $this->dashboard->latestCustomers(),
                'distribution' => $this->dashboard->moduleDistribution(),
                'activities' => $this->dashboard->recentActivity(),
                'systemStatus' => $this->dashboard->systemStatus(),
                'erp' => $this->dashboard->erpOverview(),
                'commandCenter' => $this->dashboard->commandCenterOverview(
                    $user,
                    $canViewTeamTodos,
                    $canViewHrActivity,
                    $canViewTimesheets,
                    $canViewRoster,
                    $canViewLeave
                ),
                'dashPerms' => [
                    'todos' => $canViewTeamTodos,
                    'hr_activity' => $canViewHrActivity,
                    'attendance' => $canViewTimesheets,
                    'roster' => $canViewRoster,
                    'leave' => $canViewLeave,
                    'announcements' => $this->permissions->can($user, 'announcements', 'view'),
                ],
            ]
        );
    }
}
