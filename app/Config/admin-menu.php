<?php

return [

    'MAIN' => [
        [
            'title' => 'Dashboard',
            'icon'  => 'layout-dashboard',
            'route' => '/admin/dashboard',
            'enabled' => true,
        ],
        [
            'title' => 'Notifications',
            'icon'  => 'bell-ring',
            'route' => '/admin/notification-center',
            'enabled' => true,
        ],
    ],

    'WEBSITE' => [
        [
            'title' => 'Pages',
            'icon'  => 'file-text',
            'route' => '/admin/pages',
            'enabled' => true,
        ],
        [
            'title' => 'Services',
            'icon'  => 'briefcase-business',
            'route' => '/admin/services',
        ],
        [
            'title' => 'Focus Areas',
            'icon'  => 'target',
            'route' => '/admin/focus-areas',
        ],
        [
            'title' => 'Blog',
            'icon'  => 'newspaper',
            'route' => '/admin/blog',
        ],
        [
            'title' => 'Tenders & Notices',
            'icon'  => 'megaphone',
            'route' => '/admin/tenders',
        ],
        [
            'title' => 'Announcements & Alerts',
            'icon'  => 'radio',
            'route' => '/admin/announcements',
        ],
        [
            'title' => 'Testimonials',
            'icon'  => 'message-square-quote',
            'route' => '/admin/testimonials',
        ],
        [
            'title' => 'FAQs',
            'icon'  => 'circle-help',
            'route' => '/admin/faqs',
        ],
        [
            'title' => 'Team Members',
            'icon'  => 'users',
            'route' => '/admin/team',
        ],
        [
            'title' => 'Partners',
            'icon'  => 'handshake',
            'route' => '/admin/partners',
        ],
        [
            'title' => 'Media Library',
            'icon'  => 'images',
            'route' => '/admin/media',
            'enabled' => true,
        ],
        [
            'title' => 'Menu Manager',
            'icon'  => 'menu-square',
            'route' => '/admin/menu',
        ],
    ],

    'PARTNER PORTAL' => [
        [
            'title' => 'Partners',
            'icon'  => 'users-round',
            'route' => '/admin/customers',
            'children' => [
                ['title' => 'Partner List', 'route' => '/admin/customers'],
                ['title' => 'Companies', 'route' => '/admin/customers?view=companies'],
                ['title' => 'Partner Activity', 'route' => '/admin/customers?view=activity'],
            ],
        ],
        [
            'title' => 'Applications',
            'icon'  => 'clipboard-list',
            'route' => '/admin/applications',
            'children' => [
                ['title' => 'All Applications', 'route' => '/admin/applications'],
                ['title' => 'Pending Review', 'route' => '/admin/applications?status=submitted'],
                ['title' => 'Approved', 'route' => '/admin/applications?status=approved'],
                ['title' => 'Rejected', 'route' => '/admin/applications?status=rejected'],
            ],
        ],
        [
            'title' => 'Documents',
            'icon'  => 'folder-open',
            'route' => '/admin/documents',
        ],
        [
            'title' => 'Subscriptions', 'icon'  => 'badge-indian-rupee', 'route' => '/admin/subscription-plans',
            'children' => [
                ['title' => 'Subscription Plans', 'route' => '/admin/subscription-plans'],
                ['title' => 'Active Subscriptions', 'route' => '/admin/subscription-plans?tab=active'],
                ['title' => 'Requests to Review', 'route' => '/admin/subscription-requests'],
            ],
        ],
        [
            'title' => 'Billing', 'icon' => 'receipt-indian-rupee', 'route' => '/admin/customers?view=billing',
            'children' => [
                ['title' => 'Invoices', 'route' => '/admin/customers?view=invoices'],
                ['title' => 'Payments', 'route' => '/admin/customers?view=payments'],
                ['title' => 'Revenue Dashboard', 'route' => '/admin/dashboard#revenue'],
            ],
        ],
        ['title'=>'Offers','icon'=>'badge-percent','route'=>'/admin/offers'],
    ],

    'UDYAM VENTURES' => [
        [
            'title' => 'People & Staff',
            'icon' => 'contact-round',
            'route' => '/admin/staff',
            'children' => [
                ['title' => 'Staff Directory', 'route' => '/admin/staff'],
                ['title' => 'Add New Staff', 'route' => '/admin/staff/create'],
                ['title' => 'Digital Business Cards', 'route' => '/admin/digital-business-cards'],
            ],
        ],
        [
            'title' => 'Operations & Work',
            'icon' => 'folder-kanban',
            'route' => '/admin/operations',
            'children' => [
                ['title' => 'Work Roster Calendar', 'route' => '/admin/operations/roster'],
                ['title' => 'My To-Do & Daily Work', 'route' => '/admin/operations/todos'],
                ['title' => 'Team Activity & Logs', 'route' => '/admin/operations/activity'],
            ],
        ],
        [
            'title' => 'Time & Attendance',
            'icon' => 'clock-3',
            'route' => '/admin/attendance',
            'children' => [
                ['title' => 'Punch In / Out & My Log', 'route' => '/admin/attendance/my'],
                ['title' => 'Timesheets & Payroll', 'route' => '/admin/attendance/timesheets'],
            ],
        ],
        [
            'title' => 'Leave Management',
            'icon' => 'calendar-off',
            'route' => '/admin/leave',
            'children' => [
                ['title' => 'My Leave & Availability', 'route' => '/admin/leave/my'],
                ['title' => 'Leave Approvals & Calendar', 'route' => '/admin/leave/approvals'],
            ],
        ],
    ],

    'REPORTS' => [
        [
            'title' => 'Reports',
            'icon' => 'chart-no-axes-combined',
            'route' => '/admin/reports',
        ],
    ],

    'ENQUIRIES' => [
        [
            'title' => 'Contact Messages',
            'icon'  => 'mail',
            'route' => '/admin/contact-messages',
        ],
        [
            'title' => 'Newsletter',
            'icon'  => 'mail-plus',
            'route' => '/admin/newsletter',
        ],
    ],

    'SETTINGS' => [
        [
            'title' => 'System Updates',
            'icon'  => 'database-zap',
            'route' => '/admin/system/migrations',
        ],
        [
            'title' => 'General Settings',
            'icon'  => 'globe',
            'route' => '/admin/settings',
        ],
        [
            'title' => 'SEO Manager',
            'icon'  => 'search',
            'route' => '/admin/seo',
        ],
        [
            'title' => 'Users & Roles',
            'icon'  => 'shield-check',
            'route' => '/admin/users',
        ],
        [
            'title' => 'Roles & Permissions',
            'icon' => 'shield-ellipsis',
            'route' => '/admin/roles',
        ],
        [
            'title' => 'My Profile',
            'icon'  => 'user-circle',
            'route' => '/admin/profile',
        ],
        [
            'title' => 'Change Password',
            'icon'  => 'key-round',
            'route' => '/admin/change-password',
        ],
    ],

];
