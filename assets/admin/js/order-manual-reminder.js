(function () {
  'use strict';

  var cfg = window.yayrevOrderReminder || {};

  var modal               = document.getElementById('yayrev-reminder-modal');
  var templatePickerPanel = document.getElementById('yayrev-template-picker');
  var customEditorPanel   = document.getElementById('yayrev-custom-editor');
  var subtitle            = document.getElementById('yayrev-modal-subtitle');
  var tplList             = document.getElementById('yayrev-tpl-list');
  var subjectInput        = document.getElementById('yayrev-custom-subject');
  var headingInput        = document.getElementById('yayrev-custom-heading');
  var bodyInput           = document.getElementById('yayrev-custom-body');
  var msgBox              = document.getElementById('yayrev-reminder-msg');
  var backBtn             = document.getElementById('yayrev-modal-back');
  var cancelBtn           = document.getElementById('yayrev-modal-cancel');
  var closeBtn            = document.getElementById('yayrev-modal-close');
  var sendBtn             = document.getElementById('yayrev-modal-send');

  if (!modal || !cfg.restUrl) return;

  var automationTemplates    = [];
  var currentOrderId         = cfg.orderId;
  var selectedTemplateId     = null;
  var isCustomSelected       = false;
  var isCustomEditorVisible  = false;

  // Fetch automation templates once on load
  fetch(cfg.restUrl + '/automation/templates', {
    headers: { 'X-WP-Nonce': cfg.nonce },
  })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.success && Array.isArray(res.data)) {
        automationTemplates = res.data.filter(function (t) { return t.type === 'automation'; });
      }
    })
    .catch(function () {});

  // ---------------------------------------------------------------------------
  // Open / close
  // ---------------------------------------------------------------------------

  function openModal(orderId) {
    currentOrderId    = orderId;
    showTemplatePicker();
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
  }

  function closeModal() {
    modal.style.display = 'none';
    document.body.style.overflow = '';
  }

  // ---------------------------------------------------------------------------
  // Panel navigation
  // ---------------------------------------------------------------------------

  function showTemplatePicker() {
    isCustomEditorVisible  = false;
    selectedTemplateId     = null;
    isCustomSelected       = false;
    templatePickerPanel.style.display = '';
    customEditorPanel.style.display   = 'none';
    backBtn.style.display  = 'none';
    sendBtn.disabled       = true;
    sendBtn.textContent    = 'Send';
    if (subtitle) subtitle.textContent = 'Choose a template to send to the customer';
    hideMsg();
    buildTemplateList();
  }

  function showCustomEditor() {
    isCustomEditorVisible  = true;
    templatePickerPanel.style.display = 'none';
    customEditorPanel.style.display   = '';
    backBtn.style.display  = '';
    sendBtn.disabled       = false;
    sendBtn.textContent    = 'Send';
    if (subtitle) subtitle.textContent = 'Customize the email content below';

    var d = cfg.defaultTemplate || {};
    subjectInput.value = d.subject || '';
    headingInput.value = d.heading || '';
    bodyInput.value    = d.body    || '';
    hideMsg();
    subjectInput.focus();
  }

  // ---------------------------------------------------------------------------
  // Template picker
  // ---------------------------------------------------------------------------

  function buildTemplateList() {
    tplList.innerHTML = '';

    if (automationTemplates.length) {
      automationTemplates.forEach(function (tpl) {
        tplList.appendChild(makeTplBtn(tpl.id, tpl.name, tpl.subject, false));
      });
      var sep = document.createElement('div');
      sep.style.cssText = 'border-top:1px solid #e5e5e5;margin:0;';
      tplList.appendChild(sep);
    }

    tplList.appendChild(makeTplBtn('__custom__', 'Custom template', 'Write your own subject, heading, and body', true));
  }

  function makeTplBtn(id, name, sub, isCustomOption) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'yayrev-tpl-btn';
    btn.style.cssText = [
      'display:block', 'width:100%', 'padding:11px 14px',
      'text-align:left', 'border:none', 'border-bottom:1px solid #f0f0f0',
      'background:none', 'cursor:pointer', 'font-size:13px', 'line-height:1.4',
      isCustomOption ? 'color:#555;font-style:italic;' : 'color:#1d2327;',
    ].join(';');

    var icon = isCustomOption ? '&#9998; ' : '&#128233; ';
    btn.innerHTML = icon + '<strong>' + escHtml(name) + '</strong>';
    if (sub) {
      btn.innerHTML += '<br><span style="color:#787c82;font-size:12px;font-style:normal;padding-left:20px;">' + escHtml(sub) + '</span>';
    }

    btn.addEventListener('click', function () {
      Array.from(tplList.querySelectorAll('.yayrev-tpl-btn')).forEach(function (b) {
        b.classList.remove('is-selected');
      });
      btn.classList.add('is-selected');

      if (id === '__custom__') {
        selectedTemplateId  = null;
        isCustomSelected    = true;
        sendBtn.disabled    = false;
        sendBtn.textContent = 'Next →';
      } else {
        selectedTemplateId  = id;
        isCustomSelected    = false;
        sendBtn.disabled    = false;
        sendBtn.textContent = 'Send';
      }
    });

    return btn;
  }

  // ---------------------------------------------------------------------------
  // Send (template picker + custom editor)
  // ---------------------------------------------------------------------------

  sendBtn.addEventListener('click', function () {
    if (!isCustomEditorVisible && isCustomSelected) {
      showCustomEditor();
      return;
    }

    sendBtn.disabled    = true;
    sendBtn.textContent = 'Sending…';
    hideMsg();

    var payload = {};
    if (isCustomEditorVisible) {
      payload.subject = subjectInput.value.trim();
      payload.heading = headingInput.value.trim();
      payload.body    = bodyInput.value.trim();
    } else {
      payload.template_id = selectedTemplateId;
    }

    postReminder(payload);
  });

  // ---------------------------------------------------------------------------
  // Event listeners
  // ---------------------------------------------------------------------------

  backBtn.addEventListener('click', showTemplatePicker);
  cancelBtn.addEventListener('click', closeModal);
  closeBtn.addEventListener('click', closeModal);

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.yayrev-send-reminder');
    if (btn) {
      e.preventDefault();
      openModal(parseInt(btn.dataset.orderId || cfg.orderId, 10), []);
      return;
    }
    if (e.target === modal) closeModal();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal.style.display === 'flex') closeModal();
  });

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------

  function showMsg(html, type) {
    msgBox.innerHTML = html;
    msgBox.style.cssText = type === 'success'
      ? 'display:block;margin-top:14px;padding:10px 14px;border-radius:5px;background:#ecf8ee;color:#1a6a2a;font-size:13px;border-left:3px solid #00a32a;'
      : 'display:block;margin-top:14px;padding:10px 14px;border-radius:5px;background:#fcf0f1;color:#8a1f11;font-size:13px;border-left:3px solid #d63638;';
  }

  function hideMsg() {
    msgBox.style.display = 'none';
    msgBox.innerHTML     = '';
  }

  // ---------------------------------------------------------------------------
  // API call + queue-state branching
  // ---------------------------------------------------------------------------

  function postReminder(payload) {
    fetch(cfg.restUrl + '/orders/' + currentOrderId + '/send-manual-reminder', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
      body: JSON.stringify(payload),
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.success) {
          onSendSuccess(res);
          return;
        }

        // Queue-state blocks — restore button so confirm dialogs are usable
        sendBtn.disabled    = false;
        sendBtn.textContent = 'Send';

        if (res.queue_state === 'already_sent') {
          handleAlreadySent(payload, res.sent_at);
        } else if (res.queue_state === 'in_queue') {
          // @premium-start
          // Premium dispatches the queued reminder immediately (send-now).
          handleInQueue(payload, res.queue_id, res.scheduled_at);
          return;
          // @premium-end
          // Free: sending a queued reminder now is Pro-only.
          alertProOnly(res.status, res.scheduled_at);
        } else if (res.queue_state === 'blocked') {
          // Free-only state for a cancelled/failed queue (Premium sends a fresh
          // reminder server-side instead of returning this state).
          alertProOnly(res.status);
        } else {
          showMsg(res.message || 'Failed to send reminder.', 'error');
        }
      })
      .catch(function () {
        showMsg('An error occurred. Please try again.', 'error');
        sendBtn.disabled    = false;
        sendBtn.textContent = 'Send';
      });
  }

  function onSendSuccess(res) {
    showMsg('&#10003; Reminder sent successfully!', 'success');
    sendBtn.disabled    = false;
    sendBtn.textContent = 'Send';

    // Refresh WooCommerce's "Order notes" panel in place (same notes_html swap
    // WC's own order-item AJAX uses), then close the modal so the note shows.
    if (res && res.notes_html) {
      refreshOrderNotes(res.notes_html);
      setTimeout(closeModal, 1200);
    }
  }

  // Swap the order-notes list with the server-rendered WC markup.
  function refreshOrderNotes(notesHtml) {
    var current = document.querySelector('ul.order_notes');
    if (!current) return;

    var tmp = document.createElement('div');
    tmp.innerHTML = String(notesHtml).trim(); // full <ul class="order_notes">…</ul>
    var fresh = tmp.querySelector('ul.order_notes');
    if (fresh) current.innerHTML = fresh.innerHTML;
  }

  // Case already sent: ask admin to confirm a re-send
  function handleAlreadySent(originalPayload, sentAt) {
    var dateStr = sentAt ? ' (sent ' + String(sentAt).slice(0, 10) + ')' : '';
    var confirmed = window.confirm(
      'A review reminder has already been sent for this order' + dateStr + '.\n\nSend another one anyway?'
    );
    if (!confirmed) return;

    var forcedPayload = Object.assign({}, originalPayload, { force_send: true });
    sendBtn.disabled    = true;
    sendBtn.textContent = 'Sending…';
    hideMsg();
    postReminder(forcedPayload);
  }

  // Lite — a reminder already exists (queued/cancelled): inform only, no resend.
  // Manually sending in this case is a Pro-only capability.
  function alertProOnly(status, scheduledAt) {
    var statusStr = status ? String(status) : 'in the queue';
    var dateStr   = scheduledAt ? ' (scheduled for ' + String(scheduledAt).slice(0, 10) + ')' : '';
    window.alert(
      'This order already has a review reminder — status: ' + statusStr + dateStr + '.\n\n' +
      'Manually sending a reminder in this case is available in the Pro version only.'
    );
  }

  // @premium-start
  // Premium — case in queue: ask admin to send it now instead of waiting
  function handleInQueue(originalPayload, queueId, scheduledAt) {
    var dateStr = scheduledAt ? ' (scheduled for ' + String(scheduledAt).slice(0, 10) + ')' : '';
    var confirmed = window.confirm(
      'A review reminder is already scheduled for this order' + dateStr + '.\n\nSend it now instead of waiting?'
    );
    if (!confirmed) return;

    var dispatchPayload = {
      dispatch_existing_queue_id:  queueId,
    };
    sendBtn.disabled    = true;
    sendBtn.textContent = 'Sending…';
    hideMsg();
    postReminder(dispatchPayload);
  }
  // @premium-end

  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
})();
