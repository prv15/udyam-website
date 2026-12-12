<div class="page-header"><div><span class="page-eyebrow">Secure maintenance</span><h2>System Updates</h2><p>Apply the additive Enterprise ERP database update without exposing migration files to the web.</p></div></div>

<section class="form-card" style="max-width:760px">
    <div class="card-heading"><div><span>Enterprise ERP extension</span><h3><?= $erpInstalled ? 'Update installed' : 'Database update required' ?></h3></div><i data-lucide="database-zap"></i></div>
    <?php if ($erpInstalled): ?>
        <div class="alert alert-success">Notifications, tender deadline automation, subscription requests and customer support tables are ready.</div>
    <?php else: ?>
        <p>This creates only the new additive ERP tables. It does not delete, replace or alter existing customer data.</p>
        <form method="post" action="<?= htmlspecialchars(url('/admin/system/migrations/enterprise-erp')) ?>" class="admin-form" style="margin-top:20px">
            <?= csrf_field() ?>
            <label>Type <strong>RUN ERP MIGRATION</strong> to confirm
                <input name="confirmation" autocomplete="off" required placeholder="RUN ERP MIGRATION">
            </label>
            <button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Apply Enterprise ERP Update</button>
        </form>
    <?php endif; ?>
</section>
<section class="form-card" style="max-width:760px;margin-top:20px"><div class="card-heading"><div><span>Partner Portal</span><h3><?=($offersInstalled??false)?'Offers module installed':'Offers database update required'?></h3></div><i data-lucide="badge-percent"></i></div><?php if($offersInstalled??false):?><div class="alert alert-success">Coupons, offers and partner entitlements are ready.</div><?php else:?><p>Adds offer and coupon tables without changing existing partner or payment data.</p><form method="post" action="<?=htmlspecialchars(url('/admin/system/migrations/offers'))?>" class="admin-form" style="margin-top:20px"><?=csrf_field()?><label>Type <strong>RUN OFFERS MIGRATION</strong> to confirm<input name="confirmation" required autocomplete="off" placeholder="RUN OFFERS MIGRATION"></label><button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Install Partner Offers</button></form><?php endif;?></section>

<section class="form-card" style="max-width:760px;margin-top:20px">
    <div class="card-heading"><div><span>Udyam Ventures</span><h3><?= $staffInstalled ? 'Staff module installed' : 'Staff database update required' ?></h3></div><i data-lucide="contact-round"></i></div>
    <?php if ($staffInstalled): ?>
        <div class="alert alert-success">Users-backed staff profiles, roles, Digital Business Cards, QR metadata and privacy-conscious analytics are ready.</div>
    <?php else: ?>
        <p>This extends the shared users table with staff fields and adds role permissions and business cards. Existing admins and partners are preserved.</p>
        <form method="post" action="<?= htmlspecialchars(url('/admin/system/migrations/staff-management')) ?>" class="admin-form" style="margin-top:20px">
            <?= csrf_field() ?>
            <label>Type <strong>RUN STAFF MIGRATION</strong> to confirm
                <input name="confirmation" autocomplete="off" required placeholder="RUN STAFF MIGRATION">
            </label>
            <button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Install Staff Management</button>
        </form>
    <?php endif; ?>
</section>
<section class="form-card" style="max-width:760px;margin-top:20px"><div class="card-heading"><div><span>Admin reporting &amp; documents</span><h3><?=($reportingInstalled??false)?'Reporting update installed':'Reporting database update required'?></h3></div><i data-lucide="chart-no-axes-combined"></i></div><?php if($reportingInstalled??false):?><div class="alert alert-success">Report audit logs, system-user last login and shared partner document metadata are ready.</div><?php else:?><p>Adds only compatible metadata, indexes and an administrative audit ledger. Existing partner documents and accounts remain unchanged.</p><form method="post" action="<?=htmlspecialchars(url('/admin/system/migrations/reporting'))?>" class="admin-form" style="margin-top:20px"><?=csrf_field()?><label>Type <strong>RUN REPORTING MIGRATION</strong> to confirm<input name="confirmation" required autocomplete="off" placeholder="RUN REPORTING MIGRATION"></label><button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Install Reporting &amp; Documents Update</button></form><?php endif;?></section>
<section class="form-card" style="max-width:760px;margin-top:20px"><div class="card-heading"><div><span>Partner Management</span><h3><?= ($partnerEnhancementsInstalled ?? false) ? 'Partner Management enhancements installed' : 'Partner Management database update required' ?></h3></div><i data-lucide="building-2"></i></div><?php if ($partnerEnhancementsInstalled ?? false): ?><div class="alert alert-success">Historical FY turnover tables, organization registration year, document folders, MOU tracking logs and internal review tables are ready.</div><?php else: ?><p>Adds historical FY turnover tracking, organization registration year, document folders/visibility, MOU status &amp; history logs and internal ratings without modifying existing partner records.</p><form method="post" action="<?= htmlspecialchars(url('/admin/system/migrations/partner-enhancements')) ?>" class="admin-form" style="margin-top:20px"><?= csrf_field() ?><label>Type <strong>RUN PARTNER MIGRATION</strong> to confirm<input name="confirmation" required autocomplete="off" placeholder="RUN PARTNER MIGRATION"></label><button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Install Partner Management Update</button></form><?php endif; ?></section>
<section class="form-card" style="max-width:760px;margin-top:20px"><div class="card-heading"><div><span>HR &amp; Operations</span><h3><?= ($staffHrInstalled ?? false) ? 'Staff Operations, Attendance, Roster &amp; Leave installed' : 'HR &amp; Operations database update required' ?></h3></div><i data-lucide="clock-3"></i></div><?php if ($staffHrInstalled ?? false): ?><div class="alert alert-success">Punch-In/Out attendance sessions, payroll reconciliations, work roster calendar, to-do logs and leave approval tables are ready.</div><?php else: ?><p>Creates additive tables for daily punch-in/out tracking, monthly payroll timesheets, work roster scheduling, daily to-do logs and leave requests.</p><form method="post" action="<?= htmlspecialchars(url('/admin/system/migrations/staff-hr')) ?>" class="admin-form" style="margin-top:20px"><?= csrf_field() ?><label>Type <strong>RUN HR MIGRATION</strong> to confirm<input name="confirmation" required autocomplete="off" placeholder="RUN HR MIGRATION"></label><button class="btn btn-primary" type="submit"><i data-lucide="play"></i> Install HR &amp; Operations Update</button></form><?php endif; ?></section>
