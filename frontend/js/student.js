/**
 * Student Portal Controller (Strictly Read-Only Access to Own Academic Data & WSM Results)
 */

document.addEventListener('DOMContentLoaded', async () => {
  const user = await DSS.requireAuth('student');
  if (!user) return;

  const page = document.body.dataset.page;
  const handlers = {
    dashboard: initStudentDashboard,
    profile: initStudentProfile,
    specializations: initStudentSpecializations,
    compare: initStudentCompare,
    results: initStudentResults,
  };

  if (handlers[page]) {
    await handlers[page]();
  }
});

/* --------------------------------------------------------------------------
   1. Student Dashboard
   -------------------------------------------------------------------------- */
async function initStudentDashboard() {
  try {
    const [profRes, resData] = await Promise.all([
      DSS.apiFetch('student/get_profile.php'),
      DSS.apiFetch('student/get_results.php'),
    ]);

    const p = profRes.profile;
    const ac = profRes.academic;

    document.getElementById('dashStudentName').textContent = p.full_name;
    document.getElementById('dashStudentCode').textContent = p.student_code;
    document.getElementById('dashDepartment').textContent = p.department;
    document.getElementById('dashAcademicYear').textContent = p.academic_year;
    document.getElementById('dashGpa').textContent = ac.gpa !== null ? `${DSS.formatScore(ac.gpa)} / 20` : 'No grades';
    document.getElementById('dashGradeCount').textContent = `${ac.grade_count} subject(s)`;
    document.getElementById('dashPassedCount').textContent = `${ac.passed_count} passed`;

    // Grades summary preview
    const gradesBody = document.getElementById('dashGradesBody');
    if (!ac.grades || ac.grades.length === 0) {
      gradesBody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No grades have been recorded by the administrator yet.</td></tr>';
    } else {
      gradesBody.innerHTML = ac.grades.slice(0, 6).map((g) => {
        const sc = Number(g.score);
        return `
          <tr>
            <td class="fw-semibold">${DSS.escapeHtml(g.subject_code)}</td>
            <td>${DSS.escapeHtml(g.subject_name)}</td>
            <td>${DSS.formatScore(g.coefficient)}</td>
            <td>
              <span class="badge ${sc >= 10 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">
                ${DSS.formatScore(sc)} / 20
              </span>
            </td>
          </tr>
        `;
      }).join('');
    }

    // Recommended specialization summary
    const recBox = document.getElementById('dashRecommendationBox');
    if (!resData.can_calculate) {
      recBox.innerHTML = `
        <div class="alert alert-warning mb-0">
          <h6 class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>WSM Evaluation Pending</h6>
          <ul class="small mb-0 ps-3">
            ${(resData.missing || []).map((m) => `<li>${DSS.escapeHtml(m)}</li>`).join('')}
          </ul>
        </div>
      `;
    } else {
      const top = resData.recommended || [];
      const tieBadge = resData.top_tie
        ? '<span class="badge bg-warning text-dark ms-2"><i class="bi bi-intersect me-1"></i>Tie Detected</span>'
        : '';

      recBox.innerHTML = `
        <div class="dss-recommendation-banner mb-3">
          <div class="small text-uppercase text-info fw-semibold mb-1">Recommended Specialization(s) ${tieBadge}</div>
          <h4 class="fw-bold mb-1">${top.map((t) => `${DSS.escapeHtml(t.code)}: ${DSS.escapeHtml(t.name)}`).join(' &amp; ')}</h4>
          <p class="small text-white-50 mb-3">${DSS.escapeHtml(top[0]?.explanation || '')}</p>
          <a href="results.html" class="btn btn-light btn-sm fw-semibold">
            <i class="bi bi-trophy me-1"></i>View Detailed Results
          </a>
        </div>
        <div class="list-group list-group-flush">
          ${(resData.rankings || []).map((r) => `
            <div class="list-group-item px-0 d-flex align-items-center justify-content-between">
              <div>
                <span class="badge ${r.rank_position === 1 ? 'badge-rank-1' : 'bg-light text-dark border'} me-2">#${r.rank_position}</span>
                <span class="fw-semibold">${DSS.escapeHtml(r.code)} — ${DSS.escapeHtml(r.name)}</span>
              </div>
              <span class="fw-bold text-primary">${Number(r.score_percent).toFixed(2)}%</span>
            </div>
          `).join('')}
        </div>
      `;
    }
  } catch (err) {
    DSS.showAlert('studentDashAlert', err.message, 'danger');
  }
}

/* --------------------------------------------------------------------------
   2. Student Profile & Transcript (Read-Only)
   -------------------------------------------------------------------------- */
async function initStudentProfile() {
  try {
    const [profRes, gradesRes] = await Promise.all([
      DSS.apiFetch('student/get_profile.php'),
      DSS.apiFetch('student/get_grades.php'),
    ]);

    const p = profRes.profile;
    const ac = gradesRes.academic;

    document.getElementById('profFullName').textContent = p.full_name;
    document.getElementById('profCode').textContent = p.student_code;
    document.getElementById('profEmail').textContent = p.email;
    document.getElementById('profDepartment').textContent = p.department;
    document.getElementById('profYear').textContent = p.academic_year;
    document.getElementById('profGpa').textContent = ac.gpa !== null ? `${DSS.formatScore(ac.gpa)} / 20` : 'No grades recorded';
    document.getElementById('profHighest').textContent = ac.highest_grade !== null ? `${DSS.formatScore(ac.highest_grade)} / 20` : '—';
    document.getElementById('profLowest').textContent = ac.lowest_grade !== null ? `${DSS.formatScore(ac.lowest_grade)} / 20` : '—';

    // Category averages
    const catContainer = document.getElementById('categoryAveragesRow');
    const cats = ac.category_averages || {};
    const catEntries = Object.entries(cats);
    if (catEntries.length === 0) {
      catContainer.innerHTML = '<div class="col-12 text-muted small">No category averages available yet.</div>';
    } else {
      catContainer.innerHTML = catEntries.map(([cat, info]) => `
        <div class="col-sm-6 col-md-4">
          <div class="p-3 rounded-3 border bg-light">
            <div class="small text-muted">${DSS.escapeHtml(cat)} (${Number(info.subject_count)} module(s))</div>
            <div class="fs-5 fw-bold text-primary">${DSS.formatScore(info.average_20)} / 20</div>
          </div>
        </div>
      `).join('');
    }

    // Full grade sheet
    const tbody = document.getElementById('profileGradesBody');
    if (!ac.grades || ac.grades.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No academic grades recorded yet.</td></tr>';
    } else {
      tbody.innerHTML = ac.grades.map((g) => {
        const sc = Number(g.score);
        return `
          <tr>
            <td class="fw-semibold">${DSS.escapeHtml(g.subject_code)}</td>
            <td>
              <div class="fw-medium">${DSS.escapeHtml(g.subject_name)}</div>
              <div class="small text-muted">${DSS.escapeHtml(g.category)}</div>
            </td>
            <td>${DSS.formatScore(g.coefficient)}</td>
            <td>
              <span class="badge ${sc >= 10 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'} fs-6">
                ${DSS.formatScore(sc)} / 20
              </span>
            </td>
            <td>${DSS.escapeHtml(g.semester)} (${DSS.escapeHtml(g.academic_year)})</td>
            <td class="small text-muted">${DSS.escapeHtml(g.remarks || '—')}</td>
          </tr>
        `;
      }).join('');
    }
  } catch (err) {
    DSS.showAlert('profileAlert', err.message, 'danger');
  }
}

/* --------------------------------------------------------------------------
   3. Available Specializations (Read-Only)
   -------------------------------------------------------------------------- */
async function initStudentSpecializations() {
  const grid = document.getElementById('specializationsGrid');
  try {
    const res = await DSS.apiFetch('student/get_specializations.php');
    const specs = res.specializations || [];
    const criteria = res.criteria || [];

    if (specs.length === 0) {
      grid.innerHTML = '<div class="col-12"><div class="alert alert-info">No specializations are currently available.</div></div>';
      return;
    }

    grid.innerHTML = specs.map((sp) => {
      let gpaBadge = '<span class="badge bg-secondary-subtle text-secondary">GPA Pending</span>';
      if (sp.meets_min_gpa === true) {
        gpaBadge = `<span class="badge bg-success-subtle text-success">Eligible (Min ${DSS.formatScore(sp.min_gpa)}/20)</span>`;
      } else if (sp.meets_min_gpa === false) {
        gpaBadge = `<span class="badge bg-warning-subtle text-warning-emphasis">Min GPA ${DSS.formatScore(sp.min_gpa)}/20</span>`;
      }

      const critRows = criteria.map((cr) => {
        const sc = sp.criterion_scores?.[cr.id]?.score;
        return `
          <div class="d-flex justify-content-between small py-1 border-bottom">
            <span class="text-muted">${DSS.escapeHtml(cr.name)}</span>
            <span class="fw-semibold">${sc !== undefined ? `${DSS.formatScore(sc, 1)} / 10` : '—'}</span>
          </div>
        `;
      }).join('');

      return `
        <div class="col-lg-6">
          <div class="dss-card h-100">
            <div class="dss-card-header">
              <div>
                <span class="badge bg-primary-subtle text-primary me-1">${DSS.escapeHtml(sp.code)}</span>
                <span class="fw-bold">${DSS.escapeHtml(sp.name)}</span>
              </div>
              ${gpaBadge}
            </div>
            <div class="dss-card-body">
              <p class="small text-muted mb-3">${DSS.escapeHtml(sp.description)}</p>
              <div class="mb-2 small">
                <strong>Department:</strong> ${DSS.escapeHtml(sp.department)}
              </div>
              ${sp.required_background ? `<div class="mb-2 small"><strong>Background:</strong> ${DSS.escapeHtml(sp.required_background)}</div>` : ''}
              ${sp.career_prospects ? `<div class="mb-3 small"><strong>Careers:</strong> ${DSS.escapeHtml(sp.career_prospects)}</div>` : ''}
              <h6 class="small text-uppercase fw-bold text-muted mt-3 mb-2">Criterion Profile (1–10)</h6>
              ${critRows || '<div class="small text-muted">No criteria defined.</div>'}
            </div>
          </div>
        </div>
      `;
    }).join('');
  } catch (err) {
    DSS.showAlert('studentSpecsAlert', err.message, 'danger');
  }
}

/* --------------------------------------------------------------------------
   4. Compare Specializations Side-by-Side
   -------------------------------------------------------------------------- */
let compareChartInstance = null;

async function initStudentCompare() {
  const selectorBox = document.getElementById('compareCheckboxes');
  const tableEl = document.getElementById('compareTable');

  try {
    const res = await DSS.apiFetch('student/get_specializations.php');
    const specs = res.specializations || [];
    const criteria = res.criteria || [];

    if (specs.length < 2) {
      selectorBox.innerHTML = '<div class="text-muted small">At least two available specializations are required to compare.</div>';
      return;
    }

    selectorBox.innerHTML = specs.map((sp, idx) => `
      <div class="form-check form-check-inline">
        <input class="form-check-input compare-spec-check" type="checkbox" id="cmp_${Number(sp.id)}" value="${Number(sp.id)}" ${idx < 4 ? 'checked' : ''}>
        <label class="form-check-label fw-medium" for="cmp_${Number(sp.id)}">
          ${DSS.escapeHtml(sp.code)}: ${DSS.escapeHtml(sp.name)}
        </label>
      </div>
    `).join('');

    function renderComparison() {
      const selectedIds = Array.from(document.querySelectorAll('.compare-spec-check:checked')).map((el) => Number(el.value));
      const selectedSpecs = specs.filter((sp) => selectedIds.includes(Number(sp.id)));

      if (selectedSpecs.length < 2) {
        tableEl.innerHTML = '<tbody><tr><td class="text-center py-4 text-muted">Select at least 2 specializations above to compare.</td></tr></tbody>';
        if (compareChartInstance) compareChartInstance.destroy();
        return;
      }

      const head = `
        <thead>
          <tr>
            <th>Criterion / Attribute</th>
            <th>Type &amp; Weight</th>
            ${selectedSpecs.map((sp) => `<th class="text-center">${DSS.escapeHtml(sp.code)} — ${DSS.escapeHtml(sp.name)}</th>`).join('')}
          </tr>
        </thead>
      `;

      const gpaRow = `
        <tr>
          <td class="fw-semibold">Minimum GPA Threshold</td>
          <td class="small text-muted">Eligibility (0–20)</td>
          ${selectedSpecs.map((sp) => `<td class="text-center fw-semibold">${DSS.formatScore(sp.min_gpa)} / 20</td>`).join('')}
        </tr>
      `;

      const critRows = criteria.map((cr) => `
        <tr>
          <td class="fw-medium">${DSS.escapeHtml(cr.name)}</td>
          <td>
            <span class="badge ${cr.type === 'benefit' ? 'badge-benefit' : 'badge-cost'}">${DSS.escapeHtml(cr.type)}</span>
            <span class="small text-muted ms-1">w=${Number(cr.weight).toFixed(2)}</span>
          </td>
          ${selectedSpecs.map((sp) => {
            const sc = sp.criterion_scores?.[cr.id]?.score;
            return `<td class="text-center fw-bold">${sc !== undefined ? `${DSS.formatScore(sc, 1)} / 10` : '—'}</td>`;
          }).join('')}
        </tr>
      `).join('');

      tableEl.innerHTML = head + '<tbody>' + gpaRow + critRows + '</tbody>';

      const canvas = document.getElementById('compareChart');
      if (canvas && typeof Chart !== 'undefined' && criteria.length > 0) {
        const palette = ['#1d4ed8', '#0d9488', '#d97706', '#7c3aed', '#db2777'];
        if (compareChartInstance) compareChartInstance.destroy();
        compareChartInstance = new Chart(canvas, {
          type: 'radar',
          data: {
            labels: criteria.map((c) => c.name),
            datasets: selectedSpecs.map((sp, i) => ({
              label: `${sp.code}: ${sp.name}`,
              data: criteria.map((c) => sp.criterion_scores?.[c.id]?.score ?? 0),
              borderColor: palette[i % palette.length],
              backgroundColor: `${palette[i % palette.length]}22`,
              borderWidth: 2,
            })),
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
              r: { min: 0, max: 10, ticks: { stepSize: 2 } },
            },
          },
        });
      }
    }

    document.querySelectorAll('.compare-spec-check').forEach((chk) => {
      chk.addEventListener('change', renderComparison);
    });
    renderComparison();
  } catch (err) {
    DSS.showAlert('compareAlert', err.message, 'danger');
  }
}

/* --------------------------------------------------------------------------
   5. Student WSM Results & Breakdown
   -------------------------------------------------------------------------- */
let studentResultsChart = null;

async function initStudentResults() {
  const container = document.getElementById('resultsContent');
  const recalcBtn = document.getElementById('recalculateBtn');

  async function renderResults() {
    DSS.showAlert('studentResultsAlert', '');
    try {
      const res = await DSS.apiFetch('student/get_results.php');

      if (!res.can_calculate) {
        container.innerHTML = `
          <div class="dss-card p-4">
            <h5 class="fw-bold text-warning-emphasis mb-2">
              <i class="bi bi-exclamation-circle me-2"></i>Results Cannot Be Calculated Yet
            </h5>
            <p class="text-muted mb-3">
              The Weighted Sum Model requires complete academic and evaluation data before generating rankings:
            </p>
            <ul class="mb-0">
              ${(res.missing || []).map((m) => `<li>${DSS.escapeHtml(m)}</li>`).join('')}
            </ul>
          </div>
        `;
        return;
      }

      const topList = res.recommended || [];
      const rankings = res.rankings || [];
      const academic = res.academic || {};

      const tieBanner = res.top_tie
        ? `<div class="alert alert-warning mt-3 mb-0">
             <i class="bi bi-intersect me-1"></i>
             <strong>Tie Identified:</strong> Multiple specializations achieved the exact same highest WSM score
             (${topList.map((t) => DSS.escapeHtml(t.name)).join(' &amp; ')}). Review the criterion breakdown below to make your final choice.
           </div>`
        : '';

      const breakdownCards = rankings.map((r) => `
        <div class="accordion-item">
          <h2 class="accordion-header">
            <button class="accordion-button ${r.rank_position === 1 ? '' : 'collapsed'}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSpec_${Number(r.specialization_id)}">
              <span class="badge ${r.rank_position === 1 ? 'badge-rank-1' : 'bg-light text-dark border'} me-2">#${r.rank_position}</span>
              <span class="fw-bold me-2">${DSS.escapeHtml(r.code)} — ${DSS.escapeHtml(r.name)}</span>
              <span class="ms-auto me-3 fw-bold text-primary">${Number(r.score_percent).toFixed(2)}%</span>
            </button>
          </h2>
          <div id="collapseSpec_${Number(r.specialization_id)}" class="accordion-collapse collapse ${r.rank_position === 1 ? 'show' : ''}">
            <div class="accordion-body">
              <p class="small text-muted mb-3">${DSS.escapeHtml(r.explanation)}</p>
              <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                  <thead>
                    <tr>
                      <th>Criterion</th>
                      <th>Type</th>
                      <th>Effective Score</th>
                      <th>Normalized</th>
                      <th>Norm. Weight</th>
                      <th>Weighted Contribution</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${(r.breakdown || []).map((b) => `
                      <tr>
                        <td class="fw-medium">${DSS.escapeHtml(b.criterion_name)}</td>
                        <td><span class="badge ${b.type === 'benefit' ? 'badge-benefit' : 'badge-cost'}">${DSS.escapeHtml(b.type)}</span></td>
                        <td>${Number(b.raw_value).toFixed(2)} / 10</td>
                        <td>${Number(b.normalized_value).toFixed(4)}</td>
                        <td>${(Number(b.normalized_weight) * 100).toFixed(1)}%</td>
                        <td class="fw-semibold">${(Number(b.weighted_value) * 100).toFixed(2)}%</td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      `).join('');

      container.innerHTML = `
        <div class="dss-recommendation-banner mb-4">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
              <div class="small text-uppercase text-info fw-semibold mb-1">
                ${res.top_tie ? 'Top Tied Recommendations (WSM)' : 'Best Match Recommendation (WSM)'}
              </div>
              <h3 class="fw-bold mb-1">
                ${topList.map((t) => `${DSS.escapeHtml(t.code)}: ${DSS.escapeHtml(t.name)}`).join(' &amp; ')}
              </h3>
              <p class="mb-0 text-white-50">
                Overall WSM Score: <strong class="text-white">${Number(topList[0].score_percent).toFixed(2)}%</strong>
                &bull; Your Weighted GPA: <strong class="text-white">${academic.gpa !== null ? `${DSS.formatScore(academic.gpa)} / 20` : 'N/A'}</strong>
              </p>
            </div>
          </div>
          ${tieBanner}
        </div>

        <div class="row g-4 mb-4">
          <div class="col-lg-7">
            <div class="dss-card h-100">
              <div class="dss-card-header">
                <h6 class="mb-0 fw-bold">Specialization Ranking Table</h6>
                <span class="small text-muted">${rankings.length} specializations ranked</span>
              </div>
              <div class="table-responsive">
                <table class="table table-hover mb-0">
                  <thead>
                    <tr>
                      <th>Rank</th>
                      <th>Specialization</th>
                      <th>WSM Score</th>
                      <th>Eligibility</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${rankings.map((r) => `
                      <tr class="${r.is_recommended ? 'table-primary bg-opacity-10' : ''}">
                        <td>
                          <span class="badge ${r.rank_position === 1 ? 'badge-rank-1' : 'bg-light text-dark border'}">
                            #${r.rank_position}
                          </span>
                          ${r.is_tied ? '<span class="badge bg-warning text-dark ms-1">Tie</span>' : ''}
                        </td>
                        <td>
                          <div class="fw-semibold">${DSS.escapeHtml(r.code)} — ${DSS.escapeHtml(r.name)}</div>
                          <div class="small text-muted">${DSS.escapeHtml(r.department)}</div>
                        </td>
                        <td class="fw-bold text-primary">${Number(r.score_percent).toFixed(2)}%</td>
                        <td>
                          ${r.meets_min_gpa
                            ? `<span class="badge bg-success-subtle text-success">Meets Min GPA (${DSS.formatScore(r.min_gpa)})</span>`
                            : `<span class="badge bg-warning-subtle text-warning-emphasis">Min GPA ${DSS.formatScore(r.min_gpa)}</span>`}
                        </td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="col-lg-5">
            <div class="dss-card h-100">
              <div class="dss-card-header">
                <h6 class="mb-0 fw-bold">WSM Score Comparison</h6>
              </div>
              <div class="dss-card-body" style="height: 290px;">
                <canvas id="studentResultsChartCanvas"></canvas>
              </div>
            </div>
          </div>
        </div>

        <div class="dss-card">
          <div class="dss-card-header">
            <h6 class="mb-0 fw-bold">Detailed Criterion-by-Criterion WSM Breakdown</h6>
          </div>
          <div class="dss-card-body">
            <div class="accordion" id="wsmBreakdownAccordion">
              ${breakdownCards}
            </div>
          </div>
        </div>
      `;

      const canvas = document.getElementById('studentResultsChartCanvas');
      if (canvas && typeof Chart !== 'undefined') {
        if (studentResultsChart) studentResultsChart.destroy();
        studentResultsChart = new Chart(canvas, {
          type: 'bar',
          data: {
            labels: rankings.map((r) => r.code),
            datasets: [{
              label: 'WSM Score (%)',
              data: rankings.map((r) => Number(r.score_percent)),
              backgroundColor: rankings.map((r) => (r.rank_position === 1 ? '#1d4ed8' : '#64748b')),
              borderRadius: 6,
            }],
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
              y: { beginAtZero: true, max: 100 },
            },
          },
        });
      }
    } catch (err) {
      DSS.showAlert('studentResultsAlert', err.message, 'danger');
    }
  }

  recalcBtn.addEventListener('click', async () => {
    recalcBtn.disabled = true;
    recalcBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Calculating...';
    try {
      const res = await DSS.apiFetch('wsm/calculate.php', { method: 'POST', body: {} });
      DSS.showToast(res.message, 'success');
      await renderResults();
    } catch (err) {
      DSS.showAlert('studentResultsAlert', err.message, 'danger');
    } finally {
      recalcBtn.disabled = false;
      recalcBtn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Refresh WSM Calculation';
    }
  });

  await renderResults();
}
