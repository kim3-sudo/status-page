/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Admin portal behavior. Loaded after templates/_footer.php, which loads Bootstrap.
// Requires the Quill editor (admin/admin.php includes quill.js first).
(() => {
  'use strict';

  // Refused form: fill it in again with what was typed. This runs before the editors
  // below start, because Quill reads its starting text from the textarea.
  // True when a refused form reopened its dialog. The two-factor reminder then waits for
  // the next page load, so the two dialogs do not stack.
  let dialogRestored = false;
  const restoreRefusedForm = () => {
    const keepNode = document.getElementById('admin-keep');
    if (!keepNode) {
      return;
    }
    let keep;
    try {
      keep = JSON.parse(keepNode.textContent);
    } catch (error) {
      return;
    }
    const fields = keep.fields || {};
    const forms = Array.from(document.querySelectorAll('form[action]'))
      .filter((form) => form.getAttribute('action') === keep.form);
    // Several forms can share an action (one edit form per monitor). Pick the one whose
    // hidden fields match what was posted.
    const matches = (form) => Array.from(form.querySelectorAll('input[type="hidden"][name]'))
      .every((input) => !(input.name in fields) || String(fields[input.name]) === input.value);
    const form = forms.find(matches) || forms[0];
    if (!form) {
      return;
    }
    // PHP reads a field named affectedservices[] as $_POST['affectedservices'], so the
    // brackets are dropped to find the value that was kept.
    const valueOf = (name) => {
      const value = fields[name.replace(/\[\]$/, '')];
      if (value === undefined) {
        return undefined;
      }
      return Array.isArray(value) ? value.map(String) : [String(value)];
    };
    form.querySelectorAll('input, select, textarea').forEach((control) => {
      if (!control.name || control.type === 'hidden' || control.type === 'password' || control.type === 'file') {
        return;
      }
      const values = valueOf(control.name);
      if (control.type === 'checkbox' || control.type === 'radio') {
        // An unchecked box is not posted at all, so absence means unchecked.
        control.checked = values !== undefined && values.includes(control.value);
      } else if (values !== undefined && values.length > 0) {
        control.value = values[0];
      }
    });
    // Reveal where the form is: a details element or a modal.
    const details = form.closest('details');
    if (details) {
      details.open = true;
    }
    const modal = form.closest('.modal');
    if (modal && window.bootstrap) {
      bootstrap.Modal.getOrCreateInstance(modal).show();
      dialogRestored = true;
    }
  };
  restoreRefusedForm();

  const editors = [
    { selector: 'addincidentupdatedescription',  warning: 'addincidentplaceholderwarning' },
    { selector: 'existingincidentupdate',         warning: 'existingincidentplaceholderwarning' },
    { selector: 'plannedmaintenancemessage',      warning: 'plannedmaintenanceplaceholderwarning' },
  ];
  const placeholderPattern = /\[[a-z/ ]*\?\]/;
  editors.forEach(({ selector, warning }) => {
    const textarea = document.getElementById(selector);
    if (!textarea) {
      return;
    }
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

  // Admin navigation. The open panel is kept in the URL hash, so a reload or a link
  // returns to the same panel. Each panel is named in the browser title, and focus moves
  // to its heading when it opens.
  const panels = document.getElementById('adminpanels');
  const menu = document.getElementById('adminmenu');
  const baseTitle = document.title;
  const sidebarButtonFor = (id) => document.querySelector(`.admin-sidebar [aria-controls="${id}"]`);
  const isPanel = (id) => Boolean(id) && Array.from(panels.children).some((el) => el.id === id && el.classList.contains('collapse'));

  const markCurrent = (id) => {
    document.querySelectorAll('.admin-sidebar [data-bs-toggle="collapse"][aria-controls]').forEach((button) => {
      if (button.getAttribute('aria-controls') === id) {
        button.setAttribute('aria-current', 'page');
      } else {
        button.removeAttribute('aria-current');
      }
    });
  };

  // A panel shown from the URL hash, or from a message link. Opens the sidebar group that
  // holds its button first, so the button is visible.
  const showPanel = (id) => {
    if (!isPanel(id)) {
      return false;
    }
    const button = sidebarButtonFor(id);
    const group = button ? button.closest('.collapse:not(#adminmenu)') : null;
    if (group && window.bootstrap) {
      bootstrap.Collapse.getOrCreateInstance(group, { toggle: false }).show();
    }
    const target = document.getElementById(id);
    bootstrap.Collapse.getOrCreateInstance(target, { toggle: false }).show();
    return true;
  };

  // After an action, the message is the first thing to read, so focus moves to it once.
  // Otherwise focus goes to the heading of the panel that opened.
  const flash = document.querySelector('.admin-flash');
  let pendingFlash = flash;
  if (flash) {
    flash.setAttribute('tabindex', '-1');
  }

  if (panels && window.bootstrap) {
    // Set the current item, the URL and the title, and move focus.
    panels.addEventListener('shown.bs.collapse', (event) => {
      if (event.target.parentElement !== panels) {
        return; // A service group inside a panel.
      }
      const id = event.target.id;
      markCurrent(id);
      if (window.location.hash !== `#${id}`) {
        history.replaceState(null, '', `#${id}`);
      }
      const heading = event.target.querySelector('h1');
      if (heading) {
        document.title = `${heading.textContent.trim()} - ${baseTitle}`;
      }
      if (pendingFlash) {
        pendingFlash.focus();
        pendingFlash = null;
      } else if (heading) {
        heading.setAttribute('tabindex', '-1');
        heading.focus();
      }
      // On a phone the menu sits above the content. Close it once a panel is chosen.
      if (menu && menu.classList.contains('show') && window.matchMedia('(max-width: 767.98px)').matches) {
        bootstrap.Collapse.getOrCreateInstance(menu, { toggle: false }).hide();
      }
    });

    window.addEventListener('hashchange', () => {
      showPanel(window.location.hash.slice(1));
    });

    // Open the panel named in the URL, if any. Otherwise the overview, which is already open.
    markCurrent(document.querySelector('#adminpanels > .collapse.show')?.id || 'overview');
    if (window.location.hash) {
      showPanel(window.location.hash.slice(1));
    }
    // If no panel opened (the overview was already showing), no shown event will move focus.
    setTimeout(() => {
      if (pendingFlash) {
        pendingFlash.focus();
        pendingFlash = null;
      }
    }, 50);
  }

  // Service groups: a Select all / Clear all button at the top of each group's list.
  document.querySelectorAll('.accordion-item').forEach((item) => {
    const body = item.querySelector('.accordion-body');
    const boxes = body ? Array.from(body.querySelectorAll('input[type="checkbox"]')) : [];
    if (boxes.length === 0) {
      return;
    }
    const groupName = item.querySelector('.accordion-button')?.textContent.trim() || 'this group';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-outline-secondary mb-2';
    const update = () => {
      const allChecked = boxes.every((box) => box.checked);
      button.textContent = allChecked ? 'Clear all' : 'Select all';
      button.setAttribute('aria-label', `${allChecked ? 'Clear all' : 'Select all'} services in ${groupName}`);
    };
    button.addEventListener('click', () => {
      const allChecked = boxes.every((box) => box.checked);
      boxes.forEach((box) => { box.checked = !allChecked; });
      update();
    });
    boxes.forEach((box) => box.addEventListener('change', update));
    update();
    body.prepend(button);
  });

  // Two-factor reminder. The modal is marked on the page when the account is not enrolled.
  const twoFactorNotice = document.getElementById('twofactorwarning');
  if (twoFactorNotice && twoFactorNotice.dataset.showOnLoad === 'true' && !dialogRestored) {
    new bootstrap.Modal(twoFactorNotice).show();
  }
})();
