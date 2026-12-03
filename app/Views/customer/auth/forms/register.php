<?php $pendingEmail = \App\Core\Session::getFlash('pending_verification_email'); ?>
<?php if ($pendingEmail): ?>
<div class="auth-heading"><span>Partner registration</span><h2>Check your email</h2><p>We've sent a verification link to <strong><?=htmlspecialchars($pendingEmail)?></strong>. Click it to activate your account, then sign in.</p></div>
<details class="auth-resend" open><summary>Didn't get the email? Resend it</summary>
<form method="post" action="<?=htmlspecialchars(url('/customer/resend-verification'))?>"><?=csrf_field()?>
<label>Email address</label><div class="field-icon"><i data-lucide="mail"></i><input type="email" name="email" value="<?=htmlspecialchars($pendingEmail)?>" autocomplete="email" required></div>
<button class="secondary-action" type="submit">Resend verification email</button></form></details>
<p class="auth-switch"><a href="<?=htmlspecialchars(url('/customer/login'))?>">Back to sign in</a></p>
<?php else: ?>
<div class="auth-heading"><span>Partner registration</span><h2>Create your workspace</h2><p>Start managing services and billing in one secure account.</p></div>
<form method="post" action="<?=htmlspecialchars(url('/customer/register'))?>"><?=csrf_field()?>
<?php $selectedCompanyType = (string) ($old['company_type'] ?? ''); ?>
<div class="auth-grid">
<div><label for="reg_full_name">Full name</label><input id="reg_full_name" name="full_name" value="<?=htmlspecialchars($old['full_name']??'')?>" required></div>
<div><label for="reg_company_name">Company name</label><input id="reg_company_name" name="company_name" value="<?=htmlspecialchars($old['company_name']??'')?>"></div>
<div class="<?= $selectedCompanyType === 'other' ? '' : 'auth-grid-full' ?>" data-company-type-field><label for="reg_company_type">Company type</label><select id="reg_company_type" name="company_type" required data-company-type-select><option value="">Select company type</option><?php foreach(\App\Config\PartnerOptions::companyTypes() as $value=>$label): ?><option value="<?=htmlspecialchars($value)?>" <?= $selectedCompanyType === $value ? 'selected' : '' ?>><?=htmlspecialchars($label)?></option><?php endforeach; ?></select></div>
<div data-company-type-other-wrap <?= $selectedCompanyType === 'other' ? '' : 'hidden' ?>><label for="reg_company_type_other">Specify company type</label><input id="reg_company_type_other" name="company_type_other" maxlength="80" value="<?=htmlspecialchars($old['company_type_other']??'')?>" placeholder="e.g. Cooperative, LLP"></div>
<div><label for="reg_mobile">Mobile</label><input id="reg_mobile" name="mobile" value="<?=htmlspecialchars($old['mobile']??'')?>" required></div>
<div><label for="reg_email">Email</label><input id="reg_email" type="email" name="email" value="<?=htmlspecialchars($old['email']??'')?>" required></div>
<div><label for="reg_password">Password</label><input id="reg_password" type="password" name="password" required></div>
<div><label for="reg_password_confirmation">Confirm password</label><input id="reg_password_confirmation" type="password" name="password_confirmation" required></div>
</div>
<button class="primary-action" type="submit">Create secure account <i data-lucide="arrow-right"></i></button>
<p class="auth-switch">Already registered? <a href="<?=htmlspecialchars(url('/customer/login'))?>">Sign in</a></p></form>
<script>document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('[data-company-type-select]'),f=document.querySelector('[data-company-type-field]'),w=document.querySelector('[data-company-type-other-wrap]');if(!s||!f||!w)return;var sync=function(){var isOther=s.value==='other';w.hidden=!isOther;f.classList.toggle('auth-grid-full',!isOther);};s.addEventListener('change',sync);sync();});</script>
<?php endif; ?>