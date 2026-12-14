/* ==========================================================================
   CVMS Phase 2 Static Prototype Controller (Zero Backend / Zero Database)
   Drives screen switching, state previews, conditional forms, and modals
   ========================================================================== */

(function () {
  "use strict";

  function activateScreen(screenId) {
    if (!screenId) return;
    document.querySelectorAll(".proto-screen").forEach(function (el) {
      el.classList.toggle("is-active", el.id === screenId);
    });
    document.querySelectorAll("[data-go-screen]").forEach(function (btn) {
      btn.classList.toggle("is-active", btn.getAttribute("data-go-screen") === screenId);
    });
    var adminShell = document.getElementById("adminShell");
    if (adminShell) {
      adminShell.style.display = screenId === "AP-01" ? "none" : "";
    }
    var policeNav = document.querySelector(".police-nav-strip");
    if (policeNav) {
      policeNav.style.display = (screenId === "PP-01" || screenId === "PP-02") ? "none" : "";
    }
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  document.addEventListener("click", function (e) {
    // Screen switcher buttons & links
    var screenTrigger = e.target.closest("[data-go-screen]");
    if (screenTrigger) {
      e.preventDefault();
      activateScreen(screenTrigger.getAttribute("data-go-screen"));
      var sidebar = document.getElementById("adminSidebar");
      if (sidebar) sidebar.classList.remove("is-open");
      return;
    }

    // Modal open/close triggers
    var modalOpen = e.target.closest("[data-open-modal]");
    if (modalOpen) {
      e.preventDefault();
      var modal = document.getElementById(modalOpen.getAttribute("data-open-modal"));
      if (modal) modal.classList.add("is-open");
      return;
    }

    var modalClose = e.target.closest("[data-close-modal]");
    if (modalClose) {
      e.preventDefault();
      var target = modalClose.closest(".cvms-backdrop, .cvms-drawer-wrap");
      if (target) target.classList.remove("is-open");
      return;
    }

    // Category / Purpose card selection highlighting
    var selectCard = e.target.closest("[data-select-group]");
    if (selectCard) {
      var group = selectCard.getAttribute("data-select-group");
      document.querySelectorAll('[data-select-group="' + group + '"]').forEach(function (c) {
        c.classList.remove("is-selected");
      });
      selectCard.classList.add("is-selected");
      var radio = selectCard.querySelector('input[type="radio"]');
      if (radio) {
        radio.checked = true;
        radio.dispatchEvent(new Event("change", { bubbles: true }));
      }
    }

    // Toggle Tabs
    var tabBtn = e.target.closest("[data-tab-target]");
    if (tabBtn) {
      var tabWrap = tabBtn.closest("[data-tab-container]");
      if (tabWrap) {
        var targetId = tabBtn.getAttribute("data-tab-target");
        tabWrap.querySelectorAll("[data-tab-target]").forEach(function (t) {
          t.classList.toggle("is-active", t === tabBtn);
        });
        tabWrap.querySelectorAll("[data-tab-panel]").forEach(function (p) {
          p.style.display = p.id === targetId ? "block" : "none";
        });
      }
    }
  });

  // Escape closes open modals/drawers
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      document.querySelectorAll(".cvms-backdrop.is-open, .cvms-drawer-wrap.is-open").forEach(function (el) {
        el.classList.remove("is-open");
      });
    }
  });

  // Visitor Portal Interactive Toggles (Self vs On-Behalf, CNR vs Fallback, Purpose)
  document.addEventListener("change", function (e) {
    if (e.target.name === "primary_cat") {
      var othersSub = document.getElementById("othersSubPanel");
      if (othersSub) {
        othersSub.style.display = e.target.value === "OTHERS" ? "block" : "none";
      }
      var btnContinue = document.getElementById("catContinueBtn");
      if (btnContinue) {
        btnContinue.setAttribute("data-go-screen", e.target.value === "LITIGANT" ? "VP-03" : "VP-08");
      }
    }

    if (e.target.name === "litigant_mode") {
      var onBehalfPanel = document.getElementById("applicantOnBehalfBlock");
      if (onBehalfPanel) {
        onBehalfPanel.style.display = e.target.value === "ON_BEHALF" ? "block" : "none";
      }
    }

    if (e.target.name === "visit_purpose") {
      var hearingNote = document.getElementById("purposeHearingBlock");
      var advocateBlock = document.getElementById("purposeAdvocateBlock");
      var otherBlock = document.getElementById("purposeOtherBlock");
      if (hearingNote) hearingNote.style.display = e.target.value === "CASE_HEARING" ? "block" : "none";
      if (advocateBlock) advocateBlock.style.display = e.target.value === "ADVOCATE_VISIT" ? "block" : "none";
      if (otherBlock) otherBlock.style.display = e.target.value === "OTHER_LEGITIMATE" ? "block" : "none";
    }

    if (e.target.id === "othersSubSelect") {
      var obsNotice = document.getElementById("observerApprovalNotice");
      var obsFields = document.getElementById("observerCaseFields");
      var isObs = e.target.value === "COURT_OBSERVER";
      if (obsNotice) obsNotice.style.display = isObs ? "flex" : "none";
      if (obsFields) obsFields.style.display = isObs ? "block" : "none";
    }

    // Police gate ID verify checkbox toggle
    if (e.target.id === "policeInCheck") {
      var btnIn = document.getElementById("btnConfirmIn");
      if (btnIn) btnIn.disabled = !e.target.checked;
    }
    if (e.target.id === "policeOutCheck") {
      var btnOut = document.getElementById("btnConfirmOut");
      if (btnOut) btnOut.disabled = !e.target.checked;
    }

    // Admin Employee verification checkbox toggle
    if (e.target.id === "empOrigDocVerify") {
      var btnEmp = document.getElementById("btnApproveEmployee");
      if (btnEmp) btnEmp.disabled = !e.target.checked;
    }
  });

  // Expose simple prototype helpers for CNR state simulation & sidebar toggle
  window.cvmsProto = {
    toggleSidebar: function () {
      var sb = document.getElementById("adminSidebar");
      if (sb) sb.classList.toggle("is-open");
    },
    setCnrState: function (mode) {
      var ver = document.getElementById("cnrVerifiedCard");
      var fb = document.getElementById("cnrFallbackCard");
      var err = document.getElementById("cnrNotFoundAlert");
      if (ver) ver.style.display = mode === "verified" ? "block" : "none";
      if (fb) fb.style.display = mode === "fallback" ? "block" : "none";
      if (err) err.style.display = mode === "notfound" ? "flex" : "none";
    },
    setOcrState: function (mode) {
      var proc = document.getElementById("ocrLoadingPanel");
      var rev = document.getElementById("ocrReviewPanel");
      var maskWarn = document.getElementById("ocrUnmaskedAlert");
      if (proc) proc.style.display = mode === "loading" ? "block" : "none";
      if (rev) rev.style.display = mode === "loading" ? "none" : "grid";
      if (maskWarn) maskWarn.style.display = mode === "unmasked" ? "flex" : "none";
    }
  };
})();
