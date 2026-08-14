(function () {
  const form = document.getElementById('job-update-form');
  if (!form) return;

  const cancelNote = document.getElementById('cancellation_note');
  const cancelBtn = document.getElementById('cancel-job-btn');
  const container = document.getElementById('material-lines');
  const addBtn = document.getElementById('add-material-line');

  form.addEventListener('submit', function (event) {
    const submitter = event.submitter;
    if (!submitter || submitter.name !== 'status') return;

    if (submitter.value === 'completed') {
      if (!window.confirm('Mark this work order as completed?')) {
        event.preventDefault();
      }
      return;
    }

    if (submitter.value === 'cancelled') {
      const note = cancelNote ? cancelNote.value.trim() : '';
      if (note === '') {
        event.preventDefault();
        window.alert('Enter a cancellation note before cancelling this job.');
        if (cancelNote) cancelNote.focus();
        return;
      }
      if (!window.confirm('Cancel this work order?')) {
        event.preventDefault();
      }
    }
  });

  function bindRemove(btn) {
    btn.addEventListener('click', function () {
      const lines = container.querySelectorAll('.material-line');
      if (lines.length > 1) {
        btn.closest('.material-line').remove();
      }
    });
  }

  if (container) {
    container.querySelectorAll('.material-remove').forEach(bindRemove);
  }

  if (addBtn && container) {
    addBtn.addEventListener('click', function () {
      const first = container.querySelector('.material-line');
      if (!first) return;
      const clone = first.cloneNode(true);
      clone.querySelector('.material-item-select').value = '';
      clone.querySelector('.material-qty-input').value = '';
      const rm = clone.querySelector('.material-remove');
      if (rm) bindRemove(rm);
      container.appendChild(clone);
    });
  }
})();
