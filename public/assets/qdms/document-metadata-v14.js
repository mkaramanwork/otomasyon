/* MK QDMS Studio V1.4 — controls for manual document metadata. */
(() => {
  'use strict';
  const form = document.getElementById('qdms-document-form');
  if (!form) return;
  for (const checkbox of form.querySelectorAll('[data-meta-toggle]')) {
    const target = document.getElementById(checkbox.dataset.metaToggle);
    if (!target) continue;
    const sync = () => {
      target.disabled = !checkbox.checked;
      target.required = checkbox.checked;
      if (checkbox.checked && target.type === 'number' && target.value === '') target.value = '0';
    };
    checkbox.addEventListener('change', sync);
    sync();
  }
})();
