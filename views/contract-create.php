<?php
$retryContractRegistration = $_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === 'create_manual_contract';
$contractRegistrationValues = [];
if ($retryContractRegistration) {
    foreach (['cooperative_id', 'contract_no', 'principal_amount', 'interest_rate', 'term_months', 'start_date', 'maturity_date'] as $field) {
        $contractRegistrationValues[$field] = mb_substr(post_text($field), 0, 50, 'UTF-8');
    }
}
$contractFileLimits = loan_document_batch_limits();
?>
<section class="surface tracking-detail-panel mb-4" aria-labelledby="newContractTitle">
  <div class="surface-heading tracking-heading">
    <div><h2 id="newContractTitle">เพิ่มสัญญาเงินกู้</h2><p>เลือกหน่วยงานและบันทึกข้อมูลตามสัญญา</p></div>
    <a class="text-link" href="dashboard.php?page=contracts">ปิด</a>
  </div>
  <div class="tracking-detail-body">
    <?php if (!$contractRegistrationOrganizations): ?>
      <p><?= $isContractAdmin ? 'ยังไม่มีสหกรณ์หรือกลุ่มเกษตรกรที่เปิดใช้งาน' : 'ยังไม่มีสหกรณ์หรือกลุ่มเกษตรกรที่ใช้งานในจังหวัดของคุณ' ?></p>
      <a class="text-link" href="dashboard.php?page=registry">เปิดทะเบียนสหกรณ์</a>
    <?php else: ?>
    <form action="dashboard.php?page=contracts&amp;action=new" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="operation" value="create_manual_contract">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= $contractFileLimits['file'] ?>">
      <div class="tracking-form-grid">
        <div class="auth-field">
          <label class="form-label" for="newContractOrganization">สหกรณ์ / กลุ่มเกษตรกร</label>
          <select class="form-select" id="newContractOrganization" name="cooperative_id" required>
            <option value="">เลือกหน่วยงาน</option>
            <?php foreach ($contractRegistrationOrganizations as $organization): ?>
            <option value="<?= (int) $organization['id'] ?>"<?= ($contractRegistrationValues['cooperative_id'] ?? '') === (string) $organization['id'] ? ' selected' : '' ?>><?= e($organization['name']) ?><?= $isContractAdmin ? ' · ' . e($organization['province_name']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="auth-field">
          <label class="form-label" for="newContractNumber">เลขที่สัญญา</label>
          <input class="form-control" id="newContractNumber" name="contract_no" maxlength="50" value="<?= e($contractRegistrationValues['contract_no'] ?? '') ?>" required>
        </div>
        <?php
        $contractTermInputId = 'newContract';
        $contractTermValues = $contractRegistrationValues;
        require __DIR__ . '/contract-term-fields.php';
        ?>
        <div class="auth-field">
          <label class="form-label" for="newContractStart">วันที่เริ่มสัญญา</label>
          <input class="form-control" type="date" id="newContractStart" name="start_date" value="<?= e($contractRegistrationValues['start_date'] ?? '') ?>">
        </div>
        <div class="auth-field">
          <label class="form-label" for="newContractMaturity">วันที่ครบกำหนด</label>
          <input class="form-control" type="date" id="newContractMaturity" name="maturity_date" value="<?= e($contractRegistrationValues['maturity_date'] ?? '') ?>">
        </div>
      </div>
      <div class="auth-field mt-3">
        <label class="form-label" for="newContractFiles">ไฟล์สัญญา</label>
        <input class="form-control" type="file" id="newContractFiles" name="contract_files[]"
          accept="<?= e('.' . implode(',.', array_keys(loan_document_allowed_files()))) ?>"<?= $contractFileLimits['count'] > 1 ? ' multiple' : '' ?> aria-describedby="newContractFileHelp">
        <div class="form-text" id="newContractFileHelp">แนบได้ <?= $contractFileLimits['count'] ?> ไฟล์ต่อครั้ง ขนาดไม่เกิน <?= e(loan_document_format_size($contractFileLimits['file'])) ?> ต่อไฟล์ หรือแนบภายหลังจากหน้ารายละเอียดสัญญา</div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= app_icon('check') ?> บันทึก</button></div>
    </form>
    <?php endif; ?>
  </div>
</section>
