/**
 * Admin Portal Controller
 * Handles all Admin pages via body[data-page] routing.
 */

document.addEventListener('DOMContentLoaded', async () => {
  const user = await DSS.requireAuth('admin');
  if (!user) return;

  const page = document.body.dataset.page;
  const handlers = {
    dashboard: initDashboard,
    students: initStudentsList,
    'add-student': initAddStudent,
    'edit-student': initEditStudent,
    subjects: initSubjects,
    grades: initGrades,
    specializations: initSpecializations,
    criteria: initCriteria,
    evaluations: initEvaluations,
    results: initAdminResults,
  };

  if (handlers[page]) {
    await handlers[page]();
  }
});

/* --------------------------------------------------------------------------
   1. Admin Dashboard
   -------------------------------------------------------------------------- */
let adminDistChart = null;

async function initDashboard() {
  const alertBox = 'dashboardAlert';
  try {
    const res = await DSS.apiFetch('admin/dashboard_stats.php');
    const s = res.stats;

    document.getElementById('statStudents').textContent = s.total_students;
    document.getElementById('statSpecializations').textContent = s.total_specializations;
    document.getElementById('statSubjects').textContent = s.total_subjects;
    document.getElementById('statEvaluations').textContent = `${s.completed_evaluations} / ${s.expected_evaluations}`;
    document.getElementById('statCriteriaCount').textContent = s.total_criteria;
    document.getElementById('statWeightSum').textContent = Number(s.criteria_weight_sum).toFixed(2);
    document.getElementById('statGradesCount').textContent = s.total_grades;
    document.getElementById('statResultsStudents').textContent = s.students_with_results;

    // Recent students table
    const recentBody = document.getElementById('recentStudentsBody');
    if (!res.recent_students || res.recent_students.length === 0) {
      recentBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">No students registered yet.</td></tr>';
    } else {
      recentBody.innerHTML = res.recent_students.map((st) => `
        <tr>
          <td class="fw-semibold">${DSS.escapeHtml(st.student_code)}</td>
          <td>${DSS.escapeHtml(st.full_name)}</td>
          <td>${DSS.escapeHtml(st.department)}</td>
          <td>${DSS.escapeHtml(st.academic_year)}</td>
          <td>
            <span class="badge ${Number(st.is_active) === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">
              ${Number(st.is_active) === 1 ? 'Active' : 'Inactive'}
            </span>
          </td>
        </tr>
      `).join('');
    }

    // Distribution chart
    const dist = res.recommendation_distribution || [];
    const canvas = document.getElementById('adminDistChart');
    if (canvas && typeof Chart !== 'undefined') {
      if (adminDistChart) adminDistChart.destroy();
      adminDistChart = new Chart(canvas, {
        type: 'bar',
        data: {
          labels: dist.map((d) => `${d.code}: ${d.name}`),
          datasets: [{
            label: 'Recommended Students',
            data: dist.map((d) => Number(d.recommended_count)),
            backgroundColor: ['#1d4ed8', '#0d9488', '#d97706', '#6366f1', '#ec4899'],
            borderRadius: 6,
          }],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            y: { beginAtZero: true, ticks: { precision: 0 } },
          },
        },
      });
    }
  } catch (err) {
    DSS.showAlert(alertBox, err.message || 'Failed to load dashboard statistics.', 'danger');
  }

  const batchBtn = document.getElementById('runBatchWsmBtn');
  if (batchBtn) {
    batchBtn.addEventListener('click', async () => {
      batchBtn.disabled = true;
      batchBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Calculating...';
      try {
        const res = await DSS.apiFetch('wsm/calculate.php', {
          method: 'POST',
          body: { mode: 'all' },
        });
        DSS.showToast(res.message, 'success');
        await initDashboard();
      } catch (err) {
        DSS.showAlert(alertBox, err.message, 'danger');
      } finally {
        batchBtn.disabled = false;
        batchBtn.innerHTML = '<i class="bi bi-cpu me-1"></i>Calculate WSM for All Students';
      }
    });
  }
}

/* --------------------------------------------------------------------------
   2. Students List (Search, Filter, Delete)
   -------------------------------------------------------------------------- */
async function initStudentsList() {
  const searchInput = document.getElementById('studentSearch');
  const deptFilter = document.getElementById('departmentFilter');
  const yearFilter = document.getElementById('yearFilter');
  const statusFilter = document.getElementById('statusFilter');
  const tbody = document.getElementById('studentsTableBody');

  async function loadStudents() {
    tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Loading students...</td></tr>';
    try {
      const params = new URLSearchParams({
        search: searchInput.value.trim(),
        department: deptFilter.value,
        academic_year: yearFilter.value,
        status: statusFilter.value,
      });
      const res = await DSS.apiFetch(`admin/get_students.php?${params.toString()}`);

      // Populate filter dropdowns once if empty
      if (deptFilter.options.length <= 1 && res.departments) {
        res.departments.forEach((d) => {
          deptFilter.insertAdjacentHTML('beforeend', `<option value="${DSS.escapeHtml(d)}">${DSS.escapeHtml(d)}</option>`);
        });
      }
      if (yearFilter.options.length <= 1 && res.years) {
        res.years.forEach((y) => {
          yearFilter.insertAdjacentHTML('beforeend', `<option value="${DSS.escapeHtml(y)}">${DSS.escapeHtml(y)}</option>`);
        });
      }

      if (!res.students || res.students.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">No students match the current criteria.</td></tr>';
        return;
      }

      tbody.innerHTML = res.students.map((st) => `
        <tr>
          <td class="fw-semibold">${DSS.escapeHtml(st.student_code)}</td>
          <td>
            <div class="fw-medium">${DSS.escapeHtml(st.full_name)}</div>
            <div class="small text-muted">${DSS.escapeHtml(st.email)}</div>
          </td>
          <td>${DSS.escapeHtml(st.department)}</td>
          <td>${DSS.escapeHtml(st.academic_year)}</td>
          <td>${st.gpa !== null ? `<span class="fw-semibold">${DSS.formatScore(st.gpa)}</span> / 20` : '<span class="text-muted">No grades</span>'}</td>
          <td><span class="badge bg-light text-dark border">${Number(st.grade_count)}</span></td>
          <td>
            <span class="badge ${Number(st.is_active) === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">
              ${Number(st.is_active) === 1 ? 'Active' : 'Inactive'}
            </span>
          </td>
          <td class="text-end text-nowrap">
            <a href="grades.html?student_id=${Number(st.id)}" class="btn btn-sm btn-outline-primary me-1" title="Manage Grades">
              <i class="bi bi-journal-check"></i>
            </a>
            <a href="edit-student.html?id=${Number(st.id)}" class="btn btn-sm btn-outline-secondary me-1" title="Edit Student">
              <i class="bi bi-pencil"></i>
            </a>
            <button type="button" class="btn btn-sm btn-outline-danger delete-student-btn" data-id="${Number(st.id)}" data-name="${DSS.escapeHtml(st.full_name)}" title="Delete Student">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.delete-student-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = Number(btn.dataset.id);
          const name = btn.dataset.name;
          const confirmed = await DSS.confirmAction(
            'Delete Student Account',
            `Are you sure you want to permanently delete "${name}" and all of their grades and DSS results? This action cannot be undone.`
          );
          if (!confirmed) return;

          try {
            const delRes = await DSS.apiFetch('admin/delete_student.php', {
              method: 'POST',
              body: { id },
            });
            DSS.showToast(delRes.message, 'success');
            await loadStudents();
          } catch (err) {
            DSS.showAlert('studentsAlert', err.message, 'danger');
          }
        });
      });
    } catch (err) {
      DSS.showAlert('studentsAlert', err.message, 'danger');
      tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-danger">Failed to load students.</td></tr>';
    }
  }

  let debounce;
  searchInput.addEventListener('input', () => {
    clearTimeout(debounce);
    debounce = setTimeout(loadStudents, 250);
  });
  deptFilter.addEventListener('change', loadStudents);
  yearFilter.addEventListener('change', loadStudents);
  statusFilter.addEventListener('change', loadStudents);

  document.getElementById('resetFiltersBtn').addEventListener('click', () => {
    searchInput.value = '';
    deptFilter.value = '';
    yearFilter.value = '';
    statusFilter.value = '';
    loadStudents();
  });

  await loadStudents();
}

/* --------------------------------------------------------------------------
   3. Add Student
   -------------------------------------------------------------------------- */
async function initAddStudent() {
  const form = document.getElementById('addStudentForm');
  const genBtn = document.getElementById('generatePasswordBtn');
  const pwdInput = document.getElementById('password');

  if (genBtn && pwdInput) {
    genBtn.addEventListener('click', () => {
      const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$';
      let pwd = '';
      const arr = new Uint32Array(12);
      crypto.getRandomValues(arr);
      for (let i = 0; i < arr.length; i++) {
        pwd += chars[arr[i] % chars.length];
      }
      pwdInput.type = 'text';
      pwdInput.value = pwd;
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    DSS.showAlert('addStudentAlert', '');

    const payload = {
      student_code: document.getElementById('studentCode').value.trim(),
      full_name: document.getElementById('fullName').value.trim(),
      email: document.getElementById('email').value.trim(),
      academic_year: document.getElementById('academicYear').value.trim(),
      department: document.getElementById('department').value.trim(),
      password: pwdInput.value,
    };

    if (payload.password.length < 8) {
      DSS.showAlert('addStudentAlert', 'Initial password must be at least 8 characters long.', 'warning');
      return;
    }

    const btn = document.getElementById('submitStudentBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creating...';

    try {
      const res = await DSS.apiFetch('admin/add_student.php', {
        method: 'POST',
        body: payload,
      });
      DSS.showAlert('addStudentAlert', `${res.message} Redirecting to student list...`, 'success');
      form.reset();
      setTimeout(() => {
        window.location.href = 'students.html';
      }, 1200);
    } catch (err) {
      DSS.showAlert('addStudentAlert', err.message, 'danger');
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-person-plus me-1"></i>Create Student Account';
    }
  });
}

/* --------------------------------------------------------------------------
   4. Edit Student
   -------------------------------------------------------------------------- */
async function initEditStudent() {
  const params = new URLSearchParams(window.location.search);
  const studentId = Number(params.get('id'));
  const form = document.getElementById('editStudentForm');

  if (!studentId || studentId <= 0) {
    DSS.showAlert('editStudentAlert', 'No student ID specified in the URL.', 'danger');
    form.classList.add('d-none');
    return;
  }

  try {
    const res = await DSS.apiFetch(`admin/get_students.php?id=${studentId}`);
    const st = res.student;
    document.getElementById('studentCode').value = st.student_code;
    document.getElementById('fullName').value = st.full_name;
    document.getElementById('email').value = st.email;
    document.getElementById('academicYear').value = st.academic_year;
    document.getElementById('department').value = st.department;
    document.getElementById('isActive').value = String(st.is_active);
    document.getElementById('manageGradesLink').href = `grades.html?student_id=${studentId}`;
  } catch (err) {
    DSS.showAlert('editStudentAlert', err.message, 'danger');
    form.classList.add('d-none');
    return;
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    DSS.showAlert('editStudentAlert', '');

    const newPwd = document.getElementById('newPassword').value;
    if (newPwd !== '' && newPwd.length < 8) {
      DSS.showAlert('editStudentAlert', 'New password must be at least 8 characters long.', 'warning');
      return;
    }

    const payload = {
      id: studentId,
      student_code: document.getElementById('studentCode').value.trim(),
      full_name: document.getElementById('fullName').value.trim(),
      email: document.getElementById('email').value.trim(),
      academic_year: document.getElementById('academicYear').value.trim(),
      department: document.getElementById('department').value.trim(),
      is_active: Number(document.getElementById('isActive').value),
      password: newPwd,
    };

    const btn = document.getElementById('saveStudentBtn');
    btn.disabled = true;
    try {
      const res = await DSS.apiFetch('admin/update_student.php', {
        method: 'POST',
        body: payload,
      });
      DSS.showToast(res.message, 'success');
      DSS.showAlert('editStudentAlert', res.message, 'success');
      document.getElementById('newPassword').value = '';
    } catch (err) {
      DSS.showAlert('editStudentAlert', err.message, 'danger');
    } finally {
      btn.disabled = false;
    }
  });
}

/* --------------------------------------------------------------------------
   5. Subjects Management
   -------------------------------------------------------------------------- */
async function initSubjects() {
  const form = document.getElementById('subjectForm');
  const tbody = document.getElementById('subjectsTableBody');
  const modalEl = document.getElementById('subjectModal');
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

  async function loadSubjects() {
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Loading subjects...</td></tr>';
    try {
      const res = await DSS.apiFetch('admin/manage_subjects.php');
      if (!res.subjects || res.subjects.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No academic subjects added yet.</td></tr>';
        return;
      }

      tbody.innerHTML = res.subjects.map((sub) => `
        <tr>
          <td class="fw-semibold">${DSS.escapeHtml(sub.code)}</td>
          <td>
            <div class="fw-medium">${DSS.escapeHtml(sub.name)}</div>
            <div class="small text-muted">${DSS.escapeHtml(sub.description || '')}</div>
          </td>
          <td><span class="badge bg-info-subtle text-info-emphasis">${DSS.escapeHtml(sub.category)}</span></td>
          <td>${DSS.formatScore(sub.coefficient, 2)}</td>
          <td>${Number(sub.grade_entries)}</td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary me-1 edit-sub-btn" data-sub='${DSS.escapeHtml(JSON.stringify(sub))}'>
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger del-sub-btn" data-id="${Number(sub.id)}" data-name="${DSS.escapeHtml(sub.name)}">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.edit-sub-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const sub = JSON.parse(btn.dataset.sub);
          document.getElementById('subjectModalTitle').textContent = 'Edit Academic Subject';
          document.getElementById('subjectId').value = sub.id;
          document.getElementById('subjectCode').value = sub.code;
          document.getElementById('subjectName').value = sub.name;
          document.getElementById('subjectCategory').value = sub.category;
          document.getElementById('subjectCoeff').value = sub.coefficient;
          document.getElementById('subjectDesc').value = sub.description || '';
          modal.show();
        });
      });

      tbody.querySelectorAll('.del-sub-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const confirmed = await DSS.confirmAction(
            'Delete Academic Subject',
            `Delete "${btn.dataset.name}"? All student grades for this subject will also be removed.`
          );
          if (!confirmed) return;
          try {
            const resDel = await DSS.apiFetch('admin/manage_subjects.php', {
              method: 'POST',
              body: { action: 'delete', id: Number(btn.dataset.id) },
            });
            DSS.showToast(resDel.message, 'success');
            await loadSubjects();
          } catch (err) {
            DSS.showAlert('subjectsAlert', err.message, 'danger');
          }
        });
      });
    } catch (err) {
      DSS.showAlert('subjectsAlert', err.message, 'danger');
    }
  }

  document.getElementById('newSubjectBtn').addEventListener('click', () => {
    form.reset();
    document.getElementById('subjectId').value = '';
    document.getElementById('subjectCoeff').value = '2.00';
    document.getElementById('subjectModalTitle').textContent = 'Add Academic Subject';
    modal.show();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('subjectId').value;
    const payload = {
      action: id ? 'update' : 'create',
      id: id ? Number(id) : undefined,
      code: document.getElementById('subjectCode').value.trim(),
      name: document.getElementById('subjectName').value.trim(),
      category: document.getElementById('subjectCategory').value.trim(),
      coefficient: document.getElementById('subjectCoeff').value,
      description: document.getElementById('subjectDesc').value.trim(),
    };
    try {
      const res = await DSS.apiFetch('admin/manage_subjects.php', { method: 'POST', body: payload });
      modal.hide();
      DSS.showToast(res.message, 'success');
      await loadSubjects();
    } catch (err) {
      DSS.showAlert('subjectModalAlert', err.message, 'danger');
    }
  });

  await loadSubjects();
}

/* --------------------------------------------------------------------------
   6. Student Grade Management
   -------------------------------------------------------------------------- */
async function initGrades() {
  const studentSelect = document.getElementById('gradeStudentSelect');
  const subjectSelect = document.getElementById('gradeSubjectSelect');
  const gradePanel = document.getElementById('studentGradesPanel');
  const tbody = document.getElementById('gradesTableBody');
  const addForm = document.getElementById('addGradeForm');
  const editModalEl = document.getElementById('editGradeModal');
  const editModal = bootstrap.Modal.getOrCreateInstance(editModalEl);
  const editForm = document.getElementById('editGradeForm');

  let currentStudentId = Number(new URLSearchParams(window.location.search).get('student_id')) || 0;

  try {
    const stRes = await DSS.apiFetch('admin/get_students.php');
    studentSelect.innerHTML = '<option value="">-- Select a Student --</option>';
    (stRes.students || []).forEach((st) => {
      studentSelect.insertAdjacentHTML(
        'beforeend',
        `<option value="${Number(st.id)}">${DSS.escapeHtml(st.student_code)} — ${DSS.escapeHtml(st.full_name)} (${DSS.escapeHtml(st.department)})</option>`
      );
    });
    if (currentStudentId) {
      studentSelect.value = String(currentStudentId);
    }
  } catch (err) {
    DSS.showAlert('gradesAlert', err.message, 'danger');
  }

  async function loadStudentGrades(studentId) {
    if (!studentId) {
      gradePanel.classList.add('d-none');
      return;
    }

    gradePanel.classList.remove('d-none');
    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">Loading grades...</td></tr>';

    try {
      const res = await DSS.apiFetch(`admin/get_grades.php?student_id=${studentId}`);
      const st = res.student;

      document.getElementById('selectedStudentName').textContent = `${st.full_name} (${st.student_code})`;
      document.getElementById('selectedStudentMeta').textContent = `${st.department} • ${st.academic_year}`;
      document.getElementById('selectedStudentGpa').textContent = res.gpa !== null ? `${DSS.formatScore(res.gpa)} / 20` : 'N/A';
      document.getElementById('selectedStudentCount').textContent = `${res.grade_count} subject(s)`;

      subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
      (res.subjects || []).forEach((sub) => {
        subjectSelect.insertAdjacentHTML(
          'beforeend',
          `<option value="${Number(sub.id)}">${DSS.escapeHtml(sub.code)} — ${DSS.escapeHtml(sub.name)} (Coeff: ${DSS.formatScore(sub.coefficient)})</option>`
        );
      });

      if (!res.grades || res.grades.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No grades recorded for this student yet. Use the form above to add grades.</td></tr>';
        return;
      }

      tbody.innerHTML = res.grades.map((g) => {
        const score = Number(g.score);
        const badgeClass = score >= 10 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger';
        return `
          <tr>
            <td class="fw-semibold">${DSS.escapeHtml(g.subject_code)}</td>
            <td>
              <div class="fw-medium">${DSS.escapeHtml(g.subject_name)}</div>
              <div class="small text-muted">${DSS.escapeHtml(g.category)}</div>
            </td>
            <td>${DSS.formatScore(g.coefficient)}</td>
            <td><span class="badge ${badgeClass} fs-6">${DSS.formatScore(score)} / 20</span></td>
            <td>${DSS.escapeHtml(g.semester)} (${DSS.escapeHtml(g.academic_year)})</td>
            <td class="small text-muted">${DSS.escapeHtml(g.remarks || '—')}</td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary me-1 edit-grade-btn" data-grade='${DSS.escapeHtml(JSON.stringify(g))}'>
                <i class="bi bi-pencil"></i>
              </button>
              <button type="button" class="btn btn-sm btn-outline-danger del-grade-btn" data-id="${Number(g.id)}" data-sub="${DSS.escapeHtml(g.subject_name)}">
                <i class="bi bi-trash"></i>
              </button>
            </td>
          </tr>
        `;
      }).join('');

      tbody.querySelectorAll('.edit-grade-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const g = JSON.parse(btn.dataset.grade);
          document.getElementById('editGradeId').value = g.id;
          document.getElementById('editGradeSubjectLabel').textContent = `${g.subject_code} — ${g.subject_name}`;
          document.getElementById('editGradeScore').value = g.score;
          document.getElementById('editGradeSemester').value = g.semester;
          document.getElementById('editGradeYear').value = g.academic_year;
          document.getElementById('editGradeRemarks').value = g.remarks || '';
          DSS.showAlert('editGradeModalAlert', '');
          editModal.show();
        });
      });

      tbody.querySelectorAll('.del-grade-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const confirmed = await DSS.confirmAction(
            'Delete Grade',
            `Remove the grade for "${btn.dataset.sub}"?`
          );
          if (!confirmed) return;
          try {
            const delRes = await DSS.apiFetch('admin/delete_grade.php', {
              method: 'POST',
              body: { id: Number(btn.dataset.id) },
            });
            DSS.showToast(delRes.message, 'success');
            await loadStudentGrades(currentStudentId);
          } catch (err) {
            DSS.showAlert('gradesAlert', err.message, 'danger');
          }
        });
      });
    } catch (err) {
      DSS.showAlert('gradesAlert', err.message, 'danger');
    }
  }

  studentSelect.addEventListener('change', () => {
    currentStudentId = Number(studentSelect.value) || 0;
    loadStudentGrades(currentStudentId);
  });

  addForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    DSS.showAlert('gradesAlert', '');
    if (!currentStudentId) return;

    const payload = {
      student_id: currentStudentId,
      subject_id: Number(subjectSelect.value),
      score: document.getElementById('gradeScore').value,
      semester: document.getElementById('gradeSemester').value.trim(),
      academic_year: document.getElementById('gradeYear').value.trim(),
      remarks: document.getElementById('gradeRemarks').value.trim(),
    };

    try {
      const res = await DSS.apiFetch('admin/add_grade.php', { method: 'POST', body: payload });
      DSS.showToast(res.message, 'success');
      addForm.reset();
      document.getElementById('gradeSemester').value = 'S1';
      document.getElementById('gradeYear').value = '2025-2026';
      await loadStudentGrades(currentStudentId);
    } catch (err) {
      DSS.showAlert('gradesAlert', err.message, 'danger');
    }
  });

  editForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
      id: Number(document.getElementById('editGradeId').value),
      score: document.getElementById('editGradeScore').value,
      semester: document.getElementById('editGradeSemester').value.trim(),
      academic_year: document.getElementById('editGradeYear').value.trim(),
      remarks: document.getElementById('editGradeRemarks').value.trim(),
    };
    try {
      const res = await DSS.apiFetch('admin/update_grade.php', { method: 'POST', body: payload });
      editModal.hide();
      DSS.showToast(res.message, 'success');
      await loadStudentGrades(currentStudentId);
    } catch (err) {
      DSS.showAlert('editGradeModalAlert', err.message, 'danger');
    }
  });

  if (currentStudentId) {
    await loadStudentGrades(currentStudentId);
  }
}

/* --------------------------------------------------------------------------
   7. Specializations Management
   -------------------------------------------------------------------------- */
async function initSpecializations() {
  const tbody = document.getElementById('specsTableBody');
  const modalEl = document.getElementById('specModal');
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
  const form = document.getElementById('specForm');

  async function loadSpecs() {
    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">Loading specializations...</td></tr>';
    try {
      const res = await DSS.apiFetch('admin/manage_specializations.php');
      if (!res.specializations || res.specializations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No specializations configured yet.</td></tr>';
        return;
      }

      tbody.innerHTML = res.specializations.map((sp) => `
        <tr>
          <td class="fw-bold text-primary">${DSS.escapeHtml(sp.code)}</td>
          <td>
            <div class="fw-semibold">${DSS.escapeHtml(sp.name)}</div>
            <div class="small text-muted">${DSS.escapeHtml(sp.description)}</div>
          </td>
          <td>${DSS.escapeHtml(sp.department)}</td>
          <td>${DSS.formatScore(sp.min_gpa)} / 20</td>
          <td>
            <span class="badge bg-light text-dark border">
              ${Number(sp.evaluations_count)} / ${Number(sp.total_criteria)} criteria
            </span>
          </td>
          <td>
            <span class="badge ${Number(sp.is_available) === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">
              ${Number(sp.is_available) === 1 ? 'Available' : 'Closed'}
            </span>
          </td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary me-1 edit-spec-btn" data-spec='${DSS.escapeHtml(JSON.stringify(sp))}'>
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger del-spec-btn" data-id="${Number(sp.id)}" data-name="${DSS.escapeHtml(sp.name)}">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.edit-spec-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const sp = JSON.parse(btn.dataset.spec);
          document.getElementById('specModalTitle').textContent = 'Edit Specialization';
          document.getElementById('specId').value = sp.id;
          document.getElementById('specCode').value = sp.code;
          document.getElementById('specName').value = sp.name;
          document.getElementById('specDept').value = sp.department;
          document.getElementById('specMinGpa').value = sp.min_gpa;
          document.getElementById('specAvailable').value = String(sp.is_available);
          document.getElementById('specBg').value = sp.required_background || '';
          document.getElementById('specCareer').value = sp.career_prospects || '';
          document.getElementById('specDesc').value = sp.description;
          DSS.showAlert('specModalAlert', '');
          modal.show();
        });
      });

      tbody.querySelectorAll('.del-spec-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const confirmed = await DSS.confirmAction(
            'Delete Specialization',
            `Delete specialization "${btn.dataset.name}"? Associated evaluations and DSS results will be deleted.`
          );
          if (!confirmed) return;
          try {
            const delRes = await DSS.apiFetch('admin/manage_specializations.php', {
              method: 'POST',
              body: { action: 'delete', id: Number(btn.dataset.id) },
            });
            DSS.showToast(delRes.message, 'success');
            await loadSpecs();
          } catch (err) {
            DSS.showAlert('specsAlert', err.message, 'danger');
          }
        });
      });
    } catch (err) {
      DSS.showAlert('specsAlert', err.message, 'danger');
    }
  }

  document.getElementById('newSpecBtn').addEventListener('click', () => {
    form.reset();
    document.getElementById('specId').value = '';
    document.getElementById('specMinGpa').value = '10.00';
    document.getElementById('specAvailable').value = '1';
    document.getElementById('specModalTitle').textContent = 'Add Specialization';
    DSS.showAlert('specModalAlert', '');
    modal.show();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('specId').value;
    const payload = {
      action: id ? 'update' : 'create',
      id: id ? Number(id) : undefined,
      code: document.getElementById('specCode').value.trim(),
      name: document.getElementById('specName').value.trim(),
      department: document.getElementById('specDept').value.trim(),
      min_gpa: document.getElementById('specMinGpa').value,
      is_available: Number(document.getElementById('specAvailable').value),
      required_background: document.getElementById('specBg').value.trim(),
      career_prospects: document.getElementById('specCareer').value.trim(),
      description: document.getElementById('specDesc').value.trim(),
    };
    try {
      const res = await DSS.apiFetch('admin/manage_specializations.php', { method: 'POST', body: payload });
      modal.hide();
      DSS.showToast(res.message, 'success');
      await loadSpecs();
    } catch (err) {
      DSS.showAlert('specModalAlert', err.message, 'danger');
    }
  });

  await loadSpecs();
}

/* --------------------------------------------------------------------------
   8. Criteria Management
   -------------------------------------------------------------------------- */
async function initCriteria() {
  const tbody = document.getElementById('criteriaTableBody');
  const modalEl = document.getElementById('criterionModal');
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
  const form = document.getElementById('criterionForm');
  const linkedSelect = document.getElementById('critLinkedCategory');

  async function loadCriteria() {
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Loading criteria...</td></tr>';
    try {
      const res = await DSS.apiFetch('admin/manage_criteria.php');

      linkedSelect.innerHTML = '<option value="">None (Use evaluation matrix directly)</option>';
      (res.subject_categories || []).forEach((cat) => {
        linkedSelect.insertAdjacentHTML('beforeend', `<option value="${DSS.escapeHtml(cat)}">Grade Category: ${DSS.escapeHtml(cat)}</option>`);
      });

      const sumEl = document.getElementById('criteriaWeightSum');
      const sumBadge = document.getElementById('criteriaWeightStatus');
      const sum = Number(res.total_weight);
      sumEl.textContent = sum.toFixed(4);
      if (Math.abs(sum - 1.0) <= 0.001) {
        sumBadge.className = 'badge bg-success-subtle text-success';
        sumBadge.textContent = 'Exact Sum = 1.00';
      } else {
        sumBadge.className = 'badge bg-warning-subtle text-warning-emphasis';
        sumBadge.textContent = 'Auto-normalized during WSM';
      }

      if (!res.criteria || res.criteria.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No criteria defined yet.</td></tr>';
        return;
      }

      tbody.innerHTML = res.criteria.map((cr) => `
        <tr>
          <td>
            <div class="fw-semibold">${DSS.escapeHtml(cr.name)}</div>
            <div class="small text-muted">${DSS.escapeHtml(cr.description || '')}</div>
          </td>
          <td>
            <span class="badge ${cr.type === 'benefit' ? 'badge-benefit' : 'badge-cost'}">
              ${cr.type === 'benefit' ? 'Benefit (Maximize)' : 'Cost (Minimize)'}
            </span>
          </td>
          <td class="fw-semibold">${Number(cr.weight).toFixed(4)}</td>
          <td>${cr.linked_category ? `<span class="badge bg-primary-subtle text-primary">${DSS.escapeHtml(cr.linked_category)} Grades</span>` : '<span class="text-muted small">Manual Matrix</span>'}</td>
          <td>${Number(cr.evaluations_count)}</td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary me-1 edit-crit-btn" data-crit='${DSS.escapeHtml(JSON.stringify(cr))}'>
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger del-crit-btn" data-id="${Number(cr.id)}" data-name="${DSS.escapeHtml(cr.name)}">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.edit-crit-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const cr = JSON.parse(btn.dataset.crit);
          document.getElementById('criterionModalTitle').textContent = 'Edit Evaluation Criterion';
          document.getElementById('critId').value = cr.id;
          document.getElementById('critName').value = cr.name;
          document.getElementById('critType').value = cr.type;
          document.getElementById('critWeight').value = cr.weight;
          document.getElementById('critLinkedCategory').value = cr.linked_category || '';
          document.getElementById('critDesc').value = cr.description || '';
          DSS.showAlert('criterionModalAlert', '');
          modal.show();
        });
      });

      tbody.querySelectorAll('.del-crit-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const confirmed = await DSS.confirmAction(
            'Delete Criterion',
            `Delete criterion "${btn.dataset.name}"? All specialization evaluations for this criterion will also be removed.`
          );
          if (!confirmed) return;
          try {
            const delRes = await DSS.apiFetch('admin/manage_criteria.php', {
              method: 'POST',
              body: { action: 'delete', id: Number(btn.dataset.id) },
            });
            DSS.showToast(delRes.message, 'success');
            await loadCriteria();
          } catch (err) {
            DSS.showAlert('criteriaAlert', err.message, 'danger');
          }
        });
      });
    } catch (err) {
      DSS.showAlert('criteriaAlert', err.message, 'danger');
    }
  }

  document.getElementById('newCriterionBtn').addEventListener('click', () => {
    form.reset();
    document.getElementById('critId').value = '';
    document.getElementById('critType').value = 'benefit';
    document.getElementById('critWeight').value = '0.20';
    document.getElementById('criterionModalTitle').textContent = 'Add Evaluation Criterion';
    DSS.showAlert('criterionModalAlert', '');
    modal.show();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('critId').value;
    const payload = {
      action: id ? 'update' : 'create',
      id: id ? Number(id) : undefined,
      name: document.getElementById('critName').value.trim(),
      type: document.getElementById('critType').value,
      weight: document.getElementById('critWeight').value,
      linked_category: document.getElementById('critLinkedCategory').value,
      description: document.getElementById('critDesc').value.trim(),
    };
    try {
      const res = await DSS.apiFetch('admin/manage_criteria.php', { method: 'POST', body: payload });
      modal.hide();
      DSS.showToast(res.message, 'success');
      await loadCriteria();
    } catch (err) {
      DSS.showAlert('criterionModalAlert', err.message, 'danger');
    }
  });

  await loadCriteria();
}

/* --------------------------------------------------------------------------
   9. Specialization Evaluations Matrix (Baseline + Student Overrides + Run WSM)
   -------------------------------------------------------------------------- */
async function initEvaluations() {
  const baselineTable = document.getElementById('baselineMatrixTable');
  const studentSelect = document.getElementById('overrideStudentSelect');
  const overridePanel = document.getElementById('studentOverridePanel');
  const overrideTable = document.getElementById('overrideMatrixTable');

  let evalData = null;

  async function loadMatrix(studentId = '') {
    try {
      const url = studentId
        ? `admin/manage_evaluations.php?student_id=${studentId}`
        : 'admin/manage_evaluations.php';
      evalData = await DSS.apiFetch(url);
      renderBaselineMatrix();
      if (studentId) {
        overridePanel.classList.remove('d-none');
        renderOverrideMatrix();
      } else {
        overridePanel.classList.add('d-none');
      }
    } catch (err) {
      DSS.showAlert('evaluationsAlert', err.message, 'danger');
    }
  }

  function renderBaselineMatrix() {
    const specs = evalData.specializations || [];
    const crits = evalData.criteria || [];
    const baseMap = {};
    (evalData.baseline || []).forEach((b) => {
      baseMap[`${b.specialization_id}_${b.criterion_id}`] = b.score;
    });

    if (specs.length === 0 || crits.length === 0) {
      baselineTable.innerHTML = '<tbody><tr><td class="text-center py-4 text-muted">Please add specializations and evaluation criteria first.</td></tr></tbody>';
      return;
    }

    const head = `
      <thead>
        <tr>
          <th>Specialization</th>
          ${crits.map((c) => `
            <th class="text-center">
              <div>${DSS.escapeHtml(c.name)}</div>
              <div class="fw-normal text-lowercase">(${DSS.escapeHtml(c.type)}, w=${Number(c.weight).toFixed(2)})</div>
            </th>
          `).join('')}
        </tr>
      </thead>
    `;

    const body = `
      <tbody>
        ${specs.map((sp) => `
          <tr>
            <td class="fw-semibold">
              <span class="text-primary">${DSS.escapeHtml(sp.code)}</span> — ${DSS.escapeHtml(sp.name)}
            </td>
            ${crits.map((c) => {
              const val = baseMap[`${sp.id}_${c.id}`] ?? '';
              return `
                <td class="text-center">
                  <input type="number" min="1" max="10" step="0.5"
                    class="form-control form-control-sm dss-matrix-input mx-auto baseline-score-input"
                    data-spec="${Number(sp.id)}" data-crit="${Number(c.id)}"
                    value="${DSS.escapeHtml(val)}" placeholder="1-10" required>
                </td>
              `;
            }).join('')}
          </tr>
        `).join('')}
      </tbody>
    `;

    baselineTable.innerHTML = head + body;
  }

  function renderOverrideMatrix() {
    const specs = evalData.specializations || [];
    const crits = evalData.criteria || [];
    const baseMap = {};
    (evalData.baseline || []).forEach((b) => {
      baseMap[`${b.specialization_id}_${b.criterion_id}`] = b.score;
    });
    const ovMap = {};
    (evalData.student_overrides || []).forEach((o) => {
      ovMap[`${o.specialization_id}_${o.criterion_id}`] = o.score;
    });

    const head = `
      <thead>
        <tr>
          <th>Specialization</th>
          ${crits.map((c) => `<th class="text-center">${DSS.escapeHtml(c.name)}</th>`).join('')}
        </tr>
      </thead>
    `;

    const body = `
      <tbody>
        ${specs.map((sp) => `
          <tr>
            <td class="fw-semibold">${DSS.escapeHtml(sp.code)} — ${DSS.escapeHtml(sp.name)}</td>
            ${crits.map((c) => {
              const ovVal = ovMap[`${sp.id}_${c.id}`] ?? '';
              const baseVal = baseMap[`${sp.id}_${c.id}`] ?? '—';
              return `
                <td class="text-center">
                  <input type="number" min="1" max="10" step="0.5"
                    class="form-control form-control-sm dss-matrix-input mx-auto override-score-input"
                    data-spec="${Number(sp.id)}" data-crit="${Number(c.id)}"
                    value="${DSS.escapeHtml(ovVal)}" placeholder="${DSS.escapeHtml(baseVal)}">
                </td>
              `;
            }).join('')}
          </tr>
        `).join('')}
      </tbody>
    `;

    overrideTable.innerHTML = head + body;
  }

  // Load students dropdown
  try {
    const stRes = await DSS.apiFetch('admin/get_students.php');
    studentSelect.innerHTML = '<option value="">-- Select Student (Optional) --</option>';
    (stRes.students || []).forEach((st) => {
      studentSelect.insertAdjacentHTML(
        'beforeend',
        `<option value="${Number(st.id)}">${DSS.escapeHtml(st.student_code)} — ${DSS.escapeHtml(st.full_name)}</option>`
      );
    });
  } catch (err) {
    DSS.showAlert('evaluationsAlert', err.message, 'danger');
  }

  studentSelect.addEventListener('change', () => {
    loadMatrix(studentSelect.value);
  });

  document.getElementById('saveBaselineBtn').addEventListener('click', async () => {
    DSS.showAlert('evaluationsAlert', '');
    const inputs = baselineTable.querySelectorAll('.baseline-score-input');
    const entries = [];
    for (const input of inputs) {
      const val = input.value.trim();
      if (val === '' || Number(val) < 1 || Number(val) > 10) {
        DSS.showAlert('evaluationsAlert', 'Please enter a valid score (1 to 10) for every cell in the baseline matrix.', 'warning');
        input.focus();
        return;
      }
      entries.push({
        specialization_id: Number(input.dataset.spec),
        criterion_id: Number(input.dataset.crit),
        score: Number(val),
      });
    }

    try {
      const res = await DSS.apiFetch('admin/manage_evaluations.php', {
        method: 'POST',
        body: { action: 'save_baseline', entries },
      });
      DSS.showToast(res.message, 'success');
      await loadMatrix(studentSelect.value);
    } catch (err) {
      DSS.showAlert('evaluationsAlert', err.message, 'danger');
    }
  });

  document.getElementById('saveOverridesBtn').addEventListener('click', async () => {
    const studentId = Number(studentSelect.value);
    if (!studentId) return;

    const entries = [];
    overrideTable.querySelectorAll('.override-score-input').forEach((input) => {
      entries.push({
        specialization_id: Number(input.dataset.spec),
        criterion_id: Number(input.dataset.crit),
        score: input.value.trim() === '' ? '' : Number(input.value),
      });
    });

    try {
      const res = await DSS.apiFetch('admin/manage_evaluations.php', {
        method: 'POST',
        body: { action: 'save_student_override', student_id: studentId, entries },
      });
      DSS.showToast(res.message, 'success');
      await loadMatrix(String(studentId));
    } catch (err) {
      DSS.showAlert('evaluationsAlert', err.message, 'danger');
    }
  });

  document.getElementById('calcSelectedStudentWsmBtn').addEventListener('click', async () => {
    const studentId = Number(studentSelect.value);
    if (!studentId) return;
    try {
      const res = await DSS.apiFetch('wsm/calculate.php', {
        method: 'POST',
        body: { mode: 'single', student_id: studentId },
      });
      DSS.showToast(res.message, 'success');
    } catch (err) {
      DSS.showAlert('evaluationsAlert', err.message, 'danger');
    }
  });

  await loadMatrix();
}

/* --------------------------------------------------------------------------
   10. Admin All Students Results & WSM Runner
   -------------------------------------------------------------------------- */
async function initAdminResults() {
  const tbody = document.getElementById('allResultsBody');
  const studentFilter = document.getElementById('resultsStudentFilter');
  const onlyTopCheck = document.getElementById('onlyRecommendedCheck');
  const calcBtn = document.getElementById('calculateAllBtn');

  async function loadResults() {
    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">Loading DSS results...</td></tr>';
    try {
      const params = new URLSearchParams();
      if (studentFilter.value) params.set('student_id', studentFilter.value);
      if (onlyTopCheck.checked) params.set('only_recommended', '1');

      const res = await DSS.apiFetch(`admin/get_all_results.php?${params.toString()}`);
      const sum = res.summary;
      document.getElementById('resTotalStudents').textContent = sum.total_students;
      document.getElementById('resEvaluatedStudents').textContent = sum.students_with_results;
      document.getElementById('resMissingStudents').textContent = sum.students_without_results;
      document.getElementById('resTieStudents').textContent = sum.top_rank_ties;

      if (!res.results || res.results.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No calculated DSS results found yet. Click "Calculate WSM for All Students" to run evaluations.</td></tr>';
        return;
      }

      tbody.innerHTML = res.results.map((r) => `
        <tr class="${r.is_recommended ? 'table-primary bg-opacity-10' : ''}">
          <td>
            <div class="fw-semibold">${DSS.escapeHtml(r.full_name)}</div>
            <div class="small text-muted">${DSS.escapeHtml(r.student_code)} &bull; GPA: ${r.student_gpa !== null ? DSS.formatScore(r.student_gpa) : 'N/A'}/20</div>
          </td>
          <td>
            <span class="fw-semibold">${DSS.escapeHtml(r.spec_code)}</span> — ${DSS.escapeHtml(r.spec_name)}
          </td>
          <td>
            <span class="badge ${r.rank_position === 1 ? 'badge-rank-1' : 'bg-light text-dark border'}">
              #${r.rank_position}
            </span>
            ${r.is_tied ? '<span class="badge bg-warning text-dark ms-1">Tie</span>' : ''}
          </td>
          <td class="fw-bold">${(r.final_score * 100).toFixed(2)}%</td>
          <td>
            ${r.is_recommended ? '<span class="badge bg-primary">Recommended</span>' : '<span class="text-muted small">Alternative</span>'}
            ${r.meets_min_gpa ? '' : '<span class="badge bg-danger-subtle text-danger ms-1">Below Min GPA</span>'}
          </td>
          <td class="small text-muted" style="max-width: 320px;">${DSS.escapeHtml(r.explanation || '')}</td>
          <td class="small text-muted text-nowrap">${DSS.escapeHtml(r.calculated_at)}</td>
        </tr>
      `).join('');
    } catch (err) {
      DSS.showAlert('resultsAlert', err.message, 'danger');
    }
  }

  try {
    const stRes = await DSS.apiFetch('admin/get_students.php');
    studentFilter.innerHTML = '<option value="">All Students</option>';
    (stRes.students || []).forEach((st) => {
      studentFilter.insertAdjacentHTML(
        'beforeend',
        `<option value="${Number(st.id)}">${DSS.escapeHtml(st.student_code)} — ${DSS.escapeHtml(st.full_name)}</option>`
      );
    });
  } catch (err) {
    DSS.showAlert('resultsAlert', err.message, 'danger');
  }

  studentFilter.addEventListener('change', loadResults);
  onlyTopCheck.addEventListener('change', loadResults);

  calcBtn.addEventListener('click', async () => {
    DSS.showAlert('resultsAlert', '');
    calcBtn.disabled = true;
    calcBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Calculating...';
    try {
      const res = await DSS.apiFetch('wsm/calculate.php', {
        method: 'POST',
        body: { mode: 'all' },
      });
      let msg = res.message;
      if (res.skipped && res.skipped.length > 0) {
        const skippedDetails = res.skipped.map((sk) => `${sk.full_name}: ${sk.reasons.join(' ')}`).join(' | ');
        DSS.showAlert('resultsAlert', `${msg} Skipped details: ${skippedDetails}`, 'warning');
      } else {
        DSS.showToast(msg, 'success');
      }
      await loadResults();
    } catch (err) {
      DSS.showAlert('resultsAlert', err.message, 'danger');
    } finally {
      calcBtn.disabled = false;
      calcBtn.innerHTML = '<i class="bi bi-cpu me-1"></i>Calculate WSM for All Students';
    }
  });

  await loadResults();
}
