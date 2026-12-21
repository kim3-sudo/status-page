/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Admin portal behavior. Loaded after templates/_footer.php, which loads Bootstrap.
// Requires the Quill editor (admin/admin.php includes quill.js first).
(() => {
  'use strict';

    const editors = [
      { selector: 'addincidentupdatedescription',  warning: 'addincidentplaceholderwarning' },
      { selector: 'existingincidentupdate',         warning: 'existingincidentplaceholderwarning' },
      { selector: 'plannedmaintenancemessage',      warning: 'plannedmaintenanceplaceholderwarning' },
    ];
    const placeholderPattern = /\[[a-z/ ]*\?\]/;
    editors.forEach(({ selector, warning }) => {
      const textarea = document.getElementById(selector);
      const container = document.createElement('div');
      textarea.insertAdjacentElement('afterend', container);
      const label = document.querySelector(`label[for="${selector}"]`);
      label.id = `${selector}-label`;

      const quill = new Quill(container, {
        theme: 'snow',
        placeholder: textarea.placeholder || '',
        modules: {
          toolbar: [
            ['bold', 'italic', 'underline'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            [{ align: [] }],
            ['link'],
            ['clean'],
          ],
        },
      });

      // Quill inserts a tab character for Tab and Shift+Tab, which traps keyboard
      // users in the editor (WCAG 2.1.2). Removing the bindings lets focus move on.
      delete quill.keyboard.bindings.Tab;

      // The visible label points at the hidden textarea, so name the editor itself.
      quill.root.setAttribute('role', 'textbox');
      quill.root.setAttribute('aria-multiline', 'true');
      quill.root.setAttribute('aria-labelledby', label.id);
      quill.root.setAttribute('aria-required', 'true');
      if (textarea.getAttribute('aria-describedby')) {
        quill.root.setAttribute('aria-describedby', textarea.getAttribute('aria-describedby'));
      }
      label.addEventListener('click', () => quill.focus());

      // The alignment picker is icons only.
      const toolbar = quill.getModule('toolbar').container;
      toolbar.querySelector('.ql-align .ql-picker-label').setAttribute('aria-label', 'Text alignment');
      toolbar.querySelectorAll('.ql-align .ql-picker-item').forEach((item) => {
        item.setAttribute('aria-label', `Align ${item.dataset.value || 'left'}`);
      });

      // Mirrors TinyMCE's paste_as_text: true — strip formatting from pasted content.
      quill.clipboard.addMatcher(Node.ELEMENT_NODE, (node, delta) => {
        delta.ops = [{ insert: node.innerText || '' }];
        return delta;
      });

      // Initial textarea value is authored as HTML (see plannedmaintenancemessage's
      // embedded <a> tag), so parse it the same way TinyMCE would on init.
      quill.clipboard.dangerouslyPasteHTML(textarea.value);

      quill.on('text-change', () => {
        textarea.value = quill.root.innerHTML;
        const hasPlaceholder = placeholderPattern.test(quill.getText());
        document.getElementById(warning).classList.toggle('d-block', hasPlaceholder);
        document.getElementById(warning).classList.toggle('d-none', !hasPlaceholder);
      });
    });

  // Admin navigation: mark the current panel, name it in the browser title and
  // move focus to its heading.
  const panels = document.getElementById('adminpanels');
  if (panels) {
    const baseTitle = document.title;
    panels.addEventListener('shown.bs.collapse', (event) => {
      if (event.target.parentElement !== panels) {
        return; // A service group inside a panel.
      }
      document.querySelectorAll('.admin-sidebar [data-bs-toggle="collapse"][aria-controls]').forEach((link) => {
        if (link.getAttribute('aria-controls') === event.target.id) {
          link.setAttribute('aria-current', 'page');
        } else {
          link.removeAttribute('aria-current');
        }
      });
      const heading = event.target.querySelector('h1');
      if (heading) {
        document.title = `${heading.textContent.trim()} - ${baseTitle}`;
        heading.setAttribute('tabindex', '-1');
        heading.focus();
      }
    });
  }

  // Two-factor reminder. The modal is marked on the page when the account is not enrolled.
  const twoFactorNotice = document.getElementById('twofactorwarning');
  if (twoFactorNotice && twoFactorNotice.dataset.showOnLoad === 'true') {
    new bootstrap.Modal(twoFactorNotice).show();
  }
})();
