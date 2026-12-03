<?php
$extractedType = \App\Config\PartnerOptions::extractCompanyType((string) ($profile['business_type'] ?? ''));
$turnoverSummary = $turnoverSummary ?? [
    'current_fy' => \App\Services\FinancialYearService::current(),
    'current_amount' => null,
    'previous_fy' => \App\Services\FinancialYearService::previous(),
    'previous_amount' => null,
    'history' => [],
];
$regYear = \App\Config\PartnerOptions::normalizeRegistrationYear($profile['organization_registration_year'] ?? null);
?>
<div class="section-heading"><div><span>Organization identity</span><h2>Company information</h2><p>Keep billing, compliance and communication details current.</p></div></div>
<form method="post" class="portal-card portal-form" action="<?= htmlspecialchars(url('/customer/profile')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
        <?php foreach ([
            'company_name' => 'Company Name', 'contact_person' => 'Contact Person', 'mobile' => 'Mobile',
            'gst_number' => 'GST Number', 'pan_number' => 'PAN Number', 'address_line_1' => 'Address Line 1',
            'address_line_2' => 'Address Line 2', 'city' => 'City', 'state' => 'State',
            'postal_code' => 'Postal Code', 'country' => 'Country',
        ] as $name => $label): ?>
            <label><span><?= $label ?></span><input name="<?= $name ?>" value="<?= htmlspecialchars((string) ($profile[$name] ?? '')) ?>"></label>
        <?php endforeach; ?>
        <label>
            <span>Company Type</span>
            <select name="company_type" data-company-type-select>
                <option value="">Select company type</option>
                <?php foreach (\App\Config\PartnerOptions::companyTypes() as $value => $label): ?>
                    <option value="<?= htmlspecialchars($value) ?>" <?= $extractedType['company_type'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label data-company-type-other-wrap <?= $extractedType['company_type'] === 'other' ? '' : 'hidden' ?>>
            <span>Specify Company Type</span>
            <input name="company_type_other" maxlength="80" value="<?= htmlspecialchars($extractedType['company_type_other']) ?>" placeholder="e.g. Cooperative, LLP">
        </label>
        <label>
            <span>Year of Organization Registration</span>
            <input type="number" name="organization_registration_year" min="1800" max="<?= (int) date('Y') ?>" value="<?= $regYear !== null ? (int) $regYear : '' ?>" placeholder="e.g. 2018">
        </label>
        <label>
            <span>Preferred Communication</span>
            <select name="preferred_communication">
                <?php foreach (['email', 'phone', 'whatsapp', 'portal'] as $option): ?>
                    <option value="<?= $option ?>" <?= ($profile['preferred_communication'] ?? 'email') === $option ? 'selected' : '' ?>><?= ucfirst($option) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <button class="primary-action" type="submit">Save profile <i data-lucide="check"></i></button>
</form>

<div class="section-heading" style="margin-top:26px;"><div><span>Financial year records</span><h2>Annual Turnover</h2><p>Indian Financial Year (1 April – 31 March) records shared seamlessly with Udyam Ventures.</p></div></div>

<div class="portal-turnover-cards">
    <div class="portal-card portal-turnover-tile">
        <span>Current Financial Year</span>
        <small><?= htmlspecialchars((string) $turnoverSummary['current_fy']) ?></small>
        <strong><?= $turnoverSummary['current_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['current_amount'])) : 'Not submitted yet' ?></strong>
    </div>
    <div class="portal-card portal-turnover-tile">
        <span>Previous Financial Year</span>
        <small><?= htmlspecialchars((string) $turnoverSummary['previous_fy']) ?></small>
        <strong><?= $turnoverSummary['previous_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['previous_amount'])) : 'Not recorded' ?></strong>
    </div>
</div>

<div class="portal-turnover-grid">
    <form method="post" class="portal-card portal-form" action="<?= htmlspecialchars(url('/customer/profile/turnover')) ?>">
        <?= csrf_field() ?>
        <h3 style="margin:0 0 6px;font-size:15px;">Submit / Update Annual Turnover</h3>
        <label>
            <span>Financial Year</span>
            <select name="financial_year" required>
                <?php foreach (\App\Services\FinancialYearService::recentYears(8) as $fyOpt): ?>
                    <option value="<?= htmlspecialchars($fyOpt) ?>" <?= $fyOpt === $turnoverSummary['previous_fy'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($fyOpt) ?><?= $fyOpt === $turnoverSummary['current_fy'] ? ' (Current FY)' : ($fyOpt === $turnoverSummary['previous_fy'] ? ' (Previous FY)' : '') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Annual Turnover (INR ₹)</span>
            <input type="text" inputmode="decimal" name="amount" required placeholder="e.g. 45,00,000">
        </label>
        <label>
            <span>Notes (Optional)</span>
            <input type="text" name="notes" maxlength="300" placeholder="Provisional or audited turnover reference">
        </label>
        <button class="primary-action" type="submit">Save Turnover <i data-lucide="indian-rupee"></i></button>
    </form>

    <div class="portal-card">
        <h3 style="margin:0 0 12px;font-size:15px;">Year-wise Turnover History</h3>
        <div class="table-responsive">
            <table class="portal-turnover-table">
                <thead><tr><th>Financial Year</th><th style="text-align:right;">Annual Turnover</th><th>Updated</th></tr></thead>
                <tbody>
                    <?php if (empty($turnoverSummary['history'])): ?>
                        <tr><td colspan="3" style="color:#64748b;padding:18px 0;">No financial year turnover entries submitted yet.</td></tr>
                    <?php else: foreach ($turnoverSummary['history'] as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars((string) $row['financial_year']) ?></strong><?php if (!empty($row['notes'])): ?><small style="display:block;color:#64748b;"><?= htmlspecialchars((string) $row['notes']) ?></small><?php endif; ?></td>
                            <td style="text-align:right;font-weight:700;"><?= htmlspecialchars(\App\Services\FinancialYearService::formatInr($row['amount'])) ?></td>
                            <td><?= htmlspecialchars(date('d M Y', strtotime((string) $row['updated_at']))) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('[data-company-type-select]'),w=document.querySelector('[data-company-type-other-wrap]');if(!s||!w)return;var sync=function(){w.hidden=s.value!=='other';};s.addEventListener('change',sync);sync();});</script>
