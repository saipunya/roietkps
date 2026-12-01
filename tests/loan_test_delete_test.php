<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = getenv('TEST_DB_DSN');
if (!$dsn || strpos($dsn, 'mysql:') !== 0) {
    throw new RuntimeException('Set TEST_DB_DSN to an imported, disposable MySQL/MariaDB database.');
}
$db = new PDO($dsn, getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if (strpos((string) $db->query('SELECT DATABASE()')->fetchColumn(), 'roietkps_test_') !== 0) {
    throw new RuntimeException('Refusing to write to a database without the roietkps_test_ prefix.');
}

require_once __DIR__ . '/../includes/accounts.php';
require_once __DIR__ . '/../includes/loan-test-delete.php';

$suffix = bin2hex(random_bytes(5));
$storage = sys_get_temp_dir() . '/roietkps-loan-delete-' . $suffix;
if (!mkdir($storage, 0700)) {
    throw new RuntimeException('Unable to create disposable storage.');
}
putenv('LOAN_DOCUMENT_STORAGE_PATH=' . $storage);

function loan_delete_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$insert = function (string $sql, array $values) use ($db): int {
    $db->prepare($sql)->execute($values);
    return (int) $db->lastInsertId();
};
$count = function (string $sql, array $values) use ($db): int {
    $query = $db->prepare($sql);
    $query->execute($values);
    return (int) $query->fetchColumn();
};

try {
    $provinceId = (int) $db->query("SELECT id FROM provinces WHERE code = '45'")->fetchColumn();
    $cooperativeId = $insert('INSERT INTO cooperatives (code, name, province_id) VALUES (?, ?, ?)', ['DELETE-' . $suffix, 'สหกรณ์ทดสอบ', $provinceId]);
    $adminId = $insert("INSERT INTO users (username, full_name, password_hash, role_id, data_scope, status, must_change_password)
        SELECT ?, 'ผู้ดูแลทดสอบ', ?, id, 'none', 'active', 0 FROM roles WHERE code = 'system_admin'",
        ['delete-admin-' . $suffix, password_hash('temporary-test-password', PASSWORD_BCRYPT)]);
    $actor = ['id' => $adminId, 'role_code' => 'system_admin', 'permissions' => ['users.manage']];
    $loanSql = 'INSERT INTO loan_applications (application_no, cooperative_id, created_by, purpose, requested_amount, proposed_interest_rate, term_months, repayment_due_date, status)
        VALUES (?, ?, ?, ?, 1000, 3, 12, CURRENT_DATE(), ?)';
    $applicationNo = 'DELETE-' . $suffix;
    $applicationId = $insert($loanSql, [$applicationNo, $cooperativeId, $adminId, 'ข้อมูลสำหรับลบ', 'approved']);
    $otherId = $insert($loanSql, ['KEEP-' . $suffix, $cooperativeId, $adminId, 'คำขอที่ต้องเก็บไว้', 'submitted']);
    $insert("INSERT INTO loan_guarantors (loan_application_id, full_name) VALUES (?, 'ผู้ค้ำทดสอบ')", [$applicationId]);
    $contractId = $insert("INSERT INTO loan_contracts (loan_application_id, cooperative_id, principal_amount, interest_rate, term_months, outstanding_principal, status, created_by)
        VALUES (?, ?, 1000, 3, 12, 800, 'active', ?)", [$applicationId, $cooperativeId, $adminId]);
    $scheduleId = $insert('INSERT INTO repayment_schedules (contract_id, installment_no, due_date, principal_due) VALUES (?, 1, CURRENT_DATE(), 200)', [$contractId]);
    $repaymentSql = 'INSERT INTO repayments (contract_id, schedule_id, receipt_no, paid_at, principal_amount, recorded_by, replaces_repayment_id)
        VALUES (?, ?, ?, CURRENT_TIMESTAMP(), 200, ?, ?)';
    $repaymentId = $insert($repaymentSql, [$contractId, $scheduleId, 'OLD-' . $suffix, $adminId, null]);
    $insert($repaymentSql, [$contractId, $scheduleId, 'NEW-' . $suffix, $adminId, $repaymentId]);
    $followUpSql = "INSERT INTO contract_follow_ups (contract_id, schedule_id, followed_up_at, channel, outcome, note, created_by, replaces_follow_up_id)
        VALUES (?, ?, CURRENT_TIMESTAMP(), 'phone', 'contacted', 'ติดตามทดสอบ', ?, ?)";
    $followUpId = $insert($followUpSql, [$contractId, $scheduleId, $adminId, null]);
    $insert($followUpSql, [$contractId, $scheduleId, $adminId, $followUpId]);

    $documentSql = "INSERT INTO loan_documents (loan_application_id, replaces_document_id, document_type, title, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by)
        VALUES (?, ?, 'application_form', 'ทดสอบ', 'test.pdf', ?, 'application/pdf', 4, ?, ?)";
    $documentId = $insert($documentSql, [$applicationId, null, null, hash('sha256', 'purged'), $adminId]);
    $currentDocumentId = $insert($documentSql, [$applicationId, $documentId, 'application.pdf', hash('sha256', 'application'), $adminId]);
    $otherDocumentId = $insert($documentSql, [$otherId, null, 'other.pdf', hash('sha256', 'other'), $adminId]);
    $insert("INSERT INTO loan_document_reviews (loan_document_id, decision, from_status, to_status, reviewed_by) VALUES (?, 'verified', 'uploaded', 'verified', ?)", [$documentId, $adminId]);
    $reviewId = $insert("INSERT INTO loan_reviews (loan_application_id, review_round, review_stage, decision, from_status, to_status, reviewed_by)
        VALUES (?, 1, 'province', 'approve', 'province_review', 'approved', ?)", [$applicationId, $adminId]);
    $messageId = $insert("INSERT INTO loan_messages (loan_application_id, channel, author_user_id, submission_token, body)
        VALUES (?, 'cooperative', ?, ?, 'ข้อความทดสอบ')", [$applicationId, $adminId, bin2hex(random_bytes(16))]);
    $reviewFile = 'review-' . $suffix . '.pdf';
    $messageFile = 'message-' . $suffix . '.pdf';
    $contractFile = 'contract-' . $suffix . '.pdf';
    $insert("INSERT INTO loan_review_attachments (loan_review_id, original_name, stored_name, mime_type, file_size, file_hash)
        VALUES (?, 'review.pdf', ?, 'application/pdf', 4, ?)", [$reviewId, $reviewFile, hash('sha256', 'review')]);
    $insert("INSERT INTO loan_message_attachments (loan_message_id, original_name, stored_name, mime_type, file_size, file_hash)
        VALUES (?, 'message.pdf', ?, 'application/pdf', 4, ?)", [$messageId, $messageFile, hash('sha256', 'message')]);
    $insert("INSERT INTO loan_post_approval_documents (loan_application_id, document_kind, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by)
        VALUES (?, 'contract', 'contract.pdf', ?, 'application/pdf', 4, ?, ?)", [$applicationId, $contractFile, hash('sha256', 'contract'), $adminId]);
    foreach (['application.pdf', $reviewFile, $messageFile, $contractFile, 'other.pdf'] as $name) {
        file_put_contents($storage . '/' . $name, 'test');
    }

    $url = 'dashboard.php?page=loans&view=' . $applicationId;
    $task = ['task_type' => 'repayment_followup', 'entity_type' => 'repayment_schedule', 'entity_id' => $scheduleId,
        'assigned_user_id' => $adminId, 'title' => 'ติดตามทดสอบ', 'action_url' => $url, 'source_key' => 'delete-task:' . $suffix];
    $taskId = workflow_task_upsert($db, $task);
    $assignment = array_replace($task, ['task_type' => 'officer_assignment', 'entity_type' => 'cooperative', 'entity_id' => $cooperativeId, 'source_key' => 'delete-assignment:' . $suffix]);
    $assignmentId = workflow_task_upsert($db, $assignment);
    loan_delete_check($taskId > 0 && $assignmentId > 0, 'Test tasks were not created.');

    foreach (['loan_application' => $applicationId, 'loan_document' => $documentId, 'loan_message' => $messageId, 'repayment' => $repaymentId] as $type => $id) {
        loan_delete_check(notification_create($db, $adminId, 'loan', 'แจ้งเตือนทดสอบ', 'ทดสอบ', 'normal', $url, 'delete-' . $type . ':' . $suffix, $type, $id), 'Test notification was not created.');
    }
    notification_create($db, $adminId, 'task_due', 'มอบหมายเจ้าหน้าที่', 'ทดสอบ', 'normal', $url, 'delete-due:' . $suffix, 'cooperative', $cooperativeId, $assignmentId);
    notification_create($db, $adminId, 'loan', 'รายการที่ต้องเก็บไว้', 'ทดสอบ', 'normal', 'dashboard.php?page=loans&view=' . $otherId, 'delete-keep:' . $suffix, 'loan_application', $otherId);

    foreach ([[$actor, 'เลขที่ไม่ตรง'], [array_replace($actor, ['role_code' => 'provincial_officer']), $applicationNo]] as [$attemptActor, $confirmation]) {
        try {
            loan_test_delete($db, $attemptActor, $applicationId, $confirmation, 'ล้างข้อมูลทดสอบ');
            throw new RuntimeException('An unauthorized or unconfirmed deletion succeeded.');
        } catch (DomainException $exception) {
            loan_delete_check($count('SELECT COUNT(*) FROM loan_applications WHERE id = ?', [$applicationId]) === 1, 'A rejected deletion changed the application.');
        }
    }

    // A cross-application foreign key must abort the deletion without removing either file.
    $replacementId = $insert($documentSql, [$otherId, $currentDocumentId, null, hash('sha256', 'invalid'), $adminId]);
    try {
        loan_test_delete($db, $actor, $applicationId, $applicationNo, 'ล้างข้อมูลทดสอบ');
        throw new RuntimeException('Deletion should have failed on a cross-application reference.');
    } catch (PDOException $exception) {
        loan_delete_check($exception->getCode() === '23000', 'Deletion did not fail on the foreign key.');
        loan_delete_check(is_file($storage . '/application.pdf') && $count('SELECT COUNT(*) FROM loan_contracts WHERE id = ?', [$contractId]) === 1, 'Deletion did not roll back.');
        $db->prepare('DELETE FROM loan_documents WHERE id = ?')->execute([$replacementId]);
    }

    $result = loan_test_delete($db, $actor, $applicationId, $applicationNo, 'ล้างข้อมูลทดสอบ');
    loan_delete_check($result === ['application_no' => $applicationNo, 'removed' => 4, 'failed' => 0], 'Unexpected file cleanup result.');
    loan_delete_check(glob($storage . '/*') === [$storage . '/other.pdf'], 'File cleanup touched an unrelated file.');
    foreach (['loan_applications' => $applicationId, 'loan_contracts' => $contractId, 'repayment_schedules' => $scheduleId,
        'repayments' => $repaymentId, 'contract_follow_ups' => $followUpId, 'loan_reviews' => $reviewId,
        'loan_documents' => $documentId, 'loan_messages' => $messageId, 'workflow_tasks' => $taskId] as $table => $id) {
        loan_delete_check($count("SELECT COUNT(*) FROM {$table} WHERE id = ?", [$id]) === 0, "{$table} retained a deleted row.");
    }
    loan_delete_check($count('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND action_url = ?', [$adminId, $url]) === 0, 'Related notifications were retained.');
    loan_delete_check($count('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$adminId]) === 1, 'An unrelated notification was lost.');
    loan_delete_check($count('SELECT COUNT(*) FROM loan_documents WHERE id = ?', [$otherDocumentId]) === 1, 'The unrelated application was changed.');
    loan_delete_check($count("SELECT COUNT(*) FROM workflow_tasks WHERE id = ? AND action_url LIKE 'dashboard.php?page=registry&view=%'", [$assignmentId]) === 1, 'The shared assignment task was not retargeted.');
    loan_delete_check($count("SELECT COUNT(*) FROM audit_logs WHERE action = 'loan.admin_delete_test' AND entity_id = ? AND actor_user_id = ?", [$applicationId, $adminId]) === 1, 'The deletion was not audited.');
    loan_delete_check(workflow_task_upsert($db, $task) === 0, 'A stale worker recreated the deleted task.');
    loan_delete_check(!notification_create($db, $adminId, 'loan', 'งานทดสอบ', 'ทดสอบ', 'normal', $url, 'stale-' . $suffix, 'loan_application', $applicationId), 'A stale worker recreated a deleted notification.');
    loan_delete_check(!notification_create($db, $adminId, 'task_due', 'งานทดสอบ', 'ทดสอบ', 'normal', $url, 'stale-due-' . $suffix, 'cooperative', $cooperativeId, $assignmentId), 'A stale worker restored the old assignment link.');

    loan_test_delete($db, $actor, $otherId, 'KEEP-' . $suffix, 'ล้างข้อมูลทดสอบ');
    loan_delete_check($count('SELECT COUNT(*) FROM workflow_tasks WHERE id = ?', [$assignmentId]) === 0, 'The last unassigned application left an open assignment task.');
    echo "PASS: scoped test-loan deletion, rollback, file cleanup, audit and stale workflow protection.\n";
} finally {
    foreach (glob($storage . '/*') as $file) {
        unlink($file);
    }
    rmdir($storage);
}
