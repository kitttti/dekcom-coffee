// Back Office Bundle: Sidebar, Notifications, Dashboard Charts, Orders Slip Modal, Products Form
(() => {
  const SIDEBAR_PREF_KEY = 'dekcom_sidebar_collapsed';
  const DESKTOP_BP = 992;
  const toggleBtn = document.getElementById('sidebarToggleBtn');
  const toggleIcon = document.getElementById('sidebarToggleIcon');
  const sidebarEl = document.getElementById('adminSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const closeBtn = document.getElementById('sidebarCloseMobileBtn');

  function isDesktopViewport() {
    return window.innerWidth >= DESKTOP_BP;
  }

  function applyStoredDesktopSidebar() {
    try {
      document.body.classList.remove('sidebar-open', 'sidebar-mobile-open');
      if (isDesktopViewport() && localStorage.getItem(SIDEBAR_PREF_KEY) === '1') {
        document.body.classList.add('sidebar-collapsed');
      } else if (!isDesktopViewport()) {
        document.body.classList.remove('sidebar-collapsed');
      }
    } catch (_) {}
  }

  function syncSidebarUI() {
    const desktop = isDesktopViewport();
    const isExpanded = desktop
      ? !document.body.classList.contains('sidebar-collapsed')
      : document.body.classList.contains('sidebar-open');

    if (toggleIcon) {
      toggleIcon.className = !desktop && isExpanded ? 'bi bi-x-lg' : 'bi bi-list';
    }
    if (toggleBtn) {
      const label = isExpanded ? 'ซ่อนแถบเมนูด้านซ้าย' : 'เปิดแถบเมนูด้านซ้าย';
      toggleBtn.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
      toggleBtn.setAttribute('aria-label', label);
      toggleBtn.setAttribute('title', label);
      toggleBtn.classList.toggle('is-collapsed', desktop && !isExpanded);
    }
    if (sidebarEl) {
      if (!isExpanded) {
        sidebarEl.setAttribute('inert', '');
      } else {
        sidebarEl.removeAttribute('inert');
      }
    }
  }

  function closeMobileSidebar() {
    if (document.body.classList.contains('sidebar-open')) {
      document.body.classList.remove('sidebar-open');
      syncSidebarUI();
    }
  }

  applyStoredDesktopSidebar();

  toggleBtn?.addEventListener('click', () => {
    if (isDesktopViewport()) {
      const collapsed = document.body.classList.toggle('sidebar-collapsed');
      try {
        localStorage.setItem(SIDEBAR_PREF_KEY, collapsed ? '1' : '0');
      } catch (_) {}
      syncSidebarUI();
      setTimeout(() => window.dispatchEvent(new Event('resize')), 270);
    } else {
      document.body.classList.toggle('sidebar-open');
      syncSidebarUI();
    }
  });

  backdrop?.addEventListener('click', closeMobileSidebar);
  closeBtn?.addEventListener('click', closeMobileSidebar);

  document.querySelectorAll('#adminSidebar .sidebar-link').forEach((link) => {
    link.addEventListener('click', () => {
      if (!isDesktopViewport()) {
        closeMobileSidebar();
      }
    });
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
      closeMobileSidebar();
      toggleBtn?.focus();
    }
  });

  window.addEventListener('resize', () => {
    if (isDesktopViewport()) {
      document.body.classList.remove('sidebar-open');
      try {
        document.body.classList.toggle('sidebar-collapsed', localStorage.getItem(SIDEBAR_PREF_KEY) === '1');
      } catch (_) {}
    } else {
      document.body.classList.remove('sidebar-collapsed');
    }
    syncSidebarUI();
  });

  syncSidebarUI();

  // Real-time Notifications Controller
  const SEEN_KEY = 'dekcom_last_notif_id';
  let lastSeenId = parseInt(sessionStorage.getItem(SEEN_KEY) || '0', 10) || 0;
  let firstFetch = lastSeenId === 0;
  const badge = document.getElementById('notifCountBadge');
  const list = document.getElementById('notifList');
  const toastContainer = document.getElementById('toastContainer');

  function showToast(item) {
    if (!toastContainer) return;
    const isSlip = item.notif_type === 'slip_uploaded';
    const el = document.createElement('div');
    el.className = 'toast show border shadow-lg mb-2';
    el.style.borderRadius = '12px';
    el.innerHTML = `
      <div class="toast-header text-white" style="border-radius:12px 12px 0 0;background:${isSlip ? '#0f2942' : '#cc3c0a'}">
        <strong class="me-auto">${item.title}</strong>
        <button type="button" class="btn-close btn-close-white" onclick="this.closest('.toast').remove()"></button>
      </div>
      <div class="toast-body bg-white" style="border-radius:0 0 12px 12px">
        <div class="small mb-2">${item.message}</div>
        <a href="orders.php?code=${encodeURIComponent(item.order_code)}" class="btn btn-sm btn-o">ตรวจสอบออเดอร์ #${item.order_code}</a>
      </div>`;
    toastContainer.appendChild(el);
    setTimeout(() => el.remove(), 14000);
  }

  async function fetchNotifs() {
    if (!badge || !list) return;
    try {
      const res = await fetch('api_notifications.php?_=' + Date.now(), { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      const unread = data.unread_count || 0;
      badge.textContent = unread;
      badge.classList.toggle('d-none', unread === 0);

      const items = data.items || [];
      if (items.length === 0) {
        list.innerHTML = '<div class="text-muted text-center py-3">ยังไม่มีรายการแจ้งเตือน</div>';
      } else {
        list.innerHTML = items.map((n) => `
          <a href="orders.php?code=${encodeURIComponent(n.order_code)}" class="d-block text-decoration-none text-dark p-2 rounded-2 mb-1 ${n.is_read == 0 ? 'bg-warning bg-opacity-10 border border-warning border-opacity-25' : ''}">
            <div class="fw-semibold">${n.title}</div>
            <div class="text-muted" style="font-size:.78rem">${n.message}</div>
            <div class="text-muted" style="font-size:.7rem">${n.created_at}</div>
          </a>
        `).join('');
      }

      if (!firstFetch && items.length > 0 && parseInt(items[0].id, 10) > lastSeenId && items[0].is_read == 0) {
        window.playAlertChime?.(880, 1174.66, 0.14, 0.4);
        showToast(items[0]);
      }
      if (items.length > 0) {
        lastSeenId = Math.max(lastSeenId, parseInt(items[0].id, 10));
        sessionStorage.setItem(SEEN_KEY, String(lastSeenId));
      }
      firstFetch = false;
    } catch (_) {}
  }

  document.getElementById('markReadBtn')?.addEventListener('click', async (ev) => {
    ev.stopPropagation();
    await fetch('api_notifications.php', {
      method: 'POST',
      body: 'action=mark_read',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    });
    fetchNotifs();
  });

  if (badge && list) {
    fetchNotifs();
    setInterval(fetchNotifs, 4500);
  }

  // Dashboard Charts (includes/modules/dashboard.php)
  const dashEl = document.getElementById('dashboardData');
  if (dashEl && window.Chart) {
    const DATA = JSON.parse(dashEl.textContent || '{}');
    const wData = DATA.weekly || [];
    const mData = DATA.monthly || [];
    const weeklyCanvas = document.getElementById('weeklyChart');
    const monthlyCanvas = document.getElementById('monthlyChart');

    if (weeklyCanvas) {
      new Chart(weeklyCanvas, {
        type: 'bar',
        data: {
          labels: wData.map((x) => x.label),
          datasets: [{
            label: 'ยอดขาย (บาท)',
            data: wData.map((x) => x.value),
            backgroundColor: '#fc642d',
            borderRadius: 8,
          }],
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
      });
    }

    if (monthlyCanvas) {
      new Chart(monthlyCanvas, {
        type: 'line',
        data: {
          labels: mData.map((x) => x.label),
          datasets: [{
            label: 'ยอดขายรายเดือน (บาท)',
            data: mData.map((x) => x.value),
            borderColor: '#fc642d',
            backgroundColor: 'rgba(252,100,45,0.16)',
            fill: true,
            tension: 0.35,
          }],
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
      });
    }
  }

  // Orders Slip Preview Modal (includes/modules/orders.php)
  window.openSlipModal = function(src, code, amt, oid, status) {
    const wrap = document.getElementById('slipPreviewContainer');
    if (wrap) {
      wrap.innerHTML = '';
      if (src) {
        const img = document.createElement('img');
        img.id = 'slipPreviewImg';
        img.src = src;
        img.alt = 'หลักฐานสลิปออเดอร์ #' + code;
        img.className = 'img-fluid rounded-4 border';
        img.style.maxHeight = '420px';
        wrap.appendChild(img);
      }
    }
    const slipCode = document.getElementById('slipCode');
    const slipAmt = document.getElementById('slipAmt');
    if (slipCode) slipCode.textContent = code;
    if (slipAmt) slipAmt.textContent = amt;
    const f = document.getElementById('slipVerifyForm');
    if (f) {
      document.getElementById('slipOrderId').value = oid;
      f.style.display = status === 'paid' ? 'none' : 'flex';
    }
    new bootstrap.Modal('#slipModal').show();
  };

  // Products Form & Quick Panel (includes/modules/products.php)
  window.setPrice = function(v) {
    const inp = document.getElementById('pPriceInput');
    const previewPrice = document.getElementById('previewPrice');
    if (inp) inp.value = v;
    if (previewPrice) previewPrice.textContent = '฿' + v;
  };

  document.querySelectorAll('.sw-chk, .sw-chk2').forEach((chk) => {
    chk.addEventListener('change', () => chk.closest('label')?.classList.toggle('active', chk.checked));
  });

  document.getElementById('pNameInput')?.addEventListener('input', (e) => {
    const previewName = document.getElementById('previewName');
    if (previewName) previewName.textContent = e.target.value || 'ชื่อสินค้า';
  });

  document.getElementById('pPriceInput')?.addEventListener('input', (e) => {
    const previewPrice = document.getElementById('previewPrice');
    if (previewPrice) previewPrice.textContent = '฿' + (e.target.value || '0');
  });

  document.getElementById('imgFile')?.addEventListener('change', (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const textEl = document.getElementById('fileChosenText');
    if (textEl) textEl.textContent = 'ไฟล์ที่เลือก: ' + file.name;
    const reader = new FileReader();
    reader.onload = (ev) => {
      const previewImg = document.getElementById('previewImg');
      if (previewImg) {
        const picSource = previewImg.closest('picture')?.querySelector('source');
        if (picSource) picSource.remove();
        previewImg.src = ev.target.result;
      }
    };
    reader.readAsDataURL(file);
  });
})();
