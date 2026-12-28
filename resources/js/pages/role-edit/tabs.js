// The schedule form's tabs (role/edit.blade.php): the list beside the form and a phone's headers show one at a
// time and write its id into the address, and the page opens on the tab it was asked for. FormKit
// (partials/form-kit-script) opens the rows inside a tab and asks showSection() for the tab itself.

import { pointAt } from './form-errors.js';
import { toggleSubdomainEdit } from './schedule-url.js';

export function init() {
    const sectionLinks = document.querySelectorAll('.section-nav-link');
    const sections = document.querySelectorAll('.section-content');
    const mobileHeaders = document.querySelectorAll('.mobile-section-header');

    // Function to sync mobile accordion headers
    function syncMobileHeaders(sectionId) {
        mobileHeaders.forEach(header => {
            if (header.getAttribute('data-section') === sectionId) {
                header.classList.add('active');
            } else {
                header.classList.remove('active');
            }
        });
    }

    // Function to show a specific section and hide others
    function showSection(sectionId, preventScroll = false) {
        sections.forEach(section => {
            if (section.id === sectionId) {
                section.style.display = 'block';
            } else {
                section.style.display = 'none';
            }
        });

        // Update active link
        sectionLinks.forEach(link => {
            if (link.getAttribute('data-section') === sectionId) {
                link.classList.add('nav-active');
            } else {
                link.classList.remove('nav-active');
            }
        });

        // Sync mobile accordion headers
        syncMobileHeaders(sectionId);

        // Update URL hash
        if (history.replaceState) {
            history.replaceState(null, null, '#' + sectionId);
        } else {
            window.location.hash = sectionId;
        }

        // Prevent scroll if requested
        if (preventScroll) {
            window.scrollTo(0, 0);
        }
    }

    // Handle navigation link clicks. Pressing the tab you are on leaves its rows as they are:
    // it used to press the first inner tab, which threw away the place you were in.
    sectionLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            showSection(this.getAttribute('data-section'));
        });
    });

    // Handle mobile accordion header clicks
    mobileHeaders.forEach(header => {
        header.addEventListener('click', function() {
            showSection(this.getAttribute('data-section'));
        });
    });

    // Check if we're on a large screen
    function isLargeScreen() {
        return window.matchMedia('(min-width: 1024px)').matches;
    }

    window.FormKit.showSection = function(sectionId) {
        showSection(sectionId);
    };

    // Which tab opens. A refused save comes back with no hash, and used to open Details whatever
    // the message was about: the tab (and the row) holding the first message wins. Then the
    // link's own hash, which may name a tab, a row or a field inside one. Then the first tab.
    function initializeSections() {
        // Opening a tab or a row writes its id into the address, so what the link asked for is
        // kept first, for the email row below (a refused save opens a tab too).
        window.__formLandingHash = window.location.hash;
        const errorTabs = window.FormKit.errorSections();
        if (errorTabs.length) {
            window.FormKit.routeErrors();
            // The address editor is folded away until Edit is pressed, and a refused address has
            // its message inside it.
            const addressEditor = document.getElementById('subdomain-edit');
            if (addressEditor && addressEditor.classList.contains('hidden') && addressEditor.querySelector('ul.text-red-600, ul.text-red-400')) {
                toggleSubdomainEdit();
            }
            pointAt(errorTabs);
            window.scrollTo(0, 0);
            return;
        }
        if (! window.FormKit.openFromHash(window.location.hash)) {
            const firstSection = sections[0];
            if (firstSection) {
                showSection(firstSection.id, true);
            }
        }
        window.scrollTo(0, 0);
    }

    // Handle hash changes
    window.addEventListener('hashchange', function() {
        window.FormKit.openFromHash(window.location.hash);
    });

    // Initialize on page load
    initializeSections();
}
