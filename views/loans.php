<?php
$loanStatuses = [
    'draft' => 'ฉบับร่าง',
    'submitted' => 'ส่งตรวจแล้ว',
    'promotion_review' => 'เจ้าหน้าที่ส่งเสริมกำลังตรวจ',
    'revision_requested' => 'ส่งกลับแก้ไข',
    'province_review' => 'รอจังหวัดตรวจสอบ',
    'approved' => 'อนุมัติแล้ว',
    'rejected' => 'ไม่อนุมัติ',
    'cancelled' => 'ยกเลิก',
];
$contractStatuses = [
    'awaiting_preparation' => 'รอจัดทำสัญญา', 'draft' => 'ร่างสัญญา', 'pending_review' => 'รอตรวจสัญญา',
    'awaiting_signature' => 'รอลงนาม', 'signed' => 'ลงนามแล้ว', 'pending_disbursement' => 'รอเบิกจ่าย',
    'active' => 'อยู่ระหว่างสัญญา', 'completed' => 'ชำระครบ', 'closed' => 'ปิดสัญญา', 'cancelled' => 'ยกเลิก',
];
$reviewDecisions = [
    'comment' => 'บันทึกความเห็น',
    'request_revision' => 'ส่งกลับแก้ไข',
    'forward' => 'ส่งให้จังหวัดตรวจสอบ',
    'approve' => 'อนุมัติ',
    'reject' => 'ไม่อนุมัติ',
    'unlock' => 'ปลดล็อกเพื่อแก้ไข',
];
$loanDraftEditor = $adminLoanEditor || ($currentUser['role_code'] === 'cooperative_user' && account_can($currentUser, 'loan_applications.create'));
$approvedLoanEdit = $adminLoanEditor && $selectedLoan && $selectedLoan['status'] === 'approved' && $selectedLoan['admin_unlocked_at'] !== null && (int) $selectedLoan['admin_unlocked_by'] === (int) $currentUser['id'];
$showLoanForm = ($loanDraftEditor && $newLoan) || ($loanEditId && ($canEditSelectedLoan || $approvedLoanEdit));
$editingReturnedLoan = $loanEditId && $selectedLoan && $selectedLoan['status'] === 'revision_requested';
$formLoan = $selectedLoan ?: [];
$formGuarantors = $loanGuarantors ?: [['full_name' => '', 'relationship' => '', 'phone' => '', 'guarantee_amount' => '']];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === 'save_application') {
    $formGuarantors = [];
    $postedNames = isset($_POST['guarantor_name']) && is_array($_POST['guarantor_name']) ? $_POST['guarantor_name'] : [];
    foreach ($postedNames as $index => $postedName) {
        $formGuarantors[] = [
            'full_name' => is_string($postedName) ? $postedName : '',
            'relationship' => isset($_POST['guarantor_relationship'][$index]) && is_string($_POST['guarantor_relationship'][$index]) ? $_POST['guarantor_relationship'][$index] : '',
            'phone' => isset($_POST['guarantor_phone'][$index]) && is_string($_POST['guarantor_phone'][$index]) ? $_POST['guarantor_phone'][$index] : '',
            'guarantee_amount' => isset($_POST['guarantor_amount'][$index]) && is_string($_POST['guarantor_amount'][$index]) ? $_POST['guarantor_amount'][$index] : '',
        ];
    }
    if (!$formGuarantors) {
        $formGuarantors[] = ['full_name' => '', 'relationship' => '', 'phone' => '', 'guarantee_amount' => ''];
    }
}
$formOrganizationId = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('cooperative_id') : (string) ($formLoan['cooperative_id'] ?? '');
$formOfficerId = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('assigned_officer_id') : (string) ($formLoan['assigned_officer_id'] ?? '');
$selectedLifecycle = $selectedLoan ? loan_lifecycle_status($selectedLoan['status'], $selectedLoan['contract_status']) : null;
$provinceQueue = ($_GET['status'] ?? '') === 'province_review';
$loanListUrl = 'dashboard.php?page=loans' . ($provinceQueue ? '&status=province_review' : '');
$visibleLoanCount = $provinceQueue
    ? count(array_filter($loanRows, static function (array $loan): bool { return $loan['status'] === 'province_review'; }))
    : count($loanRows);
$canReviewProvince = role_is_provincial($currentUser['role_code']) && account_can($currentUser, 'loan_applications.review_province');
$canReviewPromotionDocuments = $currentUser['role_code'] === 'promotion_officer' && account_can($currentUser, 'documents.review');
?>
<?php if ($loanNotice !== ''): ?><div class="alert alert-success" role="status"><?= e($loanNotice) ?></div><?php endif; ?>
<?php if ($loanError !== ''): ?><div class="alert alert-danger" role="alert"><?= e($loanError) ?></div><?php endif; ?>
<?php if ($loanViewId && !$selectedLoan): ?><div class="alert alert-warning" role="alert">ไม่พบคำขอนี้ในรายการที่บัญชีของคุณเข้าถึงได้</div><?php endif; ?>

<?php if ($showLoanForm): ?>
<section class="surface loan-form-panel" aria-labelledby="loanFormTitle">
  <div class="surface-heading"><div><h2 id="loanFormTitle"><?= $approvedLoanEdit ? 'แก้ไขคำขอที่อนุมัติแล้ว' : ($loanEditId ? 'แก้ไขคำขอกู้' : ($adminLoanEditor ? 'เพิ่มข้อมูลคำขอกู้โดย Admin' : 'สร้างคำขอกู้ใหม่')) ?></h2><p><?= $approvedLoanEdit ? 'ระบบจะปรับข้อมูลร่างสัญญาให้ตรงกัน เก็บประวัติ และล็อกคำขออีกครั้งเมื่อบันทึก' : ($editingReturnedLoan ? 'บันทึกข้อมูลที่แก้ไขตามความเห็นของเจ้าหน้าที่ก่อนส่งตรวจอีกครั้ง' : ($adminLoanEditor ? 'เลือกหน่วยงานและบันทึกรายละเอียดแทนหน่วยงาน ระบบจะเก็บเป็นฉบับร่าง' : 'บันทึกข้อมูลเป็นฉบับร่างก่อนส่งให้เจ้าหน้าที่ตรวจสอบ')) ?></p></div><a class="text-link" href="dashboard.php?page=loans&amp;view=<?= (int) $loanEditId ?>">ปิด</a></div>
  <form class="loan-form" action="dashboard.php?page=loans<?= $loanEditId ? '&amp;edit=' . (int) $loanEditId : '&amp;action=new' ?>" method="post">
    <?php if ($editingReturnedLoan): ?>
      <div class="alert alert-warning">
        <?php if ($latestRevision): ?>
          <p class="mb-2"><?= nl2br(e($latestRevision['comment'] ?? '')) ?></p>
          <?php $attachmentReviewId = (int) $latestRevision['id']; ?>
          <?php require __DIR__ . '/loan-review-attachments.php'; ?>
        <?php endif; ?>
        <a class="alert-link" href="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>#loan-documents">ดูเอกสารและดาวน์โหลดไฟล์ที่ส่งมา</a>
      </div>
    <?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="operation" value="save_application"><input type="hidden" name="application_id" value="<?= $loanEditId ? (int) $loanEditId : '' ?>">
    <?php if ($editingReturnedLoan): ?>
      <input type="hidden" name="row_version" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('row_version') : $selectedLoan['row_version']) ?>">
    <?php endif; ?>
    <?php if ($adminLoanEditor): ?>
    <div class="loan-field-grid admin-loan-scope-fields">
      <div class="auth-field"><label class="form-label" for="loanOrganization">สหกรณ์ / กลุ่มเกษตรกร</label><select class="form-select" id="loanOrganization" name="cooperative_id" required><option value="">โปรดเลือกหน่วยงาน</option><?php foreach ($loanOrganizations as $organization): ?><option value="<?= (int) $organization['id'] ?>" data-province="<?= (int) $organization['province_id'] ?>"<?= $formOrganizationId === (string) $organization['id'] ? ' selected' : '' ?>><?= e($organization['name']) ?></option><?php endforeach; ?></select><p class="field-help mt-2">แสดงเฉพาะหน่วยงานที่มีข้อมูลครบแล้ว</p></div>
      <div class="auth-field"><label class="form-label" for="loanOfficer">เจ้าหน้าที่ส่งเสริมผู้รับผิดชอบ</label><select class="form-select" id="loanOfficer" name="assigned_officer_id"><option value="">ใช้เจ้าหน้าที่หลักของหน่วยงาน / รอมอบหมาย</option><?php foreach ($loanPromotionOfficers as $officer): ?><option value="<?= (int) $officer['id'] ?>" data-province="<?= (int) $officer['province_id'] ?>"<?= $formOfficerId === (string) $officer['id'] ? ' selected' : '' ?>><?= e($officer['full_name']) ?></option><?php endforeach; ?></select></div>
    </div>
    <?php endif; ?>
    <div class="auth-field"><label class="form-label" for="loanPurpose">วัตถุประสงค์การกู้</label><textarea class="form-control" id="loanPurpose" name="purpose" rows="3" maxlength="500" required><?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('purpose') : ($formLoan['purpose'] ?? '')) ?></textarea></div>
    <div class="loan-field-grid">
      <div class="auth-field"><label class="form-label" for="requestedAmount">วงเงินที่ขอ (บาท)</label><input class="form-control" type="number" id="requestedAmount" name="requested_amount" min="0.01" step="0.01" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('requested_amount') : ($formLoan['requested_amount'] ?? '')) ?>" required></div>
      <div class="auth-field"><label class="form-label" for="proposedRate">อัตราดอกเบี้ยต่อปี (%)</label><input class="form-control" type="number" id="proposedRate" name="proposed_interest_rate" min="0" max="100" step="0.0001" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('proposed_interest_rate') : ($formLoan['proposed_interest_rate'] ?? '')) ?>" required></div>
      <div class="auth-field"><label class="form-label" for="termMonths">ระยะเวลาชำระ (เดือน)</label><input class="form-control" type="number" id="termMonths" name="term_months" min="1" max="600" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('term_months') : ($formLoan['term_months'] ?? '')) ?>" required></div>
      <div class="auth-field"><label class="form-label" for="repaymentDueDate">วันครบกำหนดชำระ</label><input class="form-control" type="date" id="repaymentDueDate" name="repayment_due_date" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('repayment_due_date') : ($formLoan['repayment_due_date'] ?? '')) ?>" required><p class="field-help mt-2">วันที่คาดว่าจะชำระเงินกู้ครบ ระบบจะนำไปตั้งเป็นวันครบกำหนดของสัญญา</p></div>
    </div>
    <?php if ($approvedLoanEdit): ?>
    <div class="loan-field-grid approved-loan-fields">
      <div class="auth-field"><label class="form-label" for="approvedEditAmount">วงเงินอนุมัติ (บาท)</label><input class="form-control" type="number" id="approvedEditAmount" name="approved_amount" min="0.01" step="0.01" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('approved_amount') : ($formLoan['approved_amount'] ?? '')) ?>" required></div>
      <div class="auth-field"><label class="form-label" for="approvedEditRate">อัตราดอกเบี้ยอนุมัติ (%)</label><input class="form-control" type="number" id="approvedEditRate" name="approved_interest_rate" min="0" max="100" step="0.0001" value="<?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('approved_interest_rate') : ($formLoan['approved_interest_rate'] ?? '')) ?>" required></div>
    </div>
    <?php endif; ?>
    <div class="auth-field"><label class="form-label" for="collateral">หลักประกัน / รายละเอียดเพิ่มเติม</label><textarea class="form-control" id="collateral" name="collateral" rows="3" maxlength="5000"><?= e($_SERVER['REQUEST_METHOD'] === 'POST' ? post_text('collateral') : ($formLoan['collateral'] ?? '')) ?></textarea></div>

    <div class="form-section-heading"><div><h3>ผู้ค้ำประกัน</h3><p>เพิ่มได้มากกว่าหนึ่งคน</p></div><button class="btn btn-outline-primary" type="button" data-add-guarantor><?= app_icon('users') ?> เพิ่มผู้ค้ำ</button></div>
    <div class="guarantor-list" id="guarantorList">
      <?php foreach ($formGuarantors as $guarantor): ?>
      <div class="guarantor-row" data-guarantor-row>
        <div><label class="form-label">ชื่อ–นามสกุล</label><input class="form-control" name="guarantor_name[]" maxlength="200" value="<?= e($guarantor['full_name'] ?? '') ?>"></div>
        <div><label class="form-label">ความสัมพันธ์</label><input class="form-control" name="guarantor_relationship[]" maxlength="100" value="<?= e($guarantor['relationship'] ?? '') ?>"></div>
        <div><label class="form-label">โทรศัพท์</label><input class="form-control" name="guarantor_phone[]" maxlength="30" value="<?= e($guarantor['phone'] ?? '') ?>"></div>
        <div><label class="form-label">วงเงินค้ำประกัน</label><input class="form-control" type="number" min="0" step="0.01" name="guarantor_amount[]" value="<?= e($guarantor['guarantee_amount'] ?? '') ?>"></div>
        <button class="btn guarantor-remove" type="button" data-remove-guarantor>ลบ</button>
      </div>
      <?php endforeach; ?>
    </div>
    <template id="guarantorTemplate"><div class="guarantor-row" data-guarantor-row><div><label class="form-label">ชื่อ–นามสกุล</label><input class="form-control" name="guarantor_name[]" maxlength="200"></div><div><label class="form-label">ความสัมพันธ์</label><input class="form-control" name="guarantor_relationship[]" maxlength="100"></div><div><label class="form-label">โทรศัพท์</label><input class="form-control" name="guarantor_phone[]" maxlength="30"></div><div><label class="form-label">วงเงินค้ำประกัน</label><input class="form-control" type="number" min="0" step="0.01" name="guarantor_amount[]"></div><button class="btn guarantor-remove" type="button" data-remove-guarantor>ลบ</button></div></template>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= app_icon('check') ?> <?= $approvedLoanEdit ? 'บันทึกและล็อกข้อมูล' : ($editingReturnedLoan ? 'บันทึกการแก้ไข' : 'บันทึกฉบับร่าง') ?></button><a class="btn btn-outline-primary" href="dashboard.php?page=loans<?= $loanEditId ? '&amp;view=' . (int) $loanEditId : '' ?>">ยกเลิก</a></div>
  </form>
</section>
<?php endif; ?>

<?php if ($selectedLoan && !$showLoanForm): ?>
<?php $testDeletePost = $_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === 'delete_test_loan' && post_text('application_id') === (string) $selectedLoan['id']; ?>
<section class="surface loan-detail-panel mb-4">
  <div class="surface-heading"><div><h2><?= e($selectedLoan['application_no']) ?></h2><p><?= e($selectedLoan['organization_name']) ?></p></div><a class="text-link" href="<?= e($loanListUrl) ?>">ปิด</a></div>
  <div class="loan-detail-body">
    <div class="loan-status-line"><span class="status-badge status-<?= e($selectedLifecycle['tone']) ?>">สถานะภาพรวม: <?= e($selectedLifecycle['label']) ?></span><span class="status-badge status-neutral">ขั้นตอนคำขอ: <?= e($loanStatuses[$selectedLoan['status']] ?? $selectedLoan['status']) ?></span><?php if ($selectedLoan['contract_status']): ?><span class="status-badge status-neutral">สัญญา: <?= e($contractStatuses[$selectedLoan['contract_status']] ?? $selectedLoan['contract_status']) ?></span><?php endif; ?><?php if ($selectedLoan['contract_id']): ?><a class="btn btn-sm btn-outline-primary" href="dashboard.php?page=contracts&amp;contract=<?= (int) $selectedLoan['contract_id'] ?>"><?= app_icon('file-check') ?> ดูสัญญา</a><?php endif; ?></div>
    <?php if ($selectedLoan['status'] === 'province_review'): ?>
      <div class="alert alert-info">
        รอเจ้าหน้าที่ระดับจังหวัด (<?= e($selectedLoan['organization_province_name']) ?>) พิจารณาคำขอ
        <?php if ($canReviewProvince): ?>
          <a class="alert-link ms-2" href="#province-review">ไปที่แบบฟอร์มพิจารณา</a>
        <?php elseif (role_is_provincial($currentUser['role_code'])): ?>
          <p class="mb-0">บัญชีนี้ยังไม่มีสิทธิ์พิจารณาคำขอ กรุณาติดต่อผู้ดูแลระบบ</p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php require __DIR__ . '/loan-revision-note.php'; ?>
    <?php if ($selectedLoan['status'] === 'cancelled'): ?><div class="cancellation-summary" role="status"><span><?= app_icon('alert') ?></span><div><strong>คำขอนี้ถูกยกเลิกแล้ว</strong><p><?= e($selectedLoan['cancellation_reason'] ?: 'ไม่ระบุเหตุผล') ?></p><small>ยกเลิกโดย <?= e($selectedLoan['cancelled_by_name'] ?: 'ผู้ดำเนินการในระบบ') ?> · <?= e(loan_display_datetime($selectedLoan['cancelled_at'])) ?></small></div></div><?php endif; ?>
    <dl class="loan-detail-grid"><div><dt>วัตถุประสงค์</dt><dd><?= e($selectedLoan['purpose']) ?></dd></div><div><dt>วงเงินที่ขอ</dt><dd><?= e(number_format((float) $selectedLoan['requested_amount'], 2)) ?> บาท</dd></div><div><dt>อัตราดอกเบี้ยที่เสนอ</dt><dd><?= e(number_format((float) $selectedLoan['proposed_interest_rate'], 4)) ?>%</dd></div><div><dt>ระยะเวลา</dt><dd><?= (int) $selectedLoan['term_months'] ?> เดือน</dd></div><div><dt>วันครบกำหนดชำระ</dt><dd><?= e(loan_display_date($selectedLoan['repayment_due_date'])) ?></dd></div><div><dt>เจ้าหน้าที่ส่งเสริม</dt><dd><?= e($selectedLoan['officer_name'] ?? 'รอมอบหมาย') ?><?php if (($selectedLoan['officer_assignment_source'] ?? '') === 'organization_default'): ?><small class="d-block text-secondary">เจ้าหน้าที่หลักของสหกรณ์ · จะผูกกับคำขอเมื่อส่งตรวจ</small><?php endif; ?></dd></div><div><dt>หลักประกัน</dt><dd><?= e($selectedLoan['collateral'] ?? '—') ?></dd></div><?php if ($selectedLoan['approved_amount'] !== null): ?><div><dt>วงเงินอนุมัติ</dt><dd><?= e(number_format((float) $selectedLoan['approved_amount'], 2)) ?> บาท</dd></div><div><dt>อัตราดอกเบี้ยอนุมัติ</dt><dd><?= e(number_format((float) $selectedLoan['approved_interest_rate'], 4)) ?>%</dd></div><?php endif; ?></dl>

    <div class="loan-subsection"><h3>ผู้ค้ำประกัน</h3><?php if (!$loanGuarantors): ?><p class="text-secondary">ยังไม่ได้ระบุผู้ค้ำประกัน</p><?php else: ?><div class="guarantor-summary"><?php foreach ($loanGuarantors as $guarantor): ?><div><strong><?= e($guarantor['full_name']) ?></strong><span><?= e($guarantor['relationship'] ?? 'ไม่ระบุความสัมพันธ์') ?><?= $guarantor['guarantee_amount'] !== null ? ' · ' . number_format((float) $guarantor['guarantee_amount'], 2) . ' บาท' : '' ?></span></div><?php endforeach; ?></div><?php endif; ?></div>

    <?php if (in_array($selectedLoan['status'], ['province_review', 'revision_requested'], true)): ?>
      <?php require __DIR__ . '/loan-document-panel.php'; ?>
    <?php else: ?>
    <div class="loan-subsection loan-document-summary">
      <div class="loan-document-summary-copy">
        <span class="loan-document-summary-icon" aria-hidden="true"><?= app_icon('folder') ?></span>
        <div><h3>เอกสารประกอบคำขอ</h3><p><?= $canUploadLoanDocuments ? 'แนบไฟล์และเขียนข้อความ แล้วเลือกบันทึกร่างหรือส่งตรวจ' : 'ดูไฟล์และประวัติเอกสารของคำขอนี้' ?></p><div class="loan-document-summary-counts"><span>ปัจจุบัน <strong><?= (int) $selectedLoan['current_document_count'] ?></strong></span><?php if ((int) $selectedLoan['draft_document_count'] > 0): ?><span>ฉบับร่าง <strong><?= (int) $selectedLoan['draft_document_count'] ?></strong></span><?php endif; ?><span>รอตรวจ <strong><?= (int) $selectedLoan['uploaded_document_count'] ?></strong></span><span>ต้องแก้ไข <strong><?= (int) $selectedLoan['revision_document_count'] ?></strong></span><span>ผ่านแล้ว <strong><?= (int) $selectedLoan['verified_document_count'] ?></strong></span></div></div>
      </div>
      <a class="btn btn-outline-primary" href="dashboard.php?page=loan-documents&amp;loan=<?= (int) $selectedLoan['id'] ?>"><?= app_icon('folder') ?> จัดการเอกสาร</a>
    </div>
    <?php endif; ?>

    <?php require __DIR__ . '/loan-post-approval-documents.php'; ?>

    <?php if ($canCancelSelectedLoan): ?>
    <details class="cancellation-form">
      <summary>ยกเลิกคำขอกู้นี้</summary>
      <form action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post" data-confirm="ยืนยันการยกเลิกคำขอกู้ <?= e($selectedLoan['application_no']) ?>? การดำเนินการนี้ย้อนกลับผ่านหน้าระบบไม่ได้">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="operation" value="cancel_application"><input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
        <div><strong>ผลของการยกเลิก</strong><p>เมื่อยกเลิกแล้ว เฉพาะ Admin จะเข้าดูคำขอ เอกสาร และเหตุผลการยกเลิกได้</p></div>
        <div class="auth-field"><label class="form-label" for="cancellationReason">เหตุผลการยกเลิก</label><textarea class="form-control" id="cancellationReason" name="cancellation_reason" rows="3" minlength="5" maxlength="1000" required></textarea></div>
        <div class="auth-field"><label class="form-label" for="cancellationConfirmation">พิมพ์เลขที่คำขอ <strong><?= e($selectedLoan['application_no']) ?></strong> เพื่อยืนยัน</label><input class="form-control" id="cancellationConfirmation" name="cancellation_confirmation" maxlength="50" autocomplete="off" required></div>
        <button class="btn btn-outline-danger" type="submit"><?= app_icon('alert') ?> ยืนยันยกเลิกคำขอ</button>
      </form>
    </details>
    <?php endif; ?>

    <?php if (($canEditSelectedLoan && $selectedLoan['status'] === 'draft') || ($canSubmitSelectedLoan && !$canUploadLoanDocuments)): ?>
      <div class="form-actions">
        <?php if ($canEditSelectedLoan && $selectedLoan['status'] === 'draft'): ?>
          <a class="btn btn-outline-primary" href="dashboard.php?page=loans&amp;edit=<?= (int) $selectedLoan['id'] ?>">แก้ไขข้อมูลคำขอ</a>
        <?php endif; ?>
        <?php if ($canSubmitSelectedLoan && !$canUploadLoanDocuments): ?>
          <?php $submissionNeedsDocuments = (int) $selectedLoan['current_document_count'] < 1 || (int) $selectedLoan['revision_document_count'] > 0; ?>
          <?php if ($submissionNeedsDocuments): ?>
            <div class="loan-submit-document-notice" role="status">
              <div><strong><?= (int) $selectedLoan['current_document_count'] < 1 ? 'ต้องอัปโหลดเอกสารประกอบคำขอก่อนส่งตรวจ' : 'ยังมีเอกสารที่ต้องแก้ไข' ?></strong><p>อัปโหลดไฟล์พร้อมเขียนข้อความแจ้งเจ้าหน้าที่ในหน้าจัดการเอกสารเพียงจุดเดียว</p></div>
              <a class="btn btn-primary" href="dashboard.php?page=loan-documents&amp;loan=<?= (int) $selectedLoan['id'] ?>"><?= app_icon('upload') ?> <?= (int) $selectedLoan['revision_document_count'] > 0 ? 'แก้ไขเอกสารก่อนส่งตรวจ' : 'อัปโหลดเอกสารก่อนส่งตรวจ' ?></a>
            </div>
          <?php else: ?>
          <form action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="operation" value="submit_application">
            <input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
            <button class="btn btn-primary" type="submit"><?= app_icon('arrow') ?> <?= $selectedLoan['status'] === 'revision_requested' ? 'ส่งให้เจ้าหน้าที่ตรวจสอบอีกครั้ง' : 'ส่งให้เจ้าหน้าที่ตรวจสอบ' ?></button>
          </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($adminLoanEditor && $selectedLoan['status'] === 'approved' && account_can($currentUser, 'records.unlock')): ?>
      <?php if ($selectedLoan['admin_unlocked_at'] === null): ?>
        <?php if (!$selectedLoan['contract_id'] || in_array($selectedLoan['contract_status'], ['awaiting_preparation', 'draft'], true)): ?>
          <form class="review-decision-form admin-unlock-form" action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="operation" value="unlock_approved_application">
            <input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
            <label class="form-label" for="unlockReason">เหตุผลที่ต้องแก้ไขข้อมูลหลังอนุมัติ</label>
            <textarea class="form-control" id="unlockReason" name="unlock_reason" rows="3" minlength="5" maxlength="1000" required></textarea>
            <p class="field-help mt-2">ปลดล็อกได้เฉพาะก่อนสัญญาเข้าสู่ขั้นตรวจ ลงนาม หรือเบิกจ่าย</p>
            <div class="form-actions"><button class="btn btn-outline-danger" type="submit"><?= app_icon('lock') ?> ปลดล็อกให้ Admin แก้ไข</button></div>
          </form>
        <?php endif; ?>
      <?php elseif ((int) $selectedLoan['admin_unlocked_by'] === (int) $currentUser['id']): ?>
        <div class="alert alert-warning"><strong>คำขอนี้ถูกปลดล็อกเพื่อแก้ไข</strong><br><?= e($selectedLoan['admin_unlock_reason']) ?></div><div class="form-actions"><a class="btn btn-primary" href="dashboard.php?page=loans&amp;edit=<?= (int) $selectedLoan['id'] ?>">แก้ไขข้อมูลคำขอ</a><form action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="operation" value="relock_approved_application"><input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>"><button class="btn btn-outline-primary" type="submit">ยกเลิกการแก้ไขและล็อกอีกครั้ง</button></form></div>
      <?php else: ?><div class="alert alert-warning">คำขอนี้กำลังถูกปลดล็อกโดย Admin คนอื่น กรุณารอให้บันทึกหรือล็อกข้อมูลก่อน</div><?php endif; ?>
    <?php endif; ?>

    <?php if ($canPromotionHandleReturnedLoan || (loan_promotion_is_reviewer($currentUser) && in_array($selectedLoan['status'], ['submitted', 'promotion_review'], true) && (int) $selectedLoan['assigned_officer_id'] === (int) $currentUser['id'])): ?>
      <?php $promotionReviewPost = $_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === 'promotion_review'; ?>
      <form id="promotion-review" class="review-decision-form" action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="operation" value="promotion_review">
        <input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
        <input type="hidden" name="row_version" value="<?= (int) $selectedLoan['row_version'] ?>">
        <?php if ($canPromotionHandleReturnedLoan): ?>
          <h3 class="h5">ตรวจแก้ตามความเห็นจังหวัด</h3>
          <p class="form-text">ลงความเห็นหรือแนบไฟล์สำหรับทั้งชุดเอกสาร แล้วเลือกส่งกลับให้สหกรณ์แก้ไข หรือส่งให้จังหวัดตรวจสอบอีกครั้ง</p>
        <?php elseif ($loanDocumentSetReview): ?>
          <p class="form-text">เมื่อส่งต่อจังหวัด ระบบจะแสดงความเห็นและไฟล์แนบจากผลตรวจชุดเอกสารในประวัติคำขอ สามารถเขียนความเห็นเพิ่มได้</p>
        <?php endif; ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="20971520">
        <label class="form-label" for="promotionComment">ความเห็นของเจ้าหน้าที่ส่งเสริม</label>
        <textarea class="form-control" id="promotionComment" name="review_comment" rows="4" maxlength="2000"><?= e($promotionReviewPost ? post_text('review_comment') : '') ?></textarea>
        <?php $reviewAttachmentFieldId = 'promotionReviewAttachments'; ?>
        <?php require __DIR__ . '/loan-review-upload.php'; ?>
        <div class="form-actions">
          <button class="btn btn-outline-danger" name="decision" value="request_revision" type="submit">ส่งกลับให้สหกรณ์แก้ไข</button>
          <button class="btn btn-primary" name="decision" value="forward" type="submit"><?= app_icon('arrow') ?> <?= $canPromotionHandleReturnedLoan ? 'ส่งให้จังหวัดตรวจสอบอีกครั้ง' : 'ส่งให้จังหวัดตรวจสอบ' ?></button>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($canReviewProvince && $selectedLoan['status'] === 'province_review'): ?>
      <?php
      $provinceReviewPost = $_SERVER['REQUEST_METHOD'] === 'POST' && post_text('operation') === 'province_review'
          && (int) post_text('application_id') === (int) $selectedLoan['id'] && !$provinceReviewStale;
      ?>
      <form id="province-review" class="review-decision-form" action="<?= e($loanListUrl . '&view=' . (int) $selectedLoan['id']) ?>" method="post" enctype="multipart/form-data" aria-labelledby="provinceReviewTitle">
        <h3 class="h5" id="provinceReviewTitle">ผลพิจารณาระดับจังหวัด รอบที่ <?= (int) $selectedLoan['review_round'] ?></h3>
        <p class="form-text mb-3">ดาวน์โหลดเอกสารด้านบน แล้วให้ความเห็นครั้งเดียวสำหรับรอบนี้ หากส่งกลับแก้ไข สามารถเขียนคำแนะนำหรือแนบไฟล์ประกอบได้</p>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="operation" value="province_review">
        <input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
        <input type="hidden" name="row_version" value="<?= (int) $selectedLoan['row_version'] ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="20971520">
        <div class="loan-field-grid">
          <div class="auth-field"><label class="form-label" for="approvedAmount">วงเงินอนุมัติ (บาท)</label><input class="form-control" type="number" id="approvedAmount" name="approved_amount" min="0.01" step="0.01" value="<?= e($provinceReviewPost ? post_text('approved_amount') : $selectedLoan['requested_amount']) ?>"></div>
          <div class="auth-field"><label class="form-label" for="approvedRate">อัตราดอกเบี้ยอนุมัติ (%)</label><input class="form-control" type="number" id="approvedRate" name="approved_interest_rate" min="0" max="100" step="0.0001" value="<?= e($provinceReviewPost ? post_text('approved_interest_rate') : $selectedLoan['proposed_interest_rate']) ?>"></div>
        </div>
        <label class="form-label" for="provinceComment">ความเห็นระดับจังหวัด</label>
        <textarea class="form-control" id="provinceComment" name="review_comment" rows="4" maxlength="2000"><?= e($provinceReviewPost ? mb_substr(post_text('review_comment'), 0, 2000, 'UTF-8') : '') ?></textarea>
        <?php $reviewAttachmentFieldId = 'provinceReviewAttachments'; ?>
        <?php require __DIR__ . '/loan-review-upload.php'; ?>
        <div class="form-actions">
          <button class="btn btn-outline-danger" name="decision" value="reject" type="submit">ไม่อนุมัติ</button>
          <button class="btn btn-outline-primary" name="decision" value="request_revision" type="submit">ส่งกลับให้เจ้าหน้าที่ส่งเสริมแก้ไข</button>
          <button class="btn btn-primary" name="decision" value="approve" type="submit"><?= app_icon('check') ?> อนุมัติคำขอกู้</button>
        </div>
      </form>
    <?php endif; ?>

    <?php require __DIR__ . '/loan-conversation-boards.php'; ?>

    <?php if ($loanReviews): ?>
      <div id="loan-review-history" class="loan-subsection">
        <h3>ประวัติการตรวจสอบ</h3>
        <div class="review-timeline">
          <?php foreach ($loanReviews as $review): ?>
            <article>
              <span class="timeline-dot"></span>
              <div>
                <strong><?= e($review['decision'] === 'comment' && $review['review_stage'] === 'promotion' && $review['to_status'] === 'promotion_review' ? 'ชุดเอกสารผ่านการตรวจ' : ($reviewDecisions[$review['decision']] ?? $review['decision'])) ?></strong>
                <small><?= e($review['reviewer_name']) ?> · <?= e($review['review_stage'] === 'promotion' ? 'เจ้าหน้าที่ส่งเสริม' : ($review['review_stage'] === 'admin' ? 'Admin' : 'เจ้าหน้าที่จังหวัด')) ?> · <?= e($review['created_at']) ?> UTC</small>
                <p><?= e($review['comment'] ?? '') ?></p>
                <?php $attachmentReviewId = (int) $review['id']; ?>
                <?php require __DIR__ . '/loan-review-attachments.php'; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($adminLoanEditor): ?>
    <section class="loan-document-admin-clear" aria-labelledby="loanTestDeleteTitle">
      <div class="loan-document-admin-clear-heading">
        <span aria-hidden="true"><?= app_icon('trash') ?></span>
        <div><strong id="loanTestDeleteTitle">ลบคำขอกู้ทดสอบ</strong><p>ใช้กับคำขอที่สร้างเพื่อทดสอบระบบเท่านั้น การลบย้อนกลับไม่ได้</p></div>
      </div>
      <details<?= $testDeletePost ? ' open' : '' ?>>
        <summary>เปิดแบบฟอร์มยืนยันการลบ</summary>
        <form action="dashboard.php?page=loans&amp;view=<?= (int) $selectedLoan['id'] ?>" method="post" data-confirm="ยืนยันลบคำขอกู้ทดสอบและข้อมูลที่เกี่ยวข้องอย่างถาวรหรือไม่?">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="operation" value="delete_test_loan">
          <input type="hidden" name="application_id" value="<?= (int) $selectedLoan['id'] ?>">
          <div class="loan-document-clear-impact" role="note">
            <strong>ข้อมูลที่จะถูกลบ</strong><span>คำขอ ผู้ค้ำประกัน เอกสาร ข้อความ ผลตรวจ สัญญา งวดชำระ รายการรับชำระ ประวัติติดตาม และงานหรือการแจ้งเตือนของคำขอนี้</span>
            <strong>บันทึกการลบ</strong><span>ระบบบันทึกผู้ดำเนินการ เลขที่คำขอ และเหตุผลการลบ</span>
          </div>
          <div class="auth-field">
            <label class="form-label" for="loanTestDeleteReason">เหตุผลการลบ</label>
            <textarea class="form-control" id="loanTestDeleteReason" name="delete_reason" rows="2" minlength="5" maxlength="500" required><?= $testDeletePost ? e(mb_substr(post_text('delete_reason'), 0, 500, 'UTF-8')) : '' ?></textarea>
          </div>
          <div class="auth-field">
            <label class="form-label" for="loanTestDeleteConfirmation">พิมพ์เลขที่คำขอ <strong><?= e($selectedLoan['application_no']) ?></strong> เพื่อยืนยัน</label>
            <input class="form-control" id="loanTestDeleteConfirmation" name="delete_confirmation" maxlength="50" autocomplete="off" required>
          </div>
          <button class="btn btn-danger" type="submit"><?= app_icon('trash') ?> ลบคำขอกู้ทดสอบ</button>
        </form>
      </details>
    </section>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="surface records-section" aria-label="รายการคำขอกู้">
  <div class="loan-list-heading"><div><strong>คำขอกู้ทั้งหมด</strong><span><?= count($loanRows) ?> รายการ</span></div><?php if ($adminLoanEditor): ?><?php if ($loanOrganizations): ?><a class="btn btn-primary" href="dashboard.php?page=loans&amp;action=new"><?= app_icon('document') ?> เพิ่มคำขอกู้</a><?php else: ?><a class="btn btn-outline-primary" href="dashboard.php?page=registry&amp;action=new">เพิ่มหน่วยงานก่อน</a><?php endif; ?><?php elseif ($currentUser['role_code'] === 'cooperative_user'): ?><?php if ($cooperativeProfileComplete): ?><a class="btn btn-primary" href="dashboard.php?page=loans&amp;action=new"><?= app_icon('document') ?> สร้างคำขอกู้</a><?php else: ?><a class="btn btn-outline-primary" href="dashboard.php?page=registry">กรอกข้อมูลหน่วยงานก่อน</a><?php endif; ?><?php endif; ?></div>
  <?php if (!$loanRows): ?><div class="empty-state"><?= app_icon('document') ?><h2>ยังไม่มีคำขอกู้</h2><p>เมื่อสร้างหรือได้รับมอบหมายคำขอ รายการจะแสดงที่นี่</p></div><?php else: ?>
  <div class="records-toolbar loan-records-toolbar"><div class="search-field"><label class="visually-hidden" for="recordSearch">ค้นหาคำขอกู้</label><?= app_icon('search') ?><input class="form-control" type="search" id="recordSearch" placeholder="ชื่อหน่วยงาน เลขที่คำขอ หรือวัตถุประสงค์" autocomplete="off"></div><div class="status-filter"><label class="visually-hidden" for="statusFilter">กรองสถานะ</label><select class="form-select" id="statusFilter"><option value="">ทุกสถานะ</option><option value="draft">ฉบับร่าง</option><option value="pending_approval">เสนอขออนุมัติ</option><option value="province_review"<?= $provinceQueue ? ' selected' : '' ?>>รอจังหวัดตรวจสอบ</option><option value="revision">ส่งกลับแก้ไข</option><option value="approved">อนุมัติ</option><option value="completed">เสร็จสิ้น</option><?php if ($adminLoanEditor): ?><option value="cancelled">ยกเลิก</option><?php endif; ?><option value="rejected">ไม่อนุมัติ</option></select></div></div>
  <div class="results-summary"><span id="resultCount" role="status" aria-live="polite">แสดง <?= $visibleLoanCount ?> จาก <?= count($loanRows) ?> รายการ</span><button class="btn reset-filter" type="button" id="resetFilters" hidden>ล้างตัวกรอง</button></div>
  <div class="records-wrap"><table class="table records-table mb-0" id="recordsTable"><thead><tr><th>หน่วยงาน / เลขที่คำขอ</th><th>วัตถุประสงค์</th><th class="amount-cell">วงเงินที่ขอ</th><th>ครบกำหนดชำระ</th><th>ผู้รับผิดชอบ</th><th>สถานะคำขอ</th><th>สถานะเอกสาร</th><th data-no-export></th></tr></thead><tbody><?php foreach ($loanRows as $loan): ?><?php
    $loanId = (int) $loan['id'];
    $loanDetailUrl = $loanListUrl . '&view=' . $loanId;
    $reviewingAtProvince = $canReviewProvince && $loan['status'] === 'province_review';
    $reviewingDocuments = $canReviewPromotionDocuments && (int) $loan['assigned_officer_id'] === (int) $currentUser['id']
        && in_array($loan['status'], ['submitted', 'promotion_review'], true);
    $loanNameUrl = $loanDetailUrl;
    if ($reviewingDocuments) {
        $loanNameUrl = 'dashboard.php?page=loan-documents&loan=' . $loanId . '#loan-documents';
    } elseif ($reviewingAtProvince) {
        $loanNameUrl .= '#loan-documents';
    }
    $lifecycle = loan_lifecycle_status($loan['status'], $loan['contract_status']);
    $documentTotal = (int) $loan['current_document_count'];
    $documentUploaded = (int) $loan['uploaded_document_count'];
    $documentRevision = (int) $loan['revision_document_count'];
    $documentVerified = (int) $loan['verified_document_count'];
    if ($documentTotal === 0) {
        $documentStatus = ['label' => 'ยังไม่ส่งเอกสาร', 'detail' => 'รอเอกสารจากสหกรณ์', 'tone' => 'neutral'];
    } elseif ($documentRevision > 0) {
        $documentStatus = ['label' => 'ต้องแก้ไข ' . $documentRevision . ' ฉบับ', 'detail' => 'เอกสารปัจจุบัน ' . $documentTotal . ' ฉบับ', 'tone' => 'warning'];
    } elseif ((int) $loan['draft_document_count'] > 0) {
        $documentStatus = ['label' => 'ฉบับร่าง ' . (int) $loan['draft_document_count'] . ' ฉบับ', 'detail' => 'รอสหกรณ์ส่งตรวจ', 'tone' => 'neutral'];
    } elseif ($documentUploaded > 0) {
        $documentStatus = ['label' => 'รอตรวจ ' . $documentUploaded . ' ฉบับ', 'detail' => 'เอกสารปัจจุบัน ' . $documentTotal . ' ฉบับ', 'tone' => 'warning'];
    } elseif ($documentVerified === $documentTotal) {
        $documentStatus = ['label' => 'ผ่านครบแล้ว', 'detail' => 'ตรวจผ่าน ' . $documentVerified . ' ฉบับ', 'tone' => 'success'];
    } else {
        $documentStatus = ['label' => 'กำลังตรวจสอบ', 'detail' => 'เอกสารปัจจุบัน ' . $documentTotal . ' ฉบับ', 'tone' => 'neutral'];
    }
  ?>
    <tr data-record data-status="<?= e($lifecycle['code']) ?>" data-workflow-status="<?= e($loan['status']) ?>"<?= $provinceQueue && $loan['status'] !== 'province_review' ? ' hidden' : '' ?>>
      <td class="record-primary">
        <a class="record-name-link" href="<?= e($loanNameUrl) ?>">
          <strong><?= e($loan['organization_name']) ?></strong>
          <small><?= e($loan['application_no']) ?></small>
        </a>
      </td>
      <td data-label="วัตถุประสงค์"><?= e($loan['purpose']) ?></td>
      <td data-label="วงเงิน" class="amount-cell"><?= e(number_format((float) $loan['requested_amount'], 2)) ?> บาท</td>
      <td data-label="ครบกำหนดชำระ"><?= e(loan_display_date($loan['repayment_due_date'])) ?></td>
      <td data-label="ผู้รับผิดชอบ"><span><?= e($loan['officer_name'] ?? 'รอมอบหมาย') ?></span><?php if (($loan['officer_assignment_source'] ?? '') === 'organization_default'): ?><small class="d-block text-secondary">เจ้าหน้าที่หลักของสหกรณ์</small><?php endif; ?></td>
      <td data-label="สถานะคำขอ"><div class="lifecycle-status-cell"><span class="status-badge status-<?= e($lifecycle['tone']) ?>"><?= e($lifecycle['label']) ?></span><small><?= e($loanStatuses[$loan['status']] ?? $loan['status']) ?><?= $loan['contract_status'] ? ' · ' . e($contractStatuses[$loan['contract_status']] ?? $loan['contract_status']) : '' ?></small></div></td>
      <td data-label="สถานะเอกสาร"><div class="lifecycle-status-cell"><span class="status-badge status-<?= e($documentStatus['tone']) ?>"><?= e($documentStatus['label']) ?></span><small><?= e($documentStatus['detail']) ?></small></div></td>
      <td class="record-action" data-no-export><a class="btn record-button" href="<?= e($loanDetailUrl) ?>"><?= $reviewingAtProvince ? 'พิจารณาคำขอ' : 'รายละเอียด' ?> <?= app_icon('chevron') ?></a></td>
    </tr>
  <?php endforeach; ?></tbody></table><div class="empty-state" id="emptyState"<?= $visibleLoanCount > 0 ? ' hidden' : '' ?>><?= app_icon('search') ?><h2>ไม่พบคำขอกู้ที่ค้นหา</h2><p>กรุณาเปลี่ยนคำค้นหาหรือสถานะ</p><button class="btn btn-outline-primary" type="button" data-reset-filters>ล้างตัวกรอง</button></div></div>
  <?php endif; ?>
</section>
