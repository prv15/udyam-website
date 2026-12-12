<?php
declare(strict_types=1);
return [
 'MAIN'=>['label'=>'Main','modules'=>[
  'dashboard'=>['label'=>'Dashboard','route'=>'/admin/dashboard','actions'=>['view'=>'View']],
 ]],
 'WEBSITE'=>['label'=>'Website','modules'=>[
  'pages'=>['label'=>'Pages','route'=>'/admin/pages','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','manage'=>'Manage']],
  'services'=>['label'=>'Services','route'=>'/admin/services','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','export'=>'Export']],
  'focus_areas'=>['label'=>'Focus Areas','route'=>'/admin/focus-areas','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'blog'=>['label'=>'Blog','route'=>'/admin/blog','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'tenders'=>['label'=>'Tenders & Notices','route'=>'/admin/tenders','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','upload'=>'Import','export'=>'Export']],
  'announcements'=>['label'=>'Announcements & Alerts','route'=>'/admin/announcements','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','manage'=>'Ticker Settings']],
  'testimonials'=>['label'=>'Testimonials','route'=>'/admin/testimonials','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'faqs'=>['label'=>'FAQs','route'=>'/admin/faqs','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'team'=>['label'=>'Website Team','route'=>'/admin/team','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'website_partners'=>['label'=>'Website Partners','route'=>'/admin/partners','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
  'media'=>['label'=>'Media Library','route'=>'/admin/media','actions'=>['view'=>'View','upload'=>'Upload','edit'=>'Edit','delete'=>'Delete']],
  'menu'=>['label'=>'Menu Manager','route'=>'/admin/menu','legacy'=>'website','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
 ]],
 'PARTNER PORTAL'=>['label'=>'Partner Portal','modules'=>[
  'customers'=>['label'=>'Partners','route'=>'/admin/customers','legacy'=>'partners','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','export'=>'Export','impersonate'=>'Login as Partner','view_turnover'=>'View Partner Turnover','manage_turnover'=>'Edit Partner Turnover','view_mou'=>'View MOU Status','manage_mou'=>'Update MOU Status','view_mou_reasons'=>'View MOU Pending Reason','manage_mou_reasons'=>'Edit MOU Pending Reason','view_rating'=>'View Udyam Internal Rating','manage_rating'=>'Submit/Edit Udyam Rating','view_rating_history'=>'View Rating History']],
  'applications'=>['label'=>'Applications','route'=>'/admin/applications','legacy'=>'partners','actions'=>['view'=>'View','edit'=>'Edit','approve'=>'Approve','delete'=>'Delete','export'=>'Export']],
  'documents'=>['label'=>'Documents','route'=>'/admin/documents','legacy'=>'partners','actions'=>['view'=>'View','upload'=>'Upload','edit'=>'Edit','delete'=>'Delete','approve'=>'Verify','download'=>'Download','export'=>'Export','view_folders'=>'View Document Folders','create_folder'=>'Create Document Folders','rename_folder'=>'Rename Document Folders','move_documents'=>'Move Documents Between Folders','archive_folder'=>'Archive Document Folders']],
  'notifications'=>['label'=>'Notifications','route'=>'/admin/notification-center','legacy'=>'partners','actions'=>['view'=>'View','manage'=>'Manage']],
  'subscriptions'=>['label'=>'Subscriptions','route'=>'/admin/subscription-plans','legacy'=>'partners','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','approve'=>'Approve Requests','export'=>'Export']],
  'billing'=>['label'=>'Billing & Payments','route'=>'/admin/customers?view=billing','legacy'=>'partners','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','approve'=>'Record Payment','export'=>'Export']],
  'offers'=>['label'=>'Offers','route'=>'/admin/offers','legacy'=>'partners','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Archive','export'=>'Export']],
 ]],
 'UDYAM VENTURES'=>['label'=>'Udyam Ventures · HR & Operations','modules'=>[
  'staff'=>['label'=>'People & Staff Directory','route'=>'/admin/staff','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','export'=>'Export']],
  'cards'=>['label'=>'Digital Business Cards','route'=>'/admin/digital-business-cards','actions'=>['view'=>'View','edit'=>'Edit','manage'=>'Manage']],
  'roster'=>['label'=>'Work Roster & Scheduler','route'=>'/admin/operations/roster','actions'=>['view'=>'View Calendar','create'=>'Assign Work','edit'=>'Edit Roster','delete'=>'Remove Roster','manage'=>'Manage Team Roster']],
  'todos'=>['label'=>'To-Do & Daily Work Tracker','route'=>'/admin/operations/todos','actions'=>['view'=>'View Own To-Dos','view_team'=>'View All Team To-Dos','create'=>'Create / Assign Tasks','edit'=>'Update & Log Tasks','delete'=>'Delete Tasks']],
  'hr_activity'=>['label'=>'Team Activity & Task Logs','route'=>'/admin/operations/activity','actions'=>['view'=>'View Team Logs']],
  'attendance'=>['label'=>'Timesheets & Payroll Reconciliation','route'=>'/admin/attendance/timesheets','actions'=>['view'=>'View Team Timesheets','edit'=>'Adjust Punches','approve'=>'Reconcile & Lock Payroll','export'=>'Export Payroll CSV','manage'=>'Manage All Attendance']],
  'leave'=>['label'=>'Leave Approvals & Team Calendar','route'=>'/admin/leave/approvals','actions'=>['view'=>'View Team Leaves','approve'=>'Approve / Reject Leaves','manage'=>'Manage Leave Policies']],
 ]],
 'REPORTS'=>['label'=>'Reports','modules'=>[
  'reports_partners'=>['label'=>'Partners Report','route'=>'/admin/reports/partners','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_subscriptions'=>['label'=>'Subscriptions Report','route'=>'/admin/reports/subscriptions','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_tenders'=>['label'=>'Tenders Report','route'=>'/admin/reports/tenders','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_notices'=>['label'=>'Notices Report','route'=>'/admin/reports/notices','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_staff'=>['label'=>'Staff Report','route'=>'/admin/reports/staff','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_services'=>['label'=>'Services Report','route'=>'/admin/reports/services','actions'=>['view'=>'Run','export'=>'Export']],
  'reports_offers'=>['label'=>'Offers Report','route'=>'/admin/reports/offers','actions'=>['view'=>'Run','export'=>'Export']],
 ]],
 'ENQUIRIES'=>['label'=>'Enquiries','modules'=>[
  'contact_messages'=>['label'=>'Contact Messages','route'=>'/admin/contact-messages','legacy'=>'enquiries','actions'=>['view'=>'View','edit'=>'Edit','delete'=>'Delete','export'=>'Export']],
  'newsletter'=>['label'=>'Newsletter','route'=>'/admin/newsletter','legacy'=>'enquiries','actions'=>['view'=>'View','edit'=>'Edit','delete'=>'Delete','export'=>'Export']],
 ]],
 'SETTINGS'=>['label'=>'Settings','modules'=>[
  'system_updates'=>['label'=>'System Updates','route'=>'/admin/system/migrations','legacy'=>'administration','actions'=>['view'=>'View','manage'=>'Apply Updates']],
  'settings'=>['label'=>'General Settings','route'=>'/admin/settings','legacy'=>'administration','actions'=>['view'=>'View','edit'=>'Edit']],
  'seo'=>['label'=>'SEO Manager','route'=>'/admin/seo','legacy'=>'administration','actions'=>['view'=>'View','edit'=>'Edit']],
  'users'=>['label'=>'Users & Roles','route'=>'/admin/users','legacy'=>'administration','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete','impersonate'=>'Login as User','export'=>'Export']],
  'roles'=>['label'=>'Roles & Permissions','route'=>'/admin/roles','legacy'=>'administration','actions'=>['view'=>'View','create'=>'Create','edit'=>'Edit','delete'=>'Delete']],
 ]],
];
