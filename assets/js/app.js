'use strict';

(function () {
  document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) return;
    button.hidden = false;
    button.addEventListener('click', function () {
      const reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      button.setAttribute('aria-label', reveal ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
      button.setAttribute('aria-pressed', String(reveal));
    });
  });
  const organizationType = document.getElementById('organizationType');
  const provincialRegistrationRoleField = document.getElementById('provincialRegistrationRoleField');
  if (organizationType && provincialRegistrationRoleField) {
    const role = document.getElementById('provincialRegistrationRole');
    function updateRegistrationRole() {
      const isProvincialOffice = organizationType.value === 'provincial_office';
      provincialRegistrationRoleField.hidden = !isProvincialOffice;
      role.disabled = !isProvincialOffice;
    }
    organizationType.addEventListener('change', updateRegistrationRole);
    updateRegistrationRole();
  }
  const approvalRole = document.getElementById('approvalRole');
  if (approvalRole) {
    const province = document.getElementById('approvalProvince');
    const cooperative = document.getElementById('approvalCooperative');
    function updateApprovalScope() {
      const needsProvince = approvalRole.value !== 'central_officer';
      const needsCooperative = approvalRole.value === 'cooperative_user';
      document.getElementById('approvalProvinceField').hidden = !needsProvince;
      document.getElementById('approvalCooperativeField').hidden = !needsCooperative;
      province.disabled = !needsProvince;
      province.required = needsProvince;
      cooperative.disabled = !needsCooperative;
      cooperative.required = needsCooperative;
      Array.from(cooperative.options).forEach(function (option) {
        const available = !option.value || option.value === 'new' || option.dataset.province === province.value;
        option.hidden = !available;
        option.disabled = !available;
        if (!available && option.selected) cooperative.value = '';
      });
    }
    approvalRole.addEventListener('change', updateApprovalScope);
    province.addEventListener('change', updateApprovalScope);
    cooperative.addEventListener('change', function () {
      const selectedValue = cooperative.value;
      const selectedOption = cooperative.selectedOptions[0];
      if (selectedOption && selectedOption.dataset.province && province.value !== selectedOption.dataset.province) {
        province.value = selectedOption.dataset.province;
        updateApprovalScope();
        cooperative.value = selectedValue;
      }
    });
    updateApprovalScope();
  }
  const managedRole = document.getElementById('managedRole');
  if (managedRole) {
    const managedProvince = document.getElementById('managedProvince');
    const managedCooperative = document.getElementById('managedCooperative');
    const managedProvinceField = document.getElementById('managedProvinceField');
    const managedCooperativeField = document.getElementById('managedCooperativeField');
    function updateManagedScope() {
      const needsProvince = managedRole.value !== 'central_officer';
      const needsCooperative = managedRole.value === 'cooperative_user';
      managedProvinceField.hidden = !needsProvince;
      managedCooperativeField.hidden = !needsCooperative;
      managedProvince.disabled = !needsProvince;
      managedProvince.required = needsProvince;
      managedCooperative.disabled = !needsCooperative;
      managedCooperative.required = needsCooperative;
      Array.from(managedCooperative.options).forEach(function (option) {
        const available = !option.value || option.dataset.province === managedProvince.value;
        option.hidden = !available;
        option.disabled = !available;
        if (!available && option.selected) managedCooperative.value = '';
      });
    }
    managedRole.addEventListener('change', updateManagedScope);
    managedProvince.addEventListener('change', updateManagedScope);
    managedCooperative.addEventListener('change', function () {
      const selectedValue = managedCooperative.value;
      const selectedOption = managedCooperative.selectedOptions[0];
      if (selectedOption && selectedOption.dataset.province && managedProvince.value !== selectedOption.dataset.province) {
        managedProvince.value = selectedOption.dataset.province;
        updateManagedScope();
        managedCooperative.value = selectedValue;
      }
    });
    updateManagedScope();
  }
  const createdRole = document.getElementById('createdRole');
  if (createdRole) {
    const createdCooperative = document.getElementById('createdCooperative');
    const createdCooperativeField = document.getElementById('createdCooperativeField');
    function updateCreatedScope() {
      const needsCooperative = createdRole.value === 'cooperative_user';
      createdCooperativeField.hidden = !needsCooperative;
      createdCooperative.disabled = !needsCooperative;
      createdCooperative.required = needsCooperative;
    }
    createdRole.addEventListener('change', updateCreatedScope);
    updateCreatedScope();
  }
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
  const passwordInput = document.getElementById('loginPassword');
  const passwordToggle = document.getElementById('passwordToggle');
  if (passwordInput && passwordToggle) {
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', function () {
      const showPassword = passwordInput.type === 'password';
      passwordInput.type = showPassword ? 'text' : 'password';
      passwordToggle.setAttribute('aria-label', showPassword ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน');
      passwordToggle.setAttribute('aria-pressed', String(showPassword));
      passwordToggle.querySelector('[data-password-show]').hidden = showPassword;
      passwordToggle.querySelector('[data-password-hide]').hidden = !showPassword;
    });
  }

  const invalidLoginField = document.querySelector('.auth-page .auth-form [aria-invalid="true"]');
  if (invalidLoginField) invalidLoginField.focus();

  const loginModal = document.getElementById('loginModal');
  if (loginModal && typeof bootstrap !== 'undefined') {
    loginModal.addEventListener('shown.bs.modal', function () {
      const target = loginModal.querySelector('[aria-invalid="true"], #modalLoginUsername');
      if (target) target.focus();
    });
    if (loginModal.dataset.autoOpen === 'true') {
      bootstrap.Modal.getOrCreateInstance(loginModal).show();
    }
  }

  const guarantorList = document.getElementById('guarantorList');
  const guarantorTemplate = document.getElementById('guarantorTemplate');
  const addGuarantor = document.querySelector('[data-add-guarantor]');
  if (guarantorList && guarantorTemplate && addGuarantor) {
    addGuarantor.addEventListener('click', function () {
      guarantorList.append(guarantorTemplate.content.cloneNode(true));
      const rows = guarantorList.querySelectorAll('[data-guarantor-row]');
      const input = rows[rows.length - 1].querySelector('input');
      if (input) input.focus();
    });
    guarantorList.addEventListener('click', function (event) {
      const remove = event.target.closest('[data-remove-guarantor]');
      if (!remove) return;
      const row = remove.closest('[data-guarantor-row]');
      if (row) row.remove();
    });
  }

  const loanFileInput = document.querySelector('#loanDocumentFile[data-max-files]');
  if (loanFileInput) {
    const summary = document.getElementById('loanDocumentFileCount');
    const titleField = document.getElementById('loanDocumentTitleField');
    const titleInput = document.getElementById('loanDocumentTitle');
    const fileCount = loanFileInput.form.elements.document_file_count;
    function updateLoanFileSelection() {
      const files = Array.from(loanFileInput.files);
      const total = files.reduce((bytes, file) => bytes + file.size, 0);
      const maxFiles = Number(loanFileInput.dataset.maxFiles);
      let error = '';
      if (files.length > maxFiles) {
        error = 'เลือกได้ไม่เกิน ' + maxFiles + ' ไฟล์ต่อครั้ง กรุณาเลือกไฟล์ใหม่';
      } else if (files.some(file => file.size < 1 || file.size > Number(loanFileInput.dataset.maxFileSize))) {
        error = 'มีไฟล์ว่างหรือไฟล์ขนาดเกินกำหนด กรุณาตรวจขนาดและเลือกไฟล์ใหม่';
      } else if (total > Number(loanFileInput.dataset.maxTotalSize)) {
        error = 'ขนาดไฟล์รวมเกินกำหนด กรุณาแบ่งอัปโหลดเป็นชุดเล็กลง';
      }
      fileCount.value = String(files.length);
      titleField.hidden = files.length > 1;
      titleInput.disabled = files.length > 1;
      loanFileInput.setCustomValidity(error);
      summary.classList.toggle('text-danger', Boolean(error));
      summary.textContent = error || (files.length ? 'เลือกแล้ว ' + files.length + ' ไฟล์' : '');
    }
    loanFileInput.addEventListener('change', updateLoanFileSelection);
    updateLoanFileSelection();
  }

  const loanOrganization = document.getElementById('loanOrganization');
  const loanOfficer = document.getElementById('loanOfficer');
  if (loanOrganization && loanOfficer) {
    function filterLoanOfficers() {
      const organization = loanOrganization.selectedOptions[0];
      const province = organization ? organization.dataset.province || '' : '';
      Array.from(loanOfficer.options).forEach(function (option) {
        const available = !option.value || (province !== '' && option.dataset.province === province);
        option.hidden = !available;
        option.disabled = !available;
        if (!available && option.selected) loanOfficer.value = '';
      });
    }
    loanOrganization.addEventListener('change', filterLoanOfficers);
    filterLoanOfficers();
  }

  const paymentSchedule = document.querySelector('[data-payment-schedule]');
  if (paymentSchedule) {
    const principalInput = document.querySelector('[data-payment-principal]');
    const interestInput = document.querySelector('[data-payment-interest]');
    const penaltyInput = document.querySelector('[data-payment-penalty]');
    paymentSchedule.addEventListener('change', function () {
      const selected = paymentSchedule.selectedOptions[0];
      if (!selected || !selected.value) return;
      if (principalInput) principalInput.value = Number(selected.dataset.principal || 0).toFixed(2);
      if (interestInput) interestInput.value = Number(selected.dataset.interest || 0).toFixed(2);
      if (penaltyInput) penaltyInput.value = Number(selected.dataset.penalty || 0).toFixed(2);
    });
  }

  const contractStatus = document.getElementById('contractStatus');
  const contractCancellationField = document.getElementById('contractCancellationField');
  const contractCancellationReason = document.getElementById('contractCancellationReason');
  if (contractStatus && contractCancellationField && contractCancellationReason) {
    function updateContractCancellation() {
      const cancelling = contractStatus.value === 'cancelled';
      contractCancellationField.hidden = !cancelling;
      contractCancellationReason.disabled = !cancelling;
      contractCancellationReason.required = cancelling;
    }
    contractStatus.addEventListener('change', updateContractCancellation);
    contractStatus.form.addEventListener('submit', function (event) {
      if (contractStatus.value === 'cancelled' && !window.confirm('ยืนยันการยกเลิกสัญญานี้? การดำเนินการนี้ย้อนกลับผ่านหน้าระบบไม่ได้')) {
        event.preventDefault();
      }
    });
    updateContractCancellation();
  }

  const table = document.getElementById('recordsTable');
  const search = document.getElementById('recordSearch');
  const status = document.getElementById('statusFilter');

  if (table && search && status) {
    const rows = Array.from(table.querySelectorAll('tbody [data-record]'));
    const count = document.getElementById('resultCount');
    const empty = document.getElementById('emptyState');
    const reset = document.getElementById('resetFilters');

    function filterRecords() {
      const query = search.value.trim().normalize('NFC').toLocaleLowerCase('th');
      let visibleCount = 0;
      rows.forEach(function (row) {
        const text = row.textContent.normalize('NFC').toLocaleLowerCase('th');
        const matchesStatus = status.value === '' || status.value === row.dataset.status || status.value === row.dataset.workflowStatus;
        row.hidden = !text.includes(query) || !matchesStatus;
        if (!row.hidden) visibleCount += 1;
      });
      count.textContent = 'แสดง ' + visibleCount + ' จาก ' + rows.length + ' รายการ';
      empty.hidden = visibleCount > 0;
      reset.hidden = query === '' && status.value === '';
      document.querySelectorAll('[data-export-table]').forEach(function (button) {
        button.disabled = visibleCount === 0;
      });
    }

    function resetFilters() {
      search.value = '';
      status.value = '';
      filterRecords();
      search.focus();
    }

    search.addEventListener('input', filterRecords);
    status.addEventListener('change', filterRecords);
    reset.addEventListener('click', resetFilters);
    document.querySelectorAll('[data-reset-filters]').forEach(function (button) {
      button.addEventListener('click', resetFilters);
    });
    filterRecords();
  }

  const modal = document.getElementById('recordModal');
  if (modal) {
    modal.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      if (!button || !button.dataset.details) return;
      const details = JSON.parse(button.dataset.details);
      const list = document.getElementById('recordDetails');
      list.replaceChildren();
      Object.entries(details).forEach(function (entry) {
        const label = document.createElement('dt');
        const value = document.createElement('dd');
        label.textContent = entry[0];
        value.textContent = entry[1];
        list.append(label, value);
      });
    });
  }

  // Quote CSV cells and neutralize spreadsheet formulas before exporting.
  function csvCell(value) {
    let text = value.replace(/\s+/g, ' ').trim();
    if (/^[=+@-]/.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
  }

  document.querySelectorAll('[data-export-table]').forEach(function (button) {
    button.addEventListener('click', function () {
      const target = document.getElementById(button.dataset.exportTable);
      if (!target) return;
      const rows = Array.from(target.querySelectorAll('tr')).filter(function (row) { return !row.hidden; });
      const lines = rows.map(function (row) {
        return Array.from(row.querySelectorAll('th:not([data-no-export]), td:not([data-no-export])')).map(function (cell) {
          const copy = cell.cloneNode(true);
          copy.querySelectorAll('.mobile-unit').forEach(function (unit) { unit.remove(); });
          return csvCell(Array.from(copy.childNodes).map(function (node) { return node.textContent; }).join(' '));
        }).join(',');
      });
      const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = button.dataset.exportName;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      document.getElementById('appMessage').textContent = 'ส่งออกข้อมูล CSV แล้ว';
    });
  });
})();
