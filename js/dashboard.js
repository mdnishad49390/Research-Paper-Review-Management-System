/* ============================================================
   RPRMS — dashboard.js
   Shared by author.html, reviewer.html, and editor.html.
   Handles navigation, sign-out, author submission/reporting,
   and reviewer assignment/review flows.
   ============================================================ */

document.addEventListener("DOMContentLoaded", async () => {
  const bodyRole = String(document.body.dataset.role || "").toLowerCase();

  const allowedRoles = {
    author: ["AUTHOR"],
    reviewer: ["REVIEWER"],
    editor: ["EDITOR", "ADMIN"],
    admin: ["ADMIN"],
  };

  const session = await RPRMS.guardPage(allowedRoles[bodyRole] || []);
  if (!session) {
    return;
  }

  document
    .querySelectorAll("input[data-default-today]")
    .forEach((input) => {

      if (!input.value) {

        const today =
          new Date().toISOString().split("T")[0];

        input.value = today;

      }

    });
  /* ============================================================
     BASIC NAVIGATION
     ============================================================ */

  const navButtons = document.querySelectorAll(".sb-link[data-page]");
  const pages = document.querySelectorAll(".dash-page");
  const pageTitle = document.getElementById("pageTitle");

  function goToPage(pageId) {
    pages.forEach((page) => {
      page.classList.toggle("active", page.id === "page-" + pageId);
    });

    navButtons.forEach((button) => {
      button.classList.toggle("active", button.dataset.page === pageId);
    });

    const activeButton = document.querySelector(
      '.sb-link[data-page="' + pageId + '"]'
    );

    if (activeButton && pageTitle) {
      pageTitle.textContent =
        activeButton.dataset.title || activeButton.textContent.trim();
    }
  }

  navButtons.forEach((button) => {
    button.addEventListener("click", () => goToPage(button.dataset.page));
  });

  document.querySelectorAll("[data-goto]").forEach((element) => {
    element.addEventListener("click", () => goToPage(element.dataset.goto));
  });

  const signOutButton = document.querySelector(".sb-signout");
  if (signOutButton) {
    signOutButton.addEventListener("click", () => RPRMS.logout());
  }

  /* ============================================================
     SHARED HELPERS
     ============================================================ */

  const escapeHtml = RPRMS.escapeHtml;

  function setMessage(element, text, success) {
    if (!element) {
      return;
    }

    element.textContent = text || "";
    element.classList.toggle("success", Boolean(success));
  }

  function getStatusBadge(status) {
    const cleanStatus = String(status || "").trim();
    const lowerStatus = cleanStatus.toLowerCase();

    let badgeClass = "badge-review";

    if (lowerStatus === "accepted") {
      badgeClass = "badge-accepted";
    } else if (lowerStatus === "rejected") {
      badgeClass = "badge-rejected";
    } else if (lowerStatus.includes("revision")) {
      badgeClass = "badge-revision";
    } else if (lowerStatus.includes("pending")) {
      badgeClass = "badge-pending";
    } else if (lowerStatus.includes("completed")) {
      badgeClass = "badge-completed";
    } else if (lowerStatus.includes("submitted")) {
      badgeClass = "badge-submitted";
    }

    return (
      '<span class="badge ' +
      badgeClass +
      '">' +
      escapeHtml(cleanStatus) +
      "</span>"
    );
  }

  function renderPaperRows(papers, colspan) {
    if (!papers || papers.length === 0) {
      return (
        '<tr><td colspan="' +
        colspan +
        '">No papers submitted yet.</td></tr>'
      );
    }

    return papers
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
          getStatusBadge(paper.paper_status) +
          "</td>" +
          "<td>" +
          escapeHtml(paper.submission_date) +
          "</td>" +
          "</tr>"
        );
      })
      .join("");
  }

  /* ============================================================
     AUTHOR — TRACKS, PAPERS, SUBMISSION
     ============================================================ */

  async function loadTracks() {
    const select = document.getElementById("pTrack");
    if (!select) {
      return;
    }

    try {
      const data = await RPRMS.apiFetch("api/author.php?action=tracks");
      const tracks = data.tracks || [];

      select.innerHTML = '<option value="">Select a track</option>';

      tracks.forEach((track) => {
        const option = document.createElement("option");
        option.value = track.track_id;
        option.textContent = track.track_name;
        select.appendChild(option);
      });
    } catch (error) {
      select.innerHTML = '<option value="">Unable to load tracks</option>';
      console.error("Track loading error:", error);
    }
  }

  async function loadAuthorPapers() {
    const myPapersBody = document.getElementById("myPapersBody");
    const recentBody = document.getElementById("recentSubmissionsBody");

    try {
      const result = await RPRMS.apiFetch("api/author.php?action=my_papers");
      const papers = result.papers || [];

      const total = papers.length;
      const underReview = papers.filter((paper) =>
        String(paper.paper_status).toLowerCase().includes("review")
      ).length;
      const accepted = papers.filter(
        (paper) => String(paper.paper_status).toLowerCase() === "accepted"
      ).length;
      const rejected = papers.filter(
        (paper) => String(paper.paper_status).toLowerCase() === "rejected"
      ).length;

      const totals = {
        totalPapers: total,
        underReviewPapers: underReview,
        acceptedPapers: accepted,
        rejectedPapers: rejected,
      };

      Object.keys(totals).forEach((id) => {
        const element = document.getElementById(id);
        if (element) {
          element.textContent = totals[id];
        }
      });

      if (myPapersBody) {
        myPapersBody.innerHTML = renderPaperRows(papers, 5);
      }

      if (recentBody) {
        recentBody.innerHTML = renderPaperRows(papers.slice(0, 3), 5);
      }
    } catch (error) {
      console.error("Author paper loading error:", error);

      if (myPapersBody) {
        myPapersBody.innerHTML =
          '<tr><td colspan="5">Failed to load papers from the database.</td></tr>';
      }

      if (recentBody) {
        recentBody.innerHTML =
          '<tr><td colspan="5">Failed to load recent submissions.</td></tr>';
      }
    }
  }

  const submitPaperForm = document.getElementById("submitPaperForm");

  if (submitPaperForm) {
    submitPaperForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      const message = submitPaperForm.querySelector(".form-msg");
      setMessage(message, "");

      const submitButton = submitPaperForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const formData = new FormData(submitPaperForm);

        const result = await RPRMS.apiFetch(
          "api/author.php?action=submit_paper",
          {
            method: "POST",
            body: formData,
          }
        );

        setMessage(
          message,
          result.message || "Paper submitted successfully.",
          true
        );

        submitPaperForm.reset();
        await loadAuthorPapers();
      } catch (error) {
        setMessage(message, error.message || "Something went wrong.");
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }

  /* ============================================================
     REVIEWER — ASSIGNMENTS
     ============================================================ */

  let reviewerAssignments = [];

  function selectAssignmentForReview(assignmentId) {
    const assignmentSelect = document.getElementById("rAssignment");
    if (!assignmentSelect) {
      return;
    }

    assignmentSelect.value = String(assignmentId);
    goToPage("review");

    const scoreInput = document.getElementById("rScore");
    if (scoreInput) {
      window.setTimeout(() => scoreInput.focus(), 100);
    }
  }

  function attachReviewButtons(container) {
    container
      .querySelectorAll(".reviewer-review-btn")
      .forEach((button) => {
        button.addEventListener("click", () => {
          selectAssignmentForReview(button.dataset.assignmentId);
        });
      });
  }

  async function loadReviewerAssignments() {
    const pendingBody = document.getElementById("pendingAssignmentsBody");
    const allBody = document.getElementById("allAssignmentsBody");

    try {
      const result = await RPRMS.apiFetch(
        "api/reviewer.php?action=my_assignments"
      );

      reviewerAssignments = result.assignments || [];

      const pendingAssignments = reviewerAssignments.filter(
        (assignment) =>
          String(assignment.assignment_status).toLowerCase() === "pending"
      );

      const completedAssignments = reviewerAssignments.filter(
        (assignment) =>
          String(assignment.assignment_status).toLowerCase() === "completed"
      );

      const totalElement = document.getElementById("totalAssignments");
      const pendingElement = document.getElementById("pendingAssignments");
      const completedElement = document.getElementById("completedAssignments");

      if (totalElement) {
        totalElement.textContent = reviewerAssignments.length;
      }
      if (pendingElement) {
        pendingElement.textContent = pendingAssignments.length;
      }
      if (completedElement) {
        completedElement.textContent = completedAssignments.length;
      }

      if (pendingBody) {
        if (pendingAssignments.length === 0) {
          pendingBody.innerHTML =
            '<tr><td colspan="5">No pending assignments.</td></tr>';
        } else {
          pendingBody.innerHTML = pendingAssignments
            .map((assignment) => {
              return (
                "<tr>" +
                '<td class="mono">A-' +
                escapeHtml(assignment.assignment_id) +
                "</td>" +
                "<td>" +
                escapeHtml(assignment.title) +
                "</td>" +
                "<td>" +
                escapeHtml(assignment.assignment_date) +
                "</td>" +
                "<td>" +
                getStatusBadge(assignment.assignment_status) +
                "</td>" +
                '<td><button class="btn-ghost reviewer-review-btn" data-assignment-id="' +
                escapeHtml(assignment.assignment_id) +
                '">Review</button></td>' +
                "</tr>"
              );
            })
            .join("");

          attachReviewButtons(pendingBody);
        }
      }

      if (allBody) {
        if (reviewerAssignments.length === 0) {
          allBody.innerHTML =
            '<tr><td colspan="5">No assignments found.</td></tr>';
        } else {
          allBody.innerHTML = reviewerAssignments
            .map((assignment) => {
              const status = String(assignment.assignment_status).toLowerCase();
              let actionCell = "";

              if (status === "pending") {
                actionCell =
                  '<button class="btn-ghost reviewer-review-btn" data-assignment-id="' +
                  escapeHtml(assignment.assignment_id) +
                  '">Review</button>';
              } else {
                actionCell =
                  '<span class="mono">Score: ' +
                  escapeHtml(assignment.score === null ? "-" : assignment.score) +
                  "</span>";
              }

              return (
                "<tr>" +
                '<td class="mono">A-' +
                escapeHtml(assignment.assignment_id) +
                "</td>" +
                "<td>" +
                escapeHtml(assignment.title) +
                "</td>" +
                "<td>" +
                escapeHtml(assignment.assignment_date) +
                "</td>" +
                "<td>" +
                getStatusBadge(assignment.assignment_status) +
                "</td>" +
                "<td>" +
                actionCell +
                "</td>" +
                "</tr>"
              );
            })
            .join("");

          attachReviewButtons(allBody);
        }
      }

      const assignmentSelect = document.getElementById("rAssignment");
      if (assignmentSelect) {
        assignmentSelect.innerHTML =
          '<option value="">Select a pending assignment</option>';

        pendingAssignments.forEach((assignment) => {
          const option = document.createElement("option");
          option.value = assignment.assignment_id;
          option.textContent =
            "A-" + assignment.assignment_id + " — " + assignment.title;
          assignmentSelect.appendChild(option);
        });
      }
    } catch (error) {
      console.error("Reviewer assignment loading error:", error);

      if (pendingBody) {
        pendingBody.innerHTML =
          '<tr><td colspan="5">Failed to load assignments from the database.</td></tr>';
      }

      if (allBody) {
        allBody.innerHTML =
          '<tr><td colspan="5">Failed to load assignments from the database.</td></tr>';
      }
    }
  }

  /* ============================================================
     REVIEWER — SUBMIT REVIEW
     ============================================================ */

  const reviewForm = document.getElementById("reviewForm");

  if (reviewForm) {
    reviewForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      const message = reviewForm.querySelector(".form-msg");
      setMessage(message, "");

      const formData = new FormData(reviewForm);
      const data = Object.fromEntries(formData.entries());

      data.assignment_id = Number(data.assignment_id);
      data.score = Number(data.score);

      if (!data.assignment_id || !data.score) {
        setMessage(message, "Select an assignment and enter a score.");
        return;
      }

      const submitButton = reviewForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const result = await RPRMS.apiFetch(
          "api/reviewer.php?action=submit_review",
          {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(data),
          }
        );

        setMessage(
          message,
          result.message || "Review submitted successfully.",
          true
        );

        reviewForm.reset();
        await loadReviewerAssignments();
      } catch (error) {
        setMessage(message, error.message || "Unable to submit review.");
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }

  /* ============================================================
     INITIALIZE
     ============================================================ */

  if (bodyRole === "author") {
    await loadTracks();
    await loadAuthorPapers();
  }

  if (bodyRole === "reviewer") {
    await loadReviewerAssignments();
  }
});
