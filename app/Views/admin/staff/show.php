<?php $photo=$record['photo_filename']?media_url(['folder'=>$record['photo_folder'],'filename'=>$record['photo_filename']]):'';$statusLabel=ucwords(str_replace('_',' ',$record['status'])); ?>
<div class="page-header"><div><span class="staff-eyebrow">Employee Profile</span><h2><?=htmlspecialchars($record['display_name'])?></h2><p><?=htmlspecialchars($record['employee_code'])?> · Updated <?=htmlspecialchars(date('d M Y, g:i A',strtotime($record['updated_at'])))?></p></div><div class="staff-header-actions"><a class="btn" href="<?=htmlspecialchars(url('/admin/staff'))?>">Back</a><a class="btn btn-primary" href="<?=htmlspecialchars(url('/admin/staff/'.$record['id'].'/edit'))?>"><i data-lucide="pencil"></i> Edit Profile</a></div></div>
<div class="staff-profile-hero card"><div class="staff-profile-photo"><?php if($photo):?><img src="<?=htmlspecialchars($photo)?>" alt="<?=htmlspecialchars($record['display_name'])?>"><?php else:?><span><?=htmlspecialchars(strtoupper(substr($record['first_name'],0,1).substr($record['last_name'],0,1)))?></span><?php endif?></div><div class="staff-profile-intro"><span class="staff-status status-<?=htmlspecialchars($record['status'])?>"><?=$statusLabel?></span><h1><?=htmlspecialchars($record['display_name'])?></h1><p class="staff-profile-role"><?=htmlspecialchars($record['designation'])?> <span>·</span> <?=htmlspecialchars($record['department'])?></p><?php if($record['bio']):?><p><?=nl2br(htmlspecialchars($record['bio']))?></p><?php endif?><div class="staff-profile-contact"><a href="mailto:<?=htmlspecialchars($record['email'])?>"><i data-lucide="mail"></i><?=htmlspecialchars($record['email'])?></a><a href="tel:<?=htmlspecialchars($record['mobile'])?>"><i data-lucide="phone"></i><?=htmlspecialchars($record['mobile'])?></a><?php if($record['office_location']):?><span><i data-lucide="map-pin"></i><?=htmlspecialchars($record['office_location'])?></span><?php endif?></div></div><div class="staff-profile-status-form"><form method="post" action="<?=htmlspecialchars(url('/admin/staff/'.$record['id'].'/status'))?>"><?=csrf_field()?><label>Employment status</label><select class="form-control" name="status"><?php foreach(['active','inactive','on_leave','resigned','suspended'] as $value):?><option value="<?=$value?>" <?=$record['status']===$value?'selected':''?>><?=ucwords(str_replace('_',' ',$value))?></option><?php endforeach?></select><button class="btn" type="submit">Update Status</button></form></div></div>
<div class="staff-profile-layout"><main><section class="card staff-detail-card"><div class="staff-section-title"><i data-lucide="briefcase-business"></i><div><h3>Employment & access</h3></div></div><dl class="staff-detail-grid"><?php foreach(['Employee Code'=>$record['employee_code'],'Date of Joining'=>date('d M Y',strtotime($record['date_of_joining'])),'Employment Type'=>ucwords(str_replace('_',' ',$record['employment_type'])),'Designation'=>$record['designation'],'Department'=>$record['department'],'Reporting Manager'=>$record['manager_name']?:'Not assigned','Office Location'=>$record['office_location']?:'Not provided','Office Extension'=>$record['office_extension']?:'Not provided','Admin Portal Login'=>$record['account_status']==='active'?'Enabled':'Disabled','Assigned Roles'=>$assignedRoles?implode(', ',array_column($assignedRoles,'name')):'No role assigned'] as $label=>$value):?><div><dt><?=$label?></dt><dd><?=htmlspecialchars($value)?></dd></div><?php endforeach?></dl></section>
<section class="card staff-detail-card"><div class="staff-section-title"><i data-lucide="address-book"></i><div><h3>Contact details</h3></div></div><dl class="staff-detail-grid"><?php foreach(['Email'=>$record['email'],'Mobile'=>$record['mobile'],'Alternate Mobile'=>$record['alternate_mobile']?:'Not provided','WhatsApp'=>$record['whatsapp_number']?:'Not provided','LinkedIn'=>$record['linkedin_url']?:'Not provided','Website'=>$record['website_url']?:'Not provided','Office Address'=>$record['address']?:'Not provided','Emergency Contact'=>$record['emergency_contact']?:'Not provided'] as $label=>$value):?><div><dt><?=$label?></dt><dd><?=htmlspecialchars($value)?></dd></div><?php endforeach?></dl></section>
<section class="card staff-detail-card"><div class="staff-section-title"><i data-lucide="sparkles"></i><div><h3>Skills & internal notes</h3></div></div><?php if($record['skills']):?><div class="staff-skills"><?php foreach(array_filter(array_map('trim',explode(',',$record['skills']))) as $skill):?><span><?=htmlspecialchars($skill)?></span><?php endforeach?></div><?php else:?><p class="staff-muted">No skills have been added.</p><?php endif?><h4>Internal notes</h4><p><?=nl2br(htmlspecialchars($record['internal_notes']?:'No internal notes.'))?></p></section>
<?php
$hrSnap = is_array($hrSnapshot ?? null) ? $hrSnapshot : ['is_online' => false, 'month_hours' => '00h 00m', 'month_days' => 0, 'upcoming_roster' => [], 'todos' => [], 'leaves' => []];
?>
<section class="card staff-detail-card">
    <div class="staff-section-title">
        <i data-lucide="calendar-check-2"></i>
        <div>
            <h3>Attendance, Roster &amp; To-Do Operations</h3>
            <p>
                Live Status: <strong><?= !empty($hrSnap['is_online']) ? 'Online (Punched In)' : (!empty($record['hr_exempt']) ? 'Exempted' : 'Offline') ?></strong>
                · <?= htmlspecialchars(date('M Y')) ?>: <strong><?= htmlspecialchars((string) ($hrSnap['month_hours'] ?? '00h 00m')) ?></strong> across <strong><?= (int) ($hrSnap['month_days'] ?? 0) ?> days</strong>
            </p>
        </div>
    </div>
    <div class="hr-row-btns" style="margin-bottom:14px">
        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/attendance/timesheets?staff_user_id=' . (int) $record['id'])) ?>">View Timesheet</a>
        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/operations/roster?staff_user_id=' . (int) $record['id'])) ?>">View Roster</a>
        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/operations/todos?scope=all&staff_user_id=' . (int) $record['id'])) ?>">View To-Dos</a>
        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/leave/approvals?status=&staff_user_id=' . (int) $record['id'])) ?>">View Leaves</a>
    </div>
    <div class="hr-two-col">
        <div>
            <h4 style="margin-top:0">Upcoming Roster (<?= count($hrSnap['upcoming_roster'] ?? []) ?>)</h4>
            <?php if (empty($hrSnap['upcoming_roster'])): ?>
                <p class="staff-muted">No upcoming roster assignments.</p>
            <?php else: foreach ($hrSnap['upcoming_roster'] as $rItem): ?>
                <div style="padding:8px 0;border-bottom:1px solid #edf0f5;font-size:12px">
                    <strong><?= htmlspecialchars((string) $rItem['title']) ?></strong>
                    <div class="staff-muted"><?= htmlspecialchars(date('d M Y', strtotime((string) $rItem['roster_date']))) ?> · <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $rItem['status']))) ?></div>
                </div>
            <?php endforeach; endif; ?>
        </div>
        <div>
            <h4 style="margin-top:0">Recent To-Dos (<?= count($hrSnap['todos'] ?? []) ?>)</h4>
            <?php if (empty($hrSnap['todos'])): ?>
                <p class="staff-muted">No tasks recorded yet.</p>
            <?php else: foreach ($hrSnap['todos'] as $tItem): ?>
                <div style="padding:8px 0;border-bottom:1px solid #edf0f5;font-size:12px">
                    <strong><?= htmlspecialchars((string) $tItem['title']) ?></strong>
                    <div class="staff-muted">Due <?= htmlspecialchars(date('d M Y', strtotime((string) $tItem['due_date']))) ?> · <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $tItem['status']))) ?><?= !empty($tItem['closed_early']) ? ' · Closed Early' : '' ?></div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</section></main>
<aside><section class="card staff-card-panel"><div class="staff-section-title"><i data-lucide="scan-qr-code"></i><div><h3>Digital Business Card</h3></div></div><?php if($record['card_id']):?><img class="staff-qr-preview" src="<?=htmlspecialchars(url('/admin/digital-business-cards/'.$record['id'].'/qr?format=svg'))?>" alt="Business card QR code"><span class="staff-status status-<?=$record['card_status']==='enabled'?'active':'inactive'?>"><?=htmlspecialchars(ucfirst($record['card_status']))?></span><code><?=htmlspecialchars($cardUrl)?></code><div class="staff-card-panel-actions"><a class="btn btn-primary" href="<?=htmlspecialchars($cardUrl)?>" target="_blank">Open Card</a><button class="btn" type="button" data-copy="<?=htmlspecialchars($cardUrl,ENT_QUOTES)?>">Copy Link</button><a class="btn" href="<?=htmlspecialchars(url('/admin/digital-business-cards/'.$record['id'].'/qr?download=1'))?>">Download QR</a><a class="btn" href="<?=htmlspecialchars(url('/admin/digital-business-cards/'.$record['id'].'/vcard'))?>">Download vCard</a><a class="btn" href="<?=htmlspecialchars(url('/admin/digital-business-cards/'.$record['id'].'/edit'))?>">Card Settings</a></div><?php endif?></section>
<section class="card staff-detail-card"><div class="staff-section-title"><i data-lucide="chart-no-axes-combined"></i><div><h3>Card analytics</h3></div></div><div class="staff-analytics-grid"><div><strong><?=number_format((int)$record['total_views'])?></strong><span>Total views</span></div><div><strong><?=number_format((int)$record['unique_views'])?></strong><span>Unique views</span></div><div><strong><?=number_format((int)$record['qr_scans'])?></strong><span>QR scans</span></div><div><strong><?=number_format((int)($analytics['save_contact']??0))?></strong><span>Contacts saved</span></div><div><strong><?=number_format((int)($analytics['call']??0))?></strong><span>Calls</span></div><div><strong><?=number_format((int)($analytics['whatsapp']??0))?></strong><span>WhatsApp</span></div></div></section>
<section class="card staff-detail-card"><div class="staff-section-title"><i data-lucide="history"></i><div><h3>Staff activity</h3></div></div><div class="staff-activity-list"><?php if($activities===[]):?><p class="staff-muted">No activity recorded.</p><?php else:foreach($activities as $activity):?><div><span></span><p><strong><?=htmlspecialchars(ucwords(str_replace('_',' ',$activity['action'])))?></strong><?=htmlspecialchars($activity['description'])?><small><?=htmlspecialchars(date('d M Y, g:i A',strtotime($activity['created_at'])))?><?= $activity['actor_name']?' · '.htmlspecialchars($activity['actor_name']):''?></small></p></div><?php endforeach;endif?></div></section></aside></div>
<script>document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{await navigator.clipboard.writeText(b.dataset.copy);const old=b.textContent;b.textContent='Copied';setTimeout(()=>b.textContent=old,1400)}));</script>
