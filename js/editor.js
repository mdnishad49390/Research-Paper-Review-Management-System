/* ============================================================
   RPRMS — editor.js
   Live editor dashboard: stats, papers, reviewers, assignment,
   pending decisions, and final decision recording.
   ============================================================ */

document.addEventListener("DOMContentLoaded", async () => {
  const session = await RPRMS.guardPage(["EDITOR", "ADMIN"]);
  if (!session) {
    return;
  }

  const state = {
    papers: [],
    reviewers: [],
    pending: [],
  };

  const el = (id) => document.getElementById(id);
  const escapeHtml = RPRMS.escapeHtml;

  function todayLocal() {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    const day = String(now.getDate()).padStart(2, "0");
    return now.getFullYear() + "-" + month + "-" + day;
  }

  function setText(id, value) {
    const element = el(id);
    if (element) {
      element.textContent = value;
    }
  }

  function setMessage(form, text, success) {
    if (!form) {
      return;
    }

    const message = form.querySelector(".form-msg");
    if (!message) {
      return;
    }

    message.textContent = text || "";
    message.classList.toggle("success", Boolean(success));
  }

  /* ============================================================
     DASHBOARD COUNTERS
     ============================================================ */

  async function loadDashboard() {
    try {
      const data = await RPRMS.apiFetch("api/editor.php?action=dashboard");

      setText("totalPapers", data.total_papers);
      setText("pendingDecisions", data.pending_decisions);
      setText("activeReviewers", data.active_reviewers);
      setText("totalTracks", data.tracks);
    } catch (error) {
      console.error("Dashboard loading error:", error);
    }
  }

  /* ============================================================
     PAPERS
     ============================================================ */

  function renderPapers() {
    const body = el("papersTableBody");
    if (!body) {
      return;
    }

    if (state.papers.length === 0) {
      body.innerHTML = '<tr><td colspan="6">No papers found.</td></tr>';
      return;
    }

    body.innerHTML = state.papers
      .map((paper) => {
        return (
          "<tr>" +
          '<td class="mono">P-' +
          escapeHtml(paper.paper_id) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.title) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.track_name || "Unassigned") +
          "</td>" +
          "<td>" +
          escapeHtml(paper.paper_status) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.review_count) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.avg_score === null ? "-" : paper.avg_score) +
          "</td>" +
          "</tr>"
        );
      })
      .join("");
  }

  function populatePaperSelect() {
    const select = el("aPaper");
    if (!select) {
      return;
    }

    const current = select.value;
    select.innerHTML = '<option value="">Select a paper</option>';

    const assignable = state.papers.filter((paper) => {
      const status = String(paper.paper_status || "").toLowerCase();
      return status !== "accepted" && status !== "rejected";
    });

    assignable.forEach((paper) => {
      const option = document.createElement("option");
      option.value = paper.paper_id;
      option.textContent = "P-" + paper.paper_id + " — " + paper.title;
      select.appendChild(option);
    });

    if (current) {
      select.value = current;
    }
  }

  async function loadPapers() {
    const body = el("papersTableBody");

    try {
      const data = await RPRMS.apiFetch("api/editor.php?action=papers");
      state.papers = data.papers || [];
      renderPapers();
      populatePaperSelect();
    } catch (error) {
      console.error("Paper loading error:", error);

      if (body) {
        body.innerHTML =
          '<tr><td colspan="6">Failed to load papers from the database.</td></tr>';
      }
    }
  }

  /* ============================================================
     REVIEWERS
     ============================================================ */

  function renderReviewers() {
    const body = el("reviewersTableBody");
    if (!body) {
      return;
    }

    if (state.reviewers.length === 0) {
      body.innerHTML = '<tr><td colspan="6">No reviewers found.</td></tr>';
      return;
    }

    body.innerHTML = state.reviewers
      .map((reviewer) => {
        return (
          "<tr>" +
          '<td class="mono">R-' +
          escapeHtml(reviewer.reviewer_id) +
          "</td>" +
          "<td>" +
          escapeHtml(reviewer.name) +
          "</td>" +
          "<td>" +
          escapeHtml(reviewer.email) +
          "</td>" +
          "<td>" +
          escapeHtml(reviewer.expertise) +
          "</td>" +
          "<td>" +
          escapeHtml(reviewer.active_assignments) +
          "</td>" +
          "<td>" +
          escapeHtml(reviewer.total_assignments) +
          "</td>" +
          "</tr>"
        );
      })
      .join("");
  }

  function populateReviewerSelect() {
    const select = el("aReviewer");
    if (!select) {
      return;
    }

    const current = select.value;
    select.innerHTML = '<option value="">Select a reviewer</option>';

    state.reviewers.forEach((reviewer) => {
      const option = document.createElement("option");
      option.value = reviewer.reviewer_id;
      option.textContent =
        "R-" +
        reviewer.reviewer_id +
        " — " +
        reviewer.name +
        " (" +
        reviewer.expertise +
        ")";
      select.appendChild(option);
    });

    if (current) {
      select.value = current;
    }
  }

  async function loadReviewers() {
    const body = el("reviewersTableBody");

    try {
      const data = await RPRMS.apiFetch("api/editor.php?action=reviewers");
      state.reviewers = data.reviewers || [];
      renderReviewers();
      populateReviewerSelect();
    } catch (error) {
      console.error("Reviewer loading error:", error);

      if (body) {
        body.innerHTML =
          '<tr><td colspan="6">Failed to load reviewers from the database.</td></tr>';
      }
    }
  }

  /* ============================================================
     PENDING DECISIONS
     ============================================================ */

  function renderPendingDecisions() {
    const body = el("pendingDecisionsBody");
    if (!body) {
      return;
    }

    if (state.pending.length === 0) {
      body.innerHTML =
        '<tr><td colspan="6">No papers are awaiting a decision.</td></tr>';
      return;
    }

    body.innerHTML = state.pending
      .map((paper) => {
        return (
          "<tr>" +
          '<td class="mono">P-' +
          escapeHtml(paper.paper_id) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.title) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.track_name || "Unassigned") +
          "</td>" +
          "<td>" +
          escapeHtml(paper.review_count) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.avg_score === null ? "-" : paper.avg_score) +
          "</td>" +
          '<td><button class="btn-ghost decide-btn" data-paper-id="' +
          escapeHtml(paper.paper_id) +
          '">Decide</button></td>' +
          "</tr>"
        );
      })
      .join("");

    body.querySelectorAll(".decide-btn").forEach((button) => {
      button.addEventListener("click", () => {
        const navButton = document.querySelector(
          '.sb-link[data-page="decisions"]'
        );
        if (navButton) {
          navButton.click();
        }

        const select = el("dPaper");
        if (select) {
          select.value = button.dataset.paperId;
        }
      });
    });
  }

  function renderDecisionsTable() {
    const body = el("decisionsTableBody");
    if (!body) {
      return;
    }

    if (state.pending.length === 0) {
      body.innerHTML =
        '<tr><td colspan="4">No papers are awaiting a decision.</td></tr>';
      return;
    }

    body.innerHTML = state.pending
      .map((paper) => {
        return (
          "<tr>" +
          '<td class="mono">P-' +
          escapeHtml(paper.paper_id) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.title) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.avg_score === null ? "-" : paper.avg_score) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.recommendations || "No reviews yet") +
          "</td>" +
          "</tr>"
        );
      })
      .join("");
  }

  function populateDecisionSelect() {
    const select = el("dPaper");
    if (!select) {
      return;
    }

    const current = select.value;
    select.innerHTML = '<option value="">Select a paper</option>';

    state.pending.forEach((paper) => {
      const option = document.createElement("option");
      option.value = paper.paper_id;
      option.textContent = "P-" + paper.paper_id + " — " + paper.title;
      select.appendChild(option);
    });

    if (current) {
      select.value = current;
    }
  }

  async function loadPendingDecisions() {
    try {
      const data = await RPRMS.apiFetch(
        "api/editor.php?action=pending_decisions"
      );
      state.pending = data.papers || [];
      renderPendingDecisions();
      renderDecisionsTable();
      populateDecisionSelect();
    } catch (error) {
      console.error("Pending decision loading error:", error);

      const dashboardBody = el("pendingDecisionsBody");
      if (dashboardBody) {
        dashboardBody.innerHTML =
          '<tr><td colspan="6">Failed to load pending decisions.</td></tr>';
      }

      const decisionsBody = el("decisionsTableBody");
      if (decisionsBody) {
        decisionsBody.innerHTML =
          '<tr><td colspan="4">Failed to load pending decisions.</td></tr>';
      }
    }
  }

  /* ============================================================
     ASSIGN REVIEWER
     ============================================================ */

  const assignForm = el("assignForm");

  if (assignForm) {
    assignForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      setMessage(assignForm, "");

      const paperId = el("aPaper") ? el("aPaper").value : "";
      const reviewerId = el("aReviewer") ? el("aReviewer").value : "";
      const assignmentDate = el("aDate") ? el("aDate").value : "";

      if (!paperId || !reviewerId) {
        setMessage(assignForm, "Select a paper and a reviewer.");
        return;
      }

      const submitButton = assignForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const result = await RPRMS.apiFetch(
          "api/editor.php?action=assign_reviewer",
          {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
              paper_id: Number(paperId),
              reviewer_id: Number(reviewerId),
              assignment_date: assignmentDate,
            }),
          }
        );

        setMessage(
          assignForm,
          result.message || "Reviewer assigned successfully.",
          true
        );

        if (el("aPaper")) {
          el("aPaper").value = "";
        }
        if (el("aReviewer")) {
          el("aReviewer").value = "";
        }

        await Promise.all([
          loadDashboard(),
          loadPapers(),
          loadReviewers(),
          loadPendingDecisions(),
        ]);
      } catch (error) {
        setMessage(assignForm, error.message || "Could not assign reviewer.");
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }

  /* ============================================================
     RECORD DECISION
     ============================================================ */

  const decisionForm = el("decisionForm");

  if (decisionForm) {
    decisionForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      setMessage(decisionForm, "");

      const paperId = el("dPaper") ? el("dPaper").value : "";
      const finalStatus = el("dStatus") ? el("dStatus").value : "";
      const decisionDate = el("dDate") ? el("dDate").value : "";
      const remarks = el("dRemarks") ? el("dRemarks").value.trim() : "";

      if (!paperId || !finalStatus || !remarks) {
        setMessage(
          decisionForm,
          "Select a paper, choose a final status, and add remarks."
        );
        return;
      }

      const submitButton = decisionForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const result = await RPRMS.apiFetch(
          "api/editor.php?action=record_decision",
          {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
              paper_id: Number(paperId),
              final_status: finalStatus,
              decision_date: decisionDate,
              remarks: remarks,
            }),
          }
        );

        setMessage(
          decisionForm,
          result.message || "Final decision recorded successfully.",
          true
        );

        decisionForm.reset();

        if (el("dDate")) {
          el("dDate").value = todayLocal();
        }

        await Promise.all([
          loadDashboard(),
          loadPapers(),
          loadReviewers(),
          loadPendingDecisions(),
        ]);
      } catch (error) {
        setMessage(decisionForm, error.message || "Could not record decision.");
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }

  /* ============================================================
     INITIAL LOAD
     ============================================================ */

  if (el("aDate") && !el("aDate").value) {
    el("aDate").value = todayLocal();
  }

  if (el("dDate") && !el("dDate").value) {
    el("dDate").value = todayLocal();
  }

  await Promise.all([
    loadDashboard(),
    loadPapers(),
    loadReviewers(),
    loadPendingDecisions(),
  ]);
});
