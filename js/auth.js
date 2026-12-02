/* ============================================================
   RPRMS — auth.js
   Login / registration + institutional tab switching.
   ============================================================ */

function togglePasswordVisibility(targetId, button) {
  const input = document.getElementById(targetId);
  if (!input || !button) return;

  const visible = input.type === "password";
  input.type = visible ? "text" : "password";

  const openIcon = button.querySelector(".eye-open");
  const closedIcon = button.querySelector(".eye-closed");
  if (openIcon) openIcon.style.display = visible ? "none" : "";
  if (closedIcon) closedIcon.style.display = visible ? "" : "none";
}

document.addEventListener("DOMContentLoaded", async () => {
  const existingSession = await RPRMS.fetchSession();

  if (existingSession.authenticated) {
    window.location.replace(RPRMS.roleHome(existingSession.role));
    return;
  }

  const tabButtons = document.querySelectorAll(".tab-btn");
  const panes = {
    login: document.getElementById("pane-login"),
    register: document.getElementById("pane-register"),
  };
  const formTitle = document.getElementById("formTitle");
  const formSub = document.getElementById("formSub");

  const titles = {
    login: ["Sign in", "Enter your credentials to access your dashboard."],
    register: ["Create an author account", "Register to submit papers for review."],
  };

  function switchTab(tab) {
    tabButtons.forEach((button) => {
      button.classList.toggle("active", button.dataset.tab === tab);
    });

    Object.keys(panes).forEach((key) => {
      if (panes[key]) {
        panes[key].classList.toggle("active", key === tab);
      }
    });

    if (formTitle && formSub && titles[tab]) {
      formTitle.textContent = titles[tab][0];
      formSub.textContent = titles[tab][1];
    }
  }

  tabButtons.forEach((button) => {
    button.addEventListener("click", () => switchTab(button.dataset.tab));
  });

  /* ---------------- Sign in ---------------- */

  const loginForm = document.getElementById("loginForm");
  const loginMsg = document.getElementById("loginMsg");
  const loginAlert = document.getElementById("loginAlert");

  function showMessage(messageElement, alertElement, message, success) {
    if (messageElement) {
      messageElement.textContent = message;
      messageElement.classList.toggle("success", Boolean(success));
    }

    if (alertElement) {
      alertElement.textContent = message;
      alertElement.classList.toggle("success", Boolean(success));
      alertElement.classList.toggle("error", Boolean(message) && !success);
      alertElement.style.display = message ? "flex" : "none";
    }
  }

  if (loginForm) {
    loginForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      showMessage(loginMsg, loginAlert, "", false);

      const username = document.getElementById("loginUser").value.trim();
      const password = document.getElementById("loginPass").value;

      if (!username || !password) {
        showMessage(loginMsg, loginAlert, "Enter your username/email and password.", false);
        return;
      }

      const submitButton = loginForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const csrf = await RPRMS.ensureCsrf();

        const response = await fetch("api/auth.php?action=login", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": csrf,
          },
          body: JSON.stringify({ username, password }),
        });

        const data = await response
          .json()
          .catch(() => ({ success: false, error: "Unexpected server response." }));

        if (!response.ok || !data.success) {
          showMessage(loginMsg, loginAlert, data.error || "Invalid username/email or password.", false);
          return;
        }

        window.location.href = data.redirect || RPRMS.roleHome(data.role);
      } catch (error) {
        showMessage(loginMsg, loginAlert, "Could not reach the server. Please try again.", false);
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }

  /* ---------------- Register (Author) ---------------- */

  const registerForm = document.getElementById("registerForm");
  const registerMsg = document.getElementById("registerMsg");
  const registerAlert = document.getElementById("registerAlert");

  if (registerForm) {
    registerForm.addEventListener("submit", async (event) => {
      event.preventDefault();

      showMessage(registerMsg, registerAlert, "", false);

      const name = document.getElementById("regName").value.trim();
      const email = document.getElementById("regEmail").value.trim();
      const affiliation = document.getElementById("regAffil").value.trim();
      const username = document.getElementById("regUser").value.trim();
      const password = document.getElementById("regPass").value;
      const password2 = document.getElementById("regPass2").value;

      if (!name || !email || !username || !password) {
        showMessage(registerMsg, registerAlert, "Fill in all required fields.", false);
        return;
      }

      if (password.length < 8) {
        showMessage(registerMsg, registerAlert, "Password must be at least 8 characters long.", false);
        return;
      }

      if (password !== password2) {
        showMessage(registerMsg, registerAlert, "Passwords do not match.", false);
        return;
      }

      const submitButton = registerForm.querySelector('button[type="submit"]');
      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const csrf = await RPRMS.ensureCsrf();

        const response = await fetch("api/auth.php?action=register", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": csrf,
          },
          body: JSON.stringify({
            name,
            email,
            affiliation,
            username,
            password,
            password2,
          }),
        });

        const data = await response
          .json()
          .catch(() => ({ success: false, error: "Unexpected server response." }));

        if (!response.ok || !data.success) {
          showMessage(registerMsg, registerAlert, data.error || "Could not create account.", false);
          return;
        }

        showMessage(
          registerMsg,
          registerAlert,
          data.message || "Account created — you can sign in now.",
          true
        );
        registerForm.reset();

        const loginUser = document.getElementById("loginUser");
        if (loginUser) {
          loginUser.value = username;
        }

        window.setTimeout(() => switchTab("login"), 700);
      } catch (error) {
        showMessage(registerMsg, registerAlert, "Could not reach the server. Please try again.", false);
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
        }
      }
    });
  }
});
