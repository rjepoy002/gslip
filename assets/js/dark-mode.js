/*
 * e-GSlip Dark Mode
 * Visual-only feature. Does not modify application/business logic.
 */

(function () {
    "use strict";

    const STORAGE_KEY = "egslip-dark-mode";

    function applyDarkMode(enabled) {
        // Apply dark mode to the page
        document.body.classList.toggle("dark-mode", enabled);
        document.documentElement.classList.remove("dark-mode-preload");

        // Get dark mode toggle button
        const toggle = document.getElementById("darkModeToggle");

        if (!toggle) {
            return;
        }

        // Update icon
        const icon = toggle.querySelector("i");

        if (icon) {
            icon.className = enabled
                ? "bi bi-sun-fill"
                : "bi bi-moon-fill";
        }

        toggle.setAttribute('aria-checked', String(enabled));

        // Update tooltip
        toggle.setAttribute(
            "title",
            enabled
                ? "Light Mode"
                : "Dark Mode"
        );
    }

    function initDarkMode() {
        // Get saved preference
        let savedMode;
        try { savedMode = localStorage.getItem(STORAGE_KEY); } catch {}

        const isDarkMode = savedMode === "true";

        // Apply saved preference
        applyDarkMode(isDarkMode);

        // Get toggle button
        const toggle = document.getElementById("darkModeToggle");

        if (!toggle) {
            return;
        }

        // Prevent duplicate event handlers
        if (toggle.dataset.darkModeInitialized === "true") {
            return;
        }

        toggle.dataset.darkModeInitialized = "true";

        // Toggle dark mode
        toggle.addEventListener("click", function () {
            const nextMode =
                !document.body.classList.contains("dark-mode");

            try { localStorage.setItem(STORAGE_KEY, String(nextMode)); } catch {}

            // Apply new mode
            applyDarkMode(nextMode);
        });
    }

    // Initialize after DOM is ready
    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            initDarkMode
        );
    } else {
        initDarkMode();
    }

})();