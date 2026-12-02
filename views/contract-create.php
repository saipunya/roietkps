<?php
$importOperation = $importFromApplication ? 'import_linked_contract' : 'create_manual_contract';
$retryContractRegistration = $_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === $importOperation;
$contractRegistrationValues = ['application_id' => is_string($_GET['application'] ?? null) ? $_GET['application'] : ''];
if ($retryContractRegistration) {
    foreach (['application_id', 'cooperative_id', 'contract_no', 'principal_amount', 'interest_rate', 'term_months', 'start_date', 'maturity_date'] as $field) {
        $contractRegistrationValues[$field] = mb_substr(post_text($field), 0, 50, 'UTF-8');
    }
}
$contractFileLimits = loan_document_batch_limits();
?>
<section class="surface tracking-detail-panel mb-4" aria-labelledby="newContractTitle">
  <div class="surface-heading tracking-heading">
    <div><h2 id="newContractTitle">นำเข้าสัญญาเงินกู้</h2><p>แนบไฟล์สัญญาที่อนุมัติแล้วและบันทึกข้อมูลตามสัญญา</p></div>
    <a class="text-link" href="dashboard.php?page=contracts">ปิด</a>
  </div>
  <div class="tracking-detail-body">
    <?php if ($canImportLinkedContract): ?>
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="ที่มาของสัญญา">
      <a class="btn <?= $importFromApplication ? 'btn-primary' : 'btn-outline-primary' ?>" href="dashboard.php?page=contracts&amp;action=new"<?= $importFromApplication ? ' aria-current="page"' : '' ?>>จากคำขอกู้ที่อนุมัติแล้ว</a>
      <a class="btn <?= !$importFromApplication ? 'btn-primary' : 'btn-outline-primary' ?>" href="dashboard.php?page=contracts&amp;action=new&amp;source=direct"<?= !$importFromApplication ? ' aria-current="page"' : '' ?>>นำเข้าโดยตรง</a>
    </div>
    <?php endif; ?>
    <?php if ($importFromApplication && !$contractRegistrationApplications): ?>
      <p>ไม่มีคำขอกู้ที่อนุมัติแล้วและรอนำเข้าสัญญา</p>
    <?php elseif (!$importFromApplication && !$contractRegistrationOrganizations): ?>
      <p><?= $isContractAdmin ? 'ยังไม่มีสหกรณ์หรือกลุ่มเกษตรกรที่เปิดใช้งาน' : 'ยังไม่มีสหกรณ์หรือกลุ่มเกษตรกรที่ใช้งานในจังหวัดของคุณ' ?></p>
      <a class="text-link" href="dashboard.php?page=registry">เปิดทะเบียนสหกรณ์</a>
    <?php else: ?>
    <form action="dashboard.php?page=contracts&amp;action=new<?= $importFromApplication ? '' : '&amp;source=direct' ?>" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="operation" value="<?= e($importOperation) ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= $contractFileLimits['file'] ?>">
      <div class="tracking-form-grid">
        <?php if ($importFromApplication): ?>
        <div class="auth-field">
          <label class="form-label" for="newContractApplication">คำขอกู้ที่อนุมัติแล้ว</label>
          <select class="form-select" id="newContractApplication" name="application_id" required>
            <option value="">เลือกคำขอกู้</option>
            <?php foreach ($contractRegistrationApplications as $application): ?>
            <option value="<?= (int) $application['id'] ?>"<?= $contractRegistrationValues['application_id'] === (string) $application['id'] ? ' selected' : '' ?>><?= e($application['application_no'] . ' · ' . $application['organization_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php else: ?>
        <div class="auth-field">
          <label class="form-label" for="newContractOrganization">สหกรณ์ / กลุ่มเกษตรกร</label>
          <select class="form-select" id="newContractOrganization" name="cooperative_id" required>
            <option value="">เลือกหน่วยงาน</option>
            <?php foreach ($contractRegistrationOrganizations as $organization): ?>
            <option value="<?= (int) $organization['id'] ?>"<?= ($contractRegistrationValues['cooperative_id'] ?? '') === (string) $organization['id'] ? ' selected' : '' ?>><?= e($organization['name']) ?><?= $isContractAdmin ? ' · ' . e($organization['province_name']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="auth-field">
          <label class="form-label" for="newContractNumber">เลขที่สัญญา</label>
          <input class="form-control" id="newContractNumber" name="contract_no" maxlength="50" value="<?= e($contractRegistrationValues['contract_no'] ?? '') ?>" required>
        </div>
        <?php if (!$importFromApplication):
        $contractTermInputId = 'newContract';
        $contractTermValues = $contractRegistrationValues;
        require __DIR__ . '/contract-term-fields.php';
        endif; ?>
        <div class="auth-field">
          <label class="form-label" for="newContractStart">วันที่เริ่มสัญญา</label>
          <input class="form-control" type="date" id="newContractStart" name="start_date" value="<?= e($contractRegistrationValues['start_date'] ?? '') ?>">
        </div>
        <div class="auth-field">
          <label class="form-label" for="newContractMaturity">วันที่ครบกำหนด</label>
          <input class="form-control" type="date" id="newContractMaturity" name="maturity_date" value="<?= e($contractRegistrationValues['maturity_date'] ?? '') ?>">
          <?php if ($importFromApplication): ?><div class="form-text">เว้นว่างเพื่อใช้วันครบกำหนดตามคำขอกู้</div><?php endif; ?>
        </div>
      </div>
      <div class="auth-field mt-3">
        <label class="form-label" for="newContractFiles">ไฟล์สัญญา</label>
        <input class="form-control" type="file" id="newContractFiles" name="contract_files[]"
          accept="<?= e('.' . implode(',.', array_keys(loan_document_allowed_files()))) ?>"<?= $contractFileLimits['count'] > 1 ? ' multiple' : '' ?> aria-describedby="newContractFileHelp" required>
        <div class="form-text" id="newContractFileHelp">แนบได้สูงสุด <?= $contractFileLimits['count'] ?> ไฟล์ ขนาดไม่เกิน <?= e(loan_document_format_size($contractFileLimits['file'])) ?> ต่อไฟล์</div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= app_icon('upload') ?> นำเข้าสัญญา</button></div>
    </form>
    <?php endif; ?>
  </div>
</section>
