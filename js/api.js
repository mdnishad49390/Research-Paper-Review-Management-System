/* ============================================================
   RPRMS — api.js
   Shared fetch/session/CSRF/escape helpers.
   Load this before dashboard.js, editor.js, or auth.js.
   ============================================================ */

(function () {
  "use strict";

  let sessionPromise = null;
  let csrfToken = "";

  function roleHome(role) {
    switch (String(role || "").toUpperCase()) {
      case "AUTHOR":
        return "author.html";
      case "REVIEWER":
        return "reviewer.html";
      case "EDITOR":
        return "editor.html";
      case "ADMIN":
        return "admin.html";
      default:
        return "index.html";
    }
  }

  async function fetchSession(force) {
    if (!sessionPromise || force) {
      sessionPromise = fetch("api/auth.php?action=session", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      })
        .then((response) => response.json())
        .catch(() => ({ authenticated: false, csrf_token: "" }));
    }

    return sessionPromise;
  }

  async function ensureCsrf() {
    if (!csrfToken) {
      const session = await fetchSession();
      csrfToken = session.csrf_token || "";
    }

    return csrfToken;
  }

  async function apiFetch(url, options) {
    const opts = Object.assign({}, options || {});
    opts.credentials = "same-origin";
    opts.headers = Object.assign({ Accept: "application/json" }, opts.headers || {});

    const method = String(opts.method || "GET").toUpperCase();

    if (method !== "GET" && method !== "HEAD") {
      const token = await ensureCsrf();
      if (token) {
        opts.headers["X-CSRF-Token"] = token;
      }
    }

    const response = await fetch(url, opts);

    let data;
    try {
      data = await response.json();
    } catch (error) {
      data = { success: false, error: "Unexpected server response." };
    }

    if (response.status === 401) {
      window.location.replace("index.html");
      throw new Error("Authentication required.");
    }

    if (!response.ok || data.success === false) {
      throw new Error(data.error || "Request failed (" + response.status + ").");
    }

    return data;
  }

  function escapeHtml(value) {
    return String(value === null || value === undefined ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function initials(name) {
    const parts = String(name || "")
      .trim()
      .split(/\s+/)
      .filter(Boolean);

    if (parts.length === 0) {
      return "??";
    }

    if (parts.length === 1) {
      return parts[0].slice(0, 2).toUpperCase();
    }

    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
  }

  function renderUser(session) {
    if (!session) {
      return;
    }

    const name = session.display_name || session.username || "";
    const nameEl = document.querySelector(".topbar-user span");
    const avatarEl = document.querySelector(".topbar-user .avatar");

    if (nameEl) {
      nameEl.textContent = name;
    }

    if (avatarEl) {
      avatarEl.textContent = initials(name);
    }
  }

  async function guardPage(roles) {
    const session = await fetchSession();

    if (!session.authenticated) {
      window.location.replace("index.html");
      return null;
    }

    const allowed = (Array.isArray(roles) ? roles : []).map((role) =>
      String(role).toUpperCase()
    );

    if (
      allowed.length > 0 &&
      allowed.indexOf(String(session.role).toUpperCase()) === -1
    ) {
      window.location.replace(roleHome(session.role));
      return null;
    }

    renderUser(session);
    return session;
  }

  async function logout() {
    try {
      await apiFetch("api/auth.php?action=logout", { method: "POST" });
    } catch (error) {
      // Redirect even if the session had already expired.
    }

    window.location.replace("index.html");
  }

  window.RPRMS = {
    fetchSession: fetchSession,
    ensureCsrf: ensureCsrf,
    apiFetch: apiFetch,
    escapeHtml: escapeHtml,
    renderUser: renderUser,
    guardPage: guardPage,
    roleHome: roleHome,
    logout: logout,
  };
})();
