/* CVMS Shared Progressive-Enhancement JS (Strict CSP Compliant — No Inline Handlers) */
(function () {
  "use strict";
  document.addEventListener("click", function (e) {
    var toggle = e.target.closest("[data-toggle-password]");
    if (!toggle) return;
    var targetId = toggle.getAttribute("data-toggle-password");
    var input = document.getElementById(targetId);
    if (!input) return;
    var showing = input.type === "text";
    input.type = showing ? "password" : "text";
    toggle.textContent = showing ? "Show" : "Hide";
  });
})();
