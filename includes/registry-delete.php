<?php

require_once __DIR__ . '/loan-test-delete.php';
require_once __DIR__ . '/system-reset.php';

// Members with references in other organizations retain a suspended identity for that history.
function registry_delete_member_accounts(PDO $db, int $organizationId, array $memberIds): array
{
    $removed = 0;
    $detached = 0;
    if (!$memberIds) {
        return compact('removed', 'detached');
    }

    $db->prepare('UPDATE users u JOIN users creator ON creator.id = u.created_by
        SET u.created_by = NULL WHERE u.cooperative_id = ? AND creator.cooperative_id = ?')->execute([$organizationId, $organizationId]);
    $db->prepare("UPDATE audit_logs a JOIN users u ON u.id = a.actor_user_id SET a.actor_user_id = NULL
        WHERE u.cooperative_id = ? AND a.entity_type = 'user' AND a.entity_id IN (SELECT id FROM users WHERE cooperative_id = ?)")
        ->execute([$organizationId, $organizationId]);
    $notifications = $db->prepare("DELETE FROM notifications WHERE user_id = ? OR (entity_type = 'user' AND entity_id = ?)");
    $tasks = $db->prepare("DELETE FROM workflow_tasks WHERE entity_type = 'user' AND entity_id = ?");
    $registration = $db->prepare('DELETE FROM registration_requests WHERE user_id = ?');
    $delete = $db->prepare('DELETE FROM users WHERE id = ? AND cooperative_id = ?');
    $suspend = $db->prepare("UPDATE users u JOIN roles r ON r.code = 'applicant' AND r.data_scope = 'none'
        SET u.role_id = r.id, u.data_scope = 'none', u.province_id = NULL, u.cooperative_id = NULL,
            u.status = 'suspended', u.auth_version = u.auth_version + 1
        WHERE u.id = ? AND u.cooperative_id = ?");
    foreach ($memberIds as $memberId) {
        $tasks->execute([$memberId]);
        $notifications->execute([$memberId, $memberId]);
        $registration->execute([$memberId]);
        try {
            $delete->execute([$memberId, $organizationId]);
            $removed += $delete->rowCount();
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1451) {
                throw $exception;
            }
            $suspend->execute([$memberId, $organizationId]);
            $detached += $suspend->rowCount();
        }
    }
    return compact('removed', 'detached');
}

function registry_delete_organization(PDO $db, array $actor, int $organizationId, string $confirmation): array
{
    if (!account_is_admin($actor) || !account_can($actor, 'cooperatives.manage')) {
        throw new DomainException('คุณไม่มีสิทธิ์ลบหน่วยงาน');
    }

    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT code, name, organization_type, province_id, status FROM cooperatives WHERE id = ? FOR UPDATE');
        $query->execute([$organizationId]);
        $organization = $query->fetch();
        if (!$organization) {
            throw new DomainException('ไม่พบหน่วยงานที่ต้องการลบ');
        }
        if (!hash_equals($organization['code'], trim($confirmation))) {
            throw new DomainException('กรุณาพิมพ์รหัสหน่วยงานให้ตรงกับรายการเพื่อยืนยัน');
        }

        $query = $db->prepare('SELECT id FROM users WHERE cooperative_id = ? ORDER BY id FOR UPDATE');
        $query->execute([$organizationId]);
        $memberIds = $query->fetchAll(PDO::FETCH_COLUMN);
        if (in_array((int) $actor['id'], array_map('intval', $memberIds), true)) {
            throw new DomainException('บัญชี Admin ที่ใช้งานอยู่ผูกกับหน่วยงานนี้ กรุณาตรวจสอบการตั้งค่าบัญชี');
        }
        $query = $db->prepare('SELECT id FROM loan_applications WHERE cooperative_id = ? ORDER BY id FOR UPDATE');
        $query->execute([$organizationId]);
        $applicationIds = $query->fetchAll(PDO::FETCH_COLUMN);
        $query = $db->prepare('SELECT lc.id, lc.loan_application_id, a.cooperative_id AS application_organization_id
            FROM loan_contracts lc LEFT JOIN loan_applications a ON a.id = lc.loan_application_id
            WHERE lc.cooperative_id = ? ORDER BY lc.id FOR UPDATE');
        $query->execute([$organizationId]);
        $contracts = $query->fetchAll();

        $loanFiles = [];
        $contractsByApplication = [];
        foreach ($contracts as $contract) {
            if ($contract['loan_application_id'] === null) {
                $loanFiles = array_merge($loanFiles, loan_delete_records($db, null, (int) $contract['id'], $organizationId));
                continue;
            }
            if ((int) $contract['application_organization_id'] !== $organizationId) {
                throw new DomainException('พบสัญญาที่อ้างถึงคำขอกู้ต่างหน่วยงาน กรุณาตรวจสอบข้อมูลสัญญา');
            }
            $contractsByApplication[(int) $contract['loan_application_id']] = (int) $contract['id'];
        }
        foreach ($applicationIds as $applicationId) {
            $applicationId = (int) $applicationId;
            $loanFiles = array_merge($loanFiles, loan_delete_records($db, $applicationId, $contractsByApplication[$applicationId] ?? null, $organizationId));
        }

        $query = $db->prepare('SELECT stored_name FROM organization_documents WHERE cooperative_id = ? FOR UPDATE');
        $query->execute([$organizationId]);
        $organizationFiles = $query->fetchAll(PDO::FETCH_COLUMN);
        $organizationEntities = "(entity_type = 'cooperative' AND entity_id = ?)
            OR (entity_type = 'organization_document' AND entity_id IN (SELECT id FROM organization_documents WHERE cooperative_id = ?))";
        $db->prepare("DELETE FROM workflow_tasks WHERE cooperative_id = ? OR {$organizationEntities}")
            ->execute([$organizationId, $organizationId, $organizationId]);
        $db->prepare("DELETE FROM notifications WHERE {$organizationEntities}")->execute([$organizationId, $organizationId]);
        $db->prepare("UPDATE audit_logs a JOIN users u ON u.id = a.actor_user_id SET a.actor_user_id = NULL
            WHERE u.cooperative_id = ? AND ({$organizationEntities})")->execute([$organizationId, $organizationId, $organizationId]);
        $db->prepare('DELETE FROM organization_documents WHERE cooperative_id = ?')->execute([$organizationId]);
        $db->prepare('DELETE FROM organization_officer_assignments WHERE cooperative_id = ?')->execute([$organizationId]);
        $members = registry_delete_member_accounts($db, $organizationId, $memberIds);
        $db->prepare('DELETE FROM cooperatives WHERE id = ?')->execute([$organizationId]);

        $audit = $db->prepare("INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, old_values, new_values, ip_hash)
            VALUES (?, 'organization.admin_delete', 'cooperative', ?, ?, ?, ?)");
        $audit->execute([
            (int) $actor['id'], $organizationId,
            json_encode($organization, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            json_encode(['applications' => count($applicationIds), 'contracts' => count($contracts), 'member_accounts' => $members], JSON_THROW_ON_ERROR),
            hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''),
        ]);
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    $loanCleanup = loan_document_remove_stored_files($loanFiles);
    $organizationCleanup = system_reset_remove_files(system_reset_storage_path('organization'), $organizationFiles);
    return ['name' => $organization['name'], 'files_failed' => $loanCleanup['failed'] + $organizationCleanup['failed']];
}
