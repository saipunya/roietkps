<section id="manual-contract-documents" class="loan-subsection" aria-labelledby="manualContractDocumentsTitle">
  <h3 id="manualContractDocumentsTitle">ไฟล์สัญญา</h3>
  <?php if (loan_contract_can_upload($currentUser, $selectedContract)): ?>
    <?php $contractFileLimits = loan_document_batch_limits(); ?>
    <form class="loan-document-upload-form" action="dashboard.php?page=contracts&amp;contract=<?= (int) $selectedContract['id'] ?>#manual-contract-documents" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="operation" value="upload_manual_contract_documents">
      <input type="hidden" name="contract_id" value="<?= (int) $selectedContract['id'] ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= $contractFileLimits['file'] ?>">
      <label class="form-label" for="manualContractFiles">เลือกไฟล์สัญญา</label>
      <input class="form-control" type="file" id="manualContractFiles" name="contract_files[]"
        accept="<?= e('.' . implode(',.', array_keys(loan_document_allowed_files()))) ?>"<?= $contractFileLimits['count'] > 1 ? ' multiple' : '' ?> required>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= app_icon('upload') ?> แนบไฟล์สัญญา</button></div>
    </form>
  <?php endif; ?>
  <?php if ($manualContractDocuments): ?>
    <div class="loan-document-list">
      <?php foreach ($manualContractDocuments as $document): ?>
      <article class="loan-document-row">
        <span class="loan-document-file-icon" aria-hidden="true"><?= app_icon('file') ?></span>
        <div class="loan-document-copy">
          <div class="loan-document-title"><h4><?= e($document['original_name']) ?></h4></div>
          <p><?= e(loan_document_format_size((int) $document['file_size'])) ?> · <?= e(loan_document_date($document['created_at'])) ?></p>
          <small>แนบโดย <?= e($document['uploader_name']) ?></small>
        </div>
        <div class="loan-document-actions"><a class="btn btn-outline-primary" href="loan-document-download.php?contract_document=<?= (int) $document['id'] ?>"><?= app_icon('download') ?> ดาวน์โหลด<span class="visually-hidden"> <?= e($document['original_name']) ?></span></a></div>
      </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="loan-document-empty"><?= app_icon('file') ?><p>ยังไม่มีไฟล์สัญญา</p></div>
  <?php endif; ?>
</section>
