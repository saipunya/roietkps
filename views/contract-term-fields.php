<div class="auth-field">
  <label class="form-label" for="<?= e($contractTermInputId) ?>Principal">เงินต้นตามสัญญา (บาท)</label>
  <input class="form-control" type="number" id="<?= e($contractTermInputId) ?>Principal" name="principal_amount" min="0.01" max="999999999999.99" step="0.01" value="<?= e($contractTermValues['principal_amount'] ?? '') ?>" required>
</div>
<div class="auth-field">
  <label class="form-label" for="<?= e($contractTermInputId) ?>Rate">อัตราดอกเบี้ย (%)</label>
  <input class="form-control" type="number" id="<?= e($contractTermInputId) ?>Rate" name="interest_rate" min="0" max="100" step="0.0001" value="<?= e($contractTermValues['interest_rate'] ?? '') ?>" required>
</div>
<div class="auth-field">
  <label class="form-label" for="<?= e($contractTermInputId) ?>Term">ระยะเวลา (เดือน)</label>
  <input class="form-control" type="number" id="<?= e($contractTermInputId) ?>Term" name="term_months" min="1" max="600" value="<?= e($contractTermValues['term_months'] ?? '') ?>" required>
</div>
