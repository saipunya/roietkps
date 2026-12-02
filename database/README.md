# ฐานข้อมูล RoietKPS

ระบบใช้ MySQL 5.7+ หรือ MariaDB 10.2+ แบบ InnoDB/utf8mb4 และรองรับ PHP 7.4 ให้นำเข้าไฟล์ตามลำดับและนำเข้าแต่ละไฟล์เพียงครั้งเดียว

1. `001_user_access.sql` — ผู้ใช้งาน บทบาท สิทธิ์ จังหวัด และทะเบียนหน่วยงาน
2. `002_registration_approval.sql` — สมัครสมาชิก การอนุมัติบัญชี และการจำกัดคำขอเข้าสู่ระบบ
3. `003_core_workflow.sql` — ข้อมูลหน่วยงาน เจ้าหน้าที่รับผิดชอบ คำขอกู้ เอกสาร การตรวจสอบ สัญญา การชำระ และประวัติการดำเนินการ
4. `004_provincial_office_registration.sql` — เพิ่มสำนักงานสหกรณ์จังหวัดร้อยเอ็ดในประเภทหน่วยงานของแบบฟอร์มสมัคร
5. `005_tracking_notifications.sql` — งานตามกระบวนการ กำหนดเวลา และศูนย์แจ้งเตือนภายในระบบ
6. `006_public_documents.sql` — คู่มือและเอกสารเผยแพร่สำหรับดาวน์โหลด
7. `007_public_document_pinning.sql` — การปักหมุดเอกสารสำคัญ
8. `008_loan_document_workflow.sql` — การส่ง แก้ไข และตรวจเอกสารประกอบคำขอกู้
9. `009_post_approval_tracking.sql` — การบันทึกผลติดตามหลังอนุมัติและสิทธิ์เมนูสัญญา/ติดตามหนี้
10. `010_provincial_director_and_positions.sql` — เพิ่มประเภทผู้ใช้สหกรณ์จังหวัดและตำแหน่งของผู้ใช้งาน
11. `011_remove_user_email.sql` — ยกเลิกการเก็บอีเมลในบัญชีผู้ใช้งาน
12. `012_record_corrections.sql` — รองรับการปลดล็อกคำขอและแก้ไขรายการรับชำระ/ติดตามโดยเก็บประวัติเดิม
13. `013_loan_repayment_due_date.sql` — เพิ่มวันครบกำหนดชำระในคำขอกู้และส่งต่อไปยังสัญญา
14. `014_loan_lifecycle_status.sql` — เพิ่มสิทธิ์ยกเลิก เหตุผลการยกเลิก และสถานะภาพรวมตั้งแต่เสนอขออนุมัติถึงเสร็จสิ้น
15. `015_loan_review_attachments.sql` เพิ่มไฟล์แนบในความเห็นของเจ้าหน้าที่เมื่อส่งคำขอกลับแก้ไข
16. `016_loan_conversations.sql` เพิ่มกระดานข้อความและไฟล์แนบแยกตามคู่ผู้สนทนาในแต่ละคำขอกู้
17. `017_approved_loan_document_archive.sql` เก็บเฉพาะเอกสารฉบับปัจจุบันหลังอนุมัติ และกำหนดการล้างไฟล์ฉบับที่ถูกแทนที่
18. `018_loan_document_drafts.sql` เพิ่มร่างข้อความและแยกไฟล์ที่ยังไม่ได้ส่งตรวจ
19. `019_loan_post_approval_documents.sql` เพิ่มไฟล์สัญญาและเอกสารประกอบหลังอนุมัติ
20. `020_promotion_director.sql` เพิ่มประเภทสมาชิก ผอ. กลุ่มส่งเสริม และรองรับคำขอสมัครจากสำนักงานสหกรณ์จังหวัด
21. `021_standalone_loan_contracts.sql` รองรับสัญญาที่เจ้าหน้าที่จังหวัดบันทึกจากทะเบียนสัญญาและไฟล์แนบของสัญญา

## บทบาท

| รหัส | บทบาท | ขอบเขต |
| --- | --- | --- |
| `system_admin` | Admin | จัดการบัญชี ข้อมูลอ้างอิง ปลดล็อก และตรวจประวัติ |
| `provincial_officer` | เจ้าหน้าที่จังหวัด | ตรวจและอนุมัติคำขอในจังหวัด จัดทำสัญญา และติดตามการชำระ |
| `provincial_director` | สหกรณ์จังหวัด | กำกับ ตรวจและอนุมัติคำขอ รวมถึงติดตามงานในจังหวัด |
| `promotion_officer` | เจ้าหน้าที่ส่งเสริม | ดูหน่วยงานที่ได้รับมอบหมาย ตรวจเอกสาร และให้ความเห็น |
| `promotion_director` | ผอ. กลุ่มส่งเสริม | ดูทะเบียนหน่วยงาน คำขอกู้ สัญญา การชำระ และรายงานในจังหวัดที่รับผิดชอบ |
| `cooperative_user` | สหกรณ์/กลุ่มเกษตรกร | จัดการข้อมูลตนเอง สร้างคำขอ อัปโหลดเอกสาร และติดตามสัญญา |
| `central_officer` | เจ้าหน้าที่ส่วนกลาง | ดูข้อมูลและรายงานทุกพื้นที่ |
| `applicant` | ผู้สมัครรออนุมัติ | ไม่มีสิทธิ์ข้อมูลจนกว่า Admin จะอนุมัติ |

หนึ่งหน่วยงานมีผู้ใช้งานและคำขอกู้ได้หลายรายการ แต่ละคำขอมีผู้ค้ำ เอกสาร ความเห็น และประวัติสถานะแยกกัน เมื่อจังหวัดอนุมัติ เจ้าหน้าที่จังหวัดนำเข้าสัญญาได้จาก **สัญญาเงินกู้ → นำเข้าสัญญาเงินกู้ → จากคำขอกู้ที่อนุมัติแล้ว** หรือแนบไฟล์สัญญาจากรายละเอียดคำขอ ระบบจะสร้างรายการติดตามสัญญาครั้งแรกใน `loan_contracts` เป็น **ยังไม่เบิกจ่าย** (`pending_disbursement`)

เจ้าหน้าที่จังหวัดและ Admin ใช้หน้าเดียวกันเพื่อนำเข้าสัญญาที่อนุมัติแล้วโดยตรง เจ้าหน้าที่จังหวัดเลือกหน่วยงานในจังหวัดที่รับผิดชอบ ส่วน Admin เลือกหน่วยงานได้ทุกจังหวัด สัญญาที่นำเข้าโดยตรงเริ่มที่ **ยังไม่เบิกจ่าย** และมี `loan_application_id` เป็น `NULL` เมื่อเบิกจ่ายเงินจริงแล้ว ให้กด **เบิกจ่ายแล้ว** ที่รายการสัญญาและบันทึกวันเวลาเบิกจ่าย เพื่อให้สัญญาเข้าสู่การติดตามชำระ

## กระบวนการหลัก

```text
สมัครสมาชิก → Admin อนุมัติและสร้าง/ผูกหน่วยงาน
             → หน่วยงานกรอกข้อมูลให้ครบ
             → สร้างคำขอกู้และผู้ค้ำ
             → เจ้าหน้าที่ส่งเสริมตรวจ/ส่งกลับแก้ไข
             → เจ้าหน้าที่จังหวัดตรวจและอนุมัติ
             → นำเข้าสัญญาเงินกู้ → บันทึกการเบิกจ่าย → ติดตามชำระ → ชำระครบ/เสร็จสิ้น → ปิดสัญญา
```

คำขอที่อนุมัติแล้วถูกล็อก การแก้ไขภายหลังต้องใช้สิทธิ์ `records.unlock` และบันทึกเหตุผลใน `audit_logs` ห้ามแก้ข้อมูลที่อนุมัติแล้วด้วย SQL โดยตรง

หน้ารายการแสดงสถานะภาพรวมจากทั้งคำขอและสัญญา ได้แก่ ฉบับร่าง, เสนอขออนุมัติ, ส่งกลับแก้ไข, อนุมัติ, เสร็จสิ้น, ยกเลิก และไม่อนุมัติ โดยยังเก็บสถานะขั้นตอนภายในแยกกัน คำขอยกเลิกได้ก่อนเกิดสัญญาตามสิทธิ์ ส่วนสัญญายกเลิกได้ก่อนเบิกจ่ายและต้องระบุเหตุผล เมื่อรับชำระครบ ระบบจะเปลี่ยนเป็น `completed` อัตโนมัติ

## ตารางสำคัญ

| ตาราง | หน้าที่ |
| --- | --- |
| `users`, `roles`, `permissions`, `role_permissions` | บัญชีและการควบคุมสิทธิ์ |
| `cooperatives` | สหกรณ์และกลุ่มเกษตรกร |
| `organization_officer_assignments` | ประวัติการมอบหมายเจ้าหน้าที่ส่งเสริม |
| `loan_applications` | คำขอกู้และสถานะการตรวจสอบ |
| `loan_guarantors` | ผู้ค้ำหลายคนต่อคำขอ |
| `organization_documents`, `loan_documents` | เอกสารระดับหน่วยงานและระดับคำขอ โดยคำขอเก็บ metadata ของฉบับที่ถูกแทนที่หลังอนุมัติ |
| `loan_document_reviews` | ประวัติผลการตรวจเอกสารประกอบคำขอแต่ละฉบับ |
| `loan_reviews` | ความเห็นและผลการตรวจแต่ละรอบ |
| `loan_review_attachments` | ไฟล์แนบในความเห็นที่ส่งกลับแก้ไข |
| `loan_messages`, `loan_message_attachments` | กระดานข้อความและไฟล์แนบของคำขอกู้ |
| `loan_contracts` | ทะเบียนสัญญาเงินกู้ รวมถึงสัญญาที่เจ้าหน้าที่จังหวัดบันทึกโดยตรง |
| `loan_contract_documents` | ไฟล์แนบของสัญญาที่เจ้าหน้าที่จังหวัดบันทึกโดยตรง |
| `loan_post_approval_documents` | ไฟล์สัญญาและเอกสารประกอบที่จังหวัดแนบหลังอนุมัติ |
| `repayment_schedules`, `repayments` | ตารางชำระและรายการรับชำระ |
| `contract_follow_ups` | ประวัติการโทร หนังสือ อีเมล หรือลงพื้นที่ติดตามสัญญา |
| `audit_logs` | ประวัติการเปลี่ยนแปลงข้อมูลสำคัญ |
| `workflow_tasks`, `notification_rules` | งาน ผู้รับผิดชอบ กำหนดเวลา และกติกาการติดตาม |
| `notifications`, `notification_deliveries` | การแจ้งเตือนและสถานะการส่งแต่ละช่องทาง |
| `public_documents` | คู่มือ แบบฟอร์ม และเอกสารเผยแพร่สำหรับดาวน์โหลด |

## การนำเข้า

```sh
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/001_user_access.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/002_registration_approval.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/003_core_workflow.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/004_provincial_office_registration.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/005_tracking_notifications.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/006_public_documents.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/007_public_document_pinning.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/008_loan_document_workflow.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/009_post_approval_tracking.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/010_provincial_director_and_positions.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/011_remove_user_email.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/012_record_corrections.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/013_loan_repayment_due_date.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/014_loan_lifecycle_status.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/015_loan_review_attachments.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/016_loan_conversations.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/017_approved_loan_document_archive.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/018_loan_document_drafts.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/019_loan_post_approval_documents.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/020_promotion_director.sql
mysql --default-character-set=utf8mb4 -h localhost -u roietkps_user -p roietkps_db < database/021_standalone_loan_contracts.sql
```

ตรวจสอบการติดตั้งส่วนติดตามได้ด้วย:

```sql
SELECT code, name, data_scope FROM roles ORDER BY id;
SELECT COUNT(*) FROM permissions;
SHOW TABLES LIKE 'contract_follow_ups';
SHOW TABLES;
```

รหัสผ่านผู้ใช้งานเว็บต้องเก็บด้วย `password_hash()` เท่านั้น ห้ามเก็บรหัสผ่านจริงในฐานข้อมูล ไฟล์ SQL session หรือ log

## การทดสอบ

การทดสอบ schema เดิมใช้ฐานข้อมูลที่ชื่อขึ้นต้นด้วย `roietkps_test_` เท่านั้น:

```sh
TEST_DB_DSN='mysql:host=127.0.0.1;dbname=roietkps_test_access;charset=utf8mb4' \
TEST_DB_USER='test_user' php tests/user_access_schema_test.php

TEST_DB_DSN='mysql:host=127.0.0.1;dbname=roietkps_test_lifecycle;charset=utf8mb4' \
TEST_DB_USER='test_user' php tests/loan_lifecycle_status_test.php
```

กระบวนการใน migration 003 ผ่านการทดสอบด้วย PHP 7.4 และ MariaDB ตั้งแต่สมัครและอนุมัติบัญชี สร้างหน่วยงาน สร้างคำขอพร้อมผู้ค้ำหลายคน ส่งตรวจสองระดับ อนุมัติ และสร้างรายการรอจัดทำสัญญา

## การประมวลผลแจ้งเตือนตามกำหนดเวลา

ระบบจะตรวจงานเมื่อผู้ใช้เข้าสู่ระบบ และสามารถตั้ง Cron ให้ตรวจทุก 15 นาทีเพื่อสร้างการแจ้งเตือนล่วงหน้า/เกินกำหนดได้:

```sh
*/15 * * * * /usr/bin/php /path/to/roietkps/tools/run-notifications.php
```

ให้ปรับ path ของ PHP และโครงการตามค่าจริงบนโฮสต์ คำสั่งนี้ไม่ต้องเปิดผ่านเว็บไซต์ คำสั่งเดียวกันจะล้างไฟล์เอกสารคำขอฉบับที่ถูกแทนที่หลังคำขออนุมัติและพ้นระยะพัก 180 วัน โดยเก็บ metadata และ hash ไว้ในฐานข้อมูลเสมอ กำหนด `LOAN_DOCUMENT_ARCHIVE_DAYS` เป็นจำนวนวันที่ต้องการได้

## การล้างข้อมูลทดสอบ

เมื่อคำขอกู้หรือสัญญาถูกยกเลิก ระบบจะแสดงรายการและประวัติของคำขอนั้นเฉพาะในบัญชี Admin

หากต้องการลบคำขอกู้ทดสอบทีละรายการ ให้ Admin เปิดคำขอในเมนู **ทะเบียนเงินกู้** แล้วเลือก **ลบคำขอกู้ทดสอบ** ระบุเหตุผลและพิมพ์เลขที่คำขอเพื่อยืนยัน ระบบจะลบคำขอ รวมถึงเอกสาร ผลตรวจ ข้อความ สัญญา การชำระ และงานติดตามที่เกี่ยวข้อง พร้อมบันทึกการลบใน `audit_logs`

เมื่อเข้าสู่ระบบด้วยบัญชี Admin แล้ว ให้เปิด `/reset-system.php` โดยพิมพ์ URL โดยตรง ระบบจะให้ยืนยันรหัสผ่านปัจจุบันและข้อความ `RESET ROIETKPS` ก่อนล้างข้อมูล คำสั่งนี้จะเก็บบัญชี Admin ที่กำลังใช้งาน บทบาท สิทธิ์ จังหวัด และกฎการแจ้งเตือนไว้ แต่จะลบผู้ใช้อื่น หน่วยงาน คำขอกู้ สัญญา เอกสาร ไฟล์อัปโหลด การแจ้งเตือน และประวัติการทดสอบทั้งหมด
