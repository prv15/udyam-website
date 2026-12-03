<?php
$errors = \App\Core\Session::get('errors', []);
$old = \App\Core\Session::get('old', []);
\App\Core\Session::forget('errors');
\App\Core\Session::forget('old');
$values = array_merge($record, $old);
if ($module === 'tenders') {
    $values['invited_by'] = $values['invited_by'] ?? ($values['department'] ?? '');
    $values['deadline_label'] = $values['deadline_label'] ?? ($values['closing_date'] ?? '');
}
if ($module === 'customers') {
    $extractedCompanyType = \App\Config\PartnerOptions::extractCompanyType(
        (string) ($values['company_type'] ?? ''),
        (string) ($values['company_type_other'] ?? '')
    );
    $values['company_type'] = $extractedCompanyType['company_type'];
    $values['company_type_other'] = $extractedCompanyType['company_type_other'];
    if (($values['previous_fy_turnover'] ?? '') !== '' && is_numeric(str_replace(',', '', (string) $values['previous_fy_turnover']))) {
        $values['previous_fy_turnover'] = \App\Services\FinancialYearService::formatInr($values['previous_fy_turnover'], false);
    }
}
$isEdit = $mode === 'edit';
$action = $isEdit ? '/admin/' . $module . '/update/' . $record['id'] : '/admin/' . $module . '/store';
?>
<div class="page-header">
    <div><h2><?= htmlspecialchars($title) ?></h2><p>Fields marked with * are required.</p></div>
    <a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/' . $module)) ?>">Back</a>
</div>
<form method="post" action="<?= htmlspecialchars(url($action)) ?>">
    <?= csrf_field() ?>
    <div class="card"><div class="card-body">
        <?php foreach ($definition['fields'] as $name => $field): ?>
            <div class="form-group">
                <label for="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($field['label']) ?><?= ($field['required'] ?? false) ? ' *' : '' ?></label>
                <?php if ($field['type'] === 'textarea'): ?>
                    <textarea class="form-control" id="<?= htmlspecialchars($name) ?>" name="<?= htmlspecialchars($name) ?>" rows="6"><?= htmlspecialchars((string) ($values[$name] ?? '')) ?></textarea>
                <?php elseif ($field['type'] === 'select'): ?>
                    <select class="form-control" id="<?= htmlspecialchars($name) ?>" name="<?= htmlspecialchars($name) ?>" <?= ($module === 'customers' && $name === 'company_type') ? 'required data-company-type-select' : '' ?>>
                        <?php if ($module === 'customers' && $name === 'company_type'): ?>
                            <option value="">Select company type</option>
                        <?php endif; ?>
                        <?php foreach ($field['options'] as $value => $label): ?>
                            <option value="<?= htmlspecialchars($value) ?>" <?= ($values[$name] ?? '') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <?php if ($module === 'customers' && $name === 'previous_fy_turnover'): ?>
                        <div class="input-group" style="display:flex;align-items:center;gap:0;">
                            <span style="display:inline-flex;align-items:center;padding:0 12px;height:42px;background:#f8fafc;border:1px solid #cbd5e1;border-right:0;border-radius:8px 0 0 8px;font-weight:600;color:#334155;">₹</span>
                            <input class="form-control" style="border-radius:0 8px 8px 0;" type="text" inputmode="decimal" id="<?= htmlspecialchars($name) ?>" name="<?= htmlspecialchars($name) ?>" value="<?= htmlspecialchars((string) ($values[$name] ?? '')) ?>" <?= isset($field['maxlength']) ? 'maxlength="' . (int) $field['maxlength'] . '"' : '' ?> <?= isset($field['placeholder']) ? 'placeholder="' . htmlspecialchars((string) $field['placeholder']) . '"' : '' ?>>
                        </div>
                    <?php else: ?>
                        <input class="form-control" type="<?= htmlspecialchars($field['type']) ?>" id="<?= htmlspecialchars($name) ?>" name="<?= htmlspecialchars($name) ?>" value="<?= htmlspecialchars((string) ($values[$name] ?? '')) ?>" <?= isset($field['maxlength']) ? 'maxlength="' . (int) $field['maxlength'] . '"' : '' ?> <?= isset($field['min']) ? 'min="' . (int) $field['min'] . '"' : '' ?> <?= isset($field['max']) ? 'max="' . (int) $field['max'] . '"' : '' ?> <?= isset($field['placeholder']) ? 'placeholder="' . htmlspecialchars((string) $field['placeholder']) . '"' : '' ?>>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!empty($field['hint'])): ?><small style="display:block;margin-top:4px;color:#64748b;"><?= htmlspecialchars((string) $field['hint']) ?></small><?php endif; ?>
                <?php if (isset($errors[$name][0])): ?><div class="invalid-feedback d-block"><?= htmlspecialchars($errors[$name][0]) ?></div><?php endif; ?>
            </div>
            <?php if ($module === 'customers' && $name === 'company_type'): ?>
                <div class="form-group" data-company-type-other-wrap <?= ($values['company_type'] ?? '') === 'other' ? '' : 'hidden' ?>>
                    <label for="company_type_other">Specify Company Type <small>(Optional)</small></label>
                    <input class="form-control" type="text" id="company_type_other" name="company_type_other" maxlength="80" value="<?= htmlspecialchars((string) ($values['company_type_other'] ?? '')) ?>" placeholder="e.g. Cooperative, Partnership, LLP">
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="form-group<?= $module === 'tenders' ? ' tender-status-editor' : '' ?>"><label for="status">Status</label>
            <?php $selectedStatus=(string)($values['status'] ?? array_key_first($statusOptions));$isCustomTenderStatus=$module==='tenders'&&!array_key_exists($selectedStatus,$statusOptions); ?>
            <div class="tender-status-control">
                <select class="form-control" id="status" name="status" data-tender-status-select>
                    <?php foreach ($statusOptions as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= $selectedStatus === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                    <?php if($module==='tenders'): ?><option value="custom" <?= $isCustomTenderStatus?'selected':'' ?>>Custom status…</option><?php endif; ?>
                </select>
                <?php if($module==='tenders'): ?><button class="tender-status-add" type="button" data-tender-status-add title="Add a custom status"><i data-lucide="plus"></i><span>Add status</span></button><?php endif; ?>
            </div>
            <?php if($module==='tenders'): ?><div class="tender-custom-status" data-tender-custom-status <?= $isCustomTenderStatus?'':'hidden' ?>><label for="custom_status">New status name</label><input class="form-control" id="custom_status" name="custom_status" value="<?=htmlspecialchars($isCustomTenderStatus?ucwords(str_replace('-',' ',$selectedStatus)):'')?>" maxlength="60" placeholder="e.g. Under review"></div><?php endif; ?>
        </div>
        <div class="form-group"><label for="sort_order">Sort Order</label>
            <input class="form-control" type="number" min="0" id="sort_order" name="sort_order" value="<?= (int) ($values['sort_order'] ?? 0) ?>">
        </div>
        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Update' : 'Create' ?> <?= htmlspecialchars($definition['singular']) ?></button>
    </div></div>
</form>
<?php if($module==='tenders'): ?><script>document.addEventListener('DOMContentLoaded',function(){var select=document.querySelector('[data-tender-status-select]'),custom=document.querySelector('[data-tender-custom-status]'),add=document.querySelector('[data-tender-status-add]');if(!select||!custom)return;function sync(){custom.hidden=select.value!=='custom';}select.addEventListener('change',sync);add&&add.addEventListener('click',function(){select.value='custom';sync();custom.querySelector('input').focus();});sync();});</script><?php endif; ?>
<?php if($module==='customers'): ?><script>document.addEventListener('DOMContentLoaded',function(){var select=document.querySelector('[data-company-type-select]'),wrap=document.querySelector('[data-company-type-other-wrap]');if(!select||!wrap)return;function sync(){wrap.hidden=select.value!=='other';}select.addEventListener('change',sync);sync();});</script><?php endif; ?>
