<?php

require_once __DIR__ . '/loan-documents.php';

function loan_delete_linked_workflow(PDO $db, ?int $applicationId, ?int $contractId, ?int $memberOrganizationId): void
{
    $entityScopes = [];
    if ($applicationId !== null) {
        $entityScopes = [
            'loan_application' => ['id', $applicationId],
            'loan_document' => ['loan_application_id', $applicationId],
            'loan_review' => ['loan_application_id', $applicationId],
            'loan_message' => ['loan_application_id', $applicationId],
            'loan_post_approval_document' => ['loan_application_id', $applicationId],
        ];
    }
    if ($contractId !== null) {
        $entityScopes += [
            'loan_contract' => ['id', $contractId],
            'repayment_schedule' => ['contract_id', $contractId],
            'repayment' => ['contract_id', $contractId],
            'contract_follow_up' => ['contract_id', $contractId],
            'loan_contract_document' => ['contract_id', $contractId],
        ];
    }
    $linkedEntities = [];
    foreach ($entityScopes as $entityType => [$column, $scopeId]) {
        if ($column === 'id') {
            $linkedEntities[$entityType] = ['= ?', $scopeId];
            continue;
        }
        $source = tracking_entity_source($entityType);
        $select = "SELECT id FROM {$source} WHERE {$column} = ?";
        // Serialize deletion with workers that create tasks or notices for these rows.
        $db->prepare($select . ' FOR UPDATE')->execute([$scopeId]);
        $linkedEntities[$entityType] = ["IN ({$select})", $scopeId];
    }

    foreach (['workflow_tasks', 'notifications'] as $table) {
        foreach ($linkedEntities as $entityType => [$condition, $entityScopeId]) {
            $db->prepare("DELETE FROM {$table} WHERE entity_type = ? AND entity_id {$condition}")->execute([$entityType, $entityScopeId]);
        }
    }
    if ($memberOrganizationId !== null) {
        foreach ($linkedEntities as $entityType => [$condition, $entityScopeId]) {
            $db->prepare("UPDATE audit_logs a JOIN users u ON u.id = a.actor_user_id SET a.actor_user_id = NULL
                WHERE u.cooperative_id = ? AND a.entity_type = ? AND a.entity_id {$condition}")
                ->execute([$memberOrganizationId, $entityType, $entityScopeId]);
        }
    }
}

function loan_test_delete_assignment_workflow(PDO $db, array $application): void
{
    $applicationId = (int) $application['id'];
    $applicationUrl = 'dashboard.php?page=loans&view=' . $applicationId;
    // One assignment task can serve multiple applications for the same cooperative.
    $cooperativeId = (int) $application['cooperative_id'];
    $otherLoan = $db->prepare("SELECT id FROM loan_applications WHERE cooperative_id = ? AND id <> ? AND assigned_officer_id IS NULL AND status IN ('submitted', 'promotion_review') LIMIT 1");
    $otherLoan->execute([$cooperativeId, $applicationId]);
    $assignmentScope = "WHERE task_type = 'officer_assignment' AND entity_type = 'cooperative' AND entity_id = ?";
    $registryUrl = 'dashboard.php?page=registry&view=' . $cooperativeId;
    $assignmentNoticeUrls = [$applicationUrl];
    if ($otherLoan->fetchColumn()) {
        $db->prepare("UPDATE workflow_tasks SET title = 'มอบหมายเจ้าหน้าที่ส่งเสริม', action_url = ? {$assignmentScope} AND action_url = ?")
            ->execute([$registryUrl, $cooperativeId, $applicationUrl]);
    } else {
        $deleteAssignment = $assignmentScope . ' AND action_url = ?';
        if ($application['assigned_officer_id'] === null && in_array($application['status'], ['submitted', 'promotion_review'], true)) {
            $deleteAssignment = $assignmentScope . " AND (action_url = ? OR status IN ('open', 'in_progress'))";
            $assignmentNoticeUrls[] = $registryUrl;
        }
        $db->prepare('DELETE FROM workflow_tasks ' . $deleteAssignment)->execute([$cooperativeId, $applicationUrl]);
    }

    $placeholders = implode(', ', array_fill(0, count($assignmentNoticeUrls), '?'));
    $db->prepare("DELETE FROM notifications WHERE entity_type = 'cooperative' AND entity_id = ? AND category = 'task_due' AND action_url IN ({$placeholders})")
        ->execute(array_merge([$cooperativeId], $assignmentNoticeUrls));
}

// The caller locks the application and contract rows and commits before removing files.
function loan_delete_records(PDO $db, ?int $applicationId, ?int $contractId, ?int $memberOrganizationId = null): array
{
    loan_delete_linked_workflow($db, $applicationId, $contractId, $memberOrganizationId);
    $storedNames = [];
    if ($contractId !== null) {
        $files = $db->prepare('SELECT stored_name FROM loan_contract_documents WHERE contract_id = ?');
        $files->execute([$contractId]);
        $storedNames = $files->fetchAll(PDO::FETCH_COLUMN);
        $contractDeletes = [
            'UPDATE contract_follow_ups SET replaces_follow_up_id = NULL WHERE contract_id = ? AND replaces_follow_up_id IS NOT NULL',
            'DELETE FROM contract_follow_ups WHERE contract_id = ?',
            'UPDATE repayments SET replaces_repayment_id = NULL WHERE contract_id = ? AND replaces_repayment_id IS NOT NULL',
            'DELETE FROM repayments WHERE contract_id = ?',
            'DELETE FROM repayment_schedules WHERE contract_id = ?',
            'DELETE FROM loan_contracts WHERE id = ?',
        ];
        foreach ($contractDeletes as $statement) {
            $db->prepare($statement)->execute([$contractId]);
        }
    }
    if ($applicationId !== null) {
        $files = $db->prepare('SELECT stored_name FROM loan_documents WHERE loan_application_id = ? AND stored_name IS NOT NULL
            UNION ALL SELECT f.stored_name FROM loan_review_attachments f JOIN loan_reviews r ON r.id = f.loan_review_id WHERE r.loan_application_id = ?
            UNION ALL SELECT f.stored_name FROM loan_message_attachments f JOIN loan_messages m ON m.id = f.loan_message_id WHERE m.loan_application_id = ?
            UNION ALL SELECT stored_name FROM loan_post_approval_documents WHERE loan_application_id = ?');
        $files->execute(array_fill(0, 4, $applicationId));
        $storedNames = array_merge($storedNames, $files->fetchAll(PDO::FETCH_COLUMN));
        $applicationDeletes = [
            'DELETE r FROM loan_document_reviews r JOIN loan_documents d ON d.id = r.loan_document_id WHERE d.loan_application_id = ?',
            'UPDATE loan_documents SET replaces_document_id = NULL WHERE loan_application_id = ? AND replaces_document_id IS NOT NULL',
            'DELETE FROM loan_post_approval_documents WHERE loan_application_id = ?',
            'DELETE FROM loan_reviews WHERE loan_application_id = ?',
            'DELETE FROM loan_applications WHERE id = ?',
        ];
        foreach ($applicationDeletes as $statement) {
            $db->prepare($statement)->execute([$applicationId]);
        }
    }
    return $storedNames;
}

function loan_test_delete(PDO $db, array $actor, int $applicationId, string $confirmation, string $reason): array
{
    if (!account_is_admin($actor)) {
        throw new DomainException('เฉพาะ Admin เท่านั้นที่ลบคำขอกู้ทดสอบได้');
    }
    if ($applicationId < 1) {
        throw new DomainException('ไม่พบคำขอกู้ที่ต้องการลบ');
    }
    $reason = trim($reason);
    if (!mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') < 5 || mb_strlen($reason, 'UTF-8') > 500) {
        throw new DomainException('กรุณาระบุเหตุผลการลบ 5–500 ตัวอักษร');
    }

    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT a.id, a.application_no, a.cooperative_id, a.assigned_officer_id, a.status
            FROM loan_applications a JOIN cooperatives c ON c.id = a.cooperative_id WHERE a.id = ? FOR UPDATE');
        $query->execute([$applicationId]);
        $application = $query->fetch();
        if (!$application) {
            throw new DomainException('ไม่พบคำขอกู้ที่ต้องการลบ');
        }
        if (!hash_equals((string) $application['application_no'], trim($confirmation))) {
            throw new DomainException('กรุณาพิมพ์เลขที่คำขอให้ตรงกับรายการเพื่อยืนยัน');
        }

        $query = $db->prepare('SELECT id, contract_no, status FROM loan_contracts WHERE loan_application_id = ? FOR UPDATE');
        $query->execute([$applicationId]);
        $contract = $query->fetch() ?: null;
        $contractId = $contract ? (int) $contract['id'] : null;

        loan_test_delete_assignment_workflow($db, $application);
        $storedNames = loan_delete_records($db, $applicationId, $contractId);

        $audit = $db->prepare("INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, old_values, new_values, ip_hash) VALUES (?, 'loan.admin_delete_test', 'loan_application', ?, ?, ?, ?)");
        $audit->execute([
            (int) $actor['id'],
            $applicationId,
            json_encode(['application_no' => $application['application_no'], 'status' => $application['status'], 'contract' => $contract], JSON_THROW_ON_ERROR),
            json_encode(['reason' => $reason, 'stored_file_count' => count(array_unique($storedNames))], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''),
        ]);
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    return ['application_no' => $application['application_no']] + loan_document_remove_stored_files($storedNames);
}
