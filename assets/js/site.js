// Public Storefront Bundle: Navbar, Ready Polling, Menu, Payment, Track, Profile Reorder
(() => {
  try {
    localStorage.removeItem('dekcom_recent_orders');
  } catch (_) {}

  window.closeMobileNav = function() {
    const panel = document.getElementById('mobileNavPanel');
    const btn = document.getElementById('mobileNavBtn');
    const icon = document.getElementById('mobileNavIcon');
    if (panel) panel.classList.remove('open');
    document.body.classList.remove('mobile-nav-open');
    if (btn) {
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', 'เปิดเมนูนำทาง');
    }
    if (icon) icon.className = 'bi bi-list';
  };

  window.toggleMobileNav = function(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    const panel = document.getElementById('mobileNavPanel');
    const btn = document.getElementById('mobileNavBtn');
    const icon = document.getElementById('mobileNavIcon');
    if (!panel || !btn) return;
    const isOpen = panel.classList.toggle('open');
    document.body.classList.toggle('mobile-nav-open', isOpen);
    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    btn.setAttribute('aria-label', isOpen ? 'ปิดเมนูนำทาง' : 'เปิดเมนูนำทาง');
    if (icon) icon.className = isOpen ? 'bi bi-x-lg' : 'bi bi-list';
  };

  window.syncNavCartBadge = function() {
    const badge = document.getElementById('navCartBadge');
    const btn = document.getElementById('navCartBtn');
    if (!badge && !btn) return;
    let count = 0;
    try {
      const items = JSON.parse(localStorage.getItem('dekcom_cart_v2') || '[]');
      if (Array.isArray(items)) {
        count = items.reduce((sum, it) => sum + (parseInt(it?.qty, 10) || 0), 0);
      }
    } catch (_) {}
    if (badge) {
      badge.textContent = String(count);
      badge.classList.toggle('d-none', count <= 0);
    }
    if (btn) {
      btn.setAttribute('aria-label', count > 0 ? `เปิดตะกร้าคำสั่งซื้อ (${count} แก้ว)` : 'เปิดตะกร้าคำสั่งซื้อ');
    }
  };

  function fallbackCopy(text, onDone) {
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
      onDone();
    } catch (_) {}
  }

  // Prevent mobile Back/Forward bfcache from restoring a blurred, pointer-locked page
  window.addEventListener('pageshow', () => {
    window.closeMobileNav();
    window.syncNavCartBadge();
  });
  window.addEventListener('pagehide', () => window.closeMobileNav());
  window.addEventListener('storage', (e) => {
    if (!e.key || e.key === 'dekcom_cart_v2') {
      window.syncNavCartBadge();
    }
  });

  document.addEventListener('click', (e) => {
    const navCartTrigger = e.target.closest?.('[data-nav-cart]');
    if (navCartTrigger && window.openOrderTray) {
      e.preventDefault();
      window.closeMobileNav();
      window.openOrderTray();
      return;
    }

    const panel = document.getElementById('mobileNavPanel');
    const nav = document.querySelector('.site-navbar');
    if (panel && panel.classList.contains('open') && nav && !nav.contains(e.target)) {
      window.closeMobileNav();
    }

    // One-tap Copy Order Code / PromptPay ID across pay.php & track.php
    const copyBtn = e.target.closest?.('[data-copy-code]');
    if (copyBtn) {
      e.preventDefault();
      const code = copyBtn.getAttribute('data-copy-code') || '';
      if (!code) return;
      const done = () => {
        if (!copyBtn.dataset.origHtml) {
          copyBtn.dataset.origHtml = copyBtn.innerHTML;
        }
        copyBtn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> คัดลอกแล้ว';
        clearTimeout(copyBtn._copyTimer);
        copyBtn._copyTimer = setTimeout(() => {
          if (copyBtn.dataset.origHtml) copyBtn.innerHTML = copyBtn.dataset.origHtml;
        }, 2000);
      };
      if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(code).then(done).catch(() => fallbackCopy(code, done));
      } else {
        fallbackCopy(code, done);
      }
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      window.closeMobileNav();
    }
  });

  window.addEventListener('resize', () => {
    if (window.innerWidth >= 992) {
      window.closeMobileNav();
    }
  });

  async function pollCustomerReadyStatus() {
    try {
      const res = await fetch('customer_status.php?_=' + Date.now(), { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();

      const readyCount = data.ready_count || 0;
      const waitingCount = data.waiting_count || 0;
      const readyOrders = data.ready_orders || [];

      const navReady = document.getElementById('navReadySymbol');
      const navWait = document.getElementById('navWaitSymbol');
      const mobDot = document.getElementById('mobileNavReadyDot');
      const mobTopPill = document.getElementById('mobileTopQueuePill');
      const mobTopText = document.getElementById('mobileTopQueueText');
      const banner = document.getElementById('globalReadyBanner');
      const codeSpan = document.getElementById('globalReadyCode');
      const linkEl = document.getElementById('globalReadyLink');

      if (navReady) navReady.classList.toggle('d-none', readyCount === 0);
      if (mobDot) mobDot.classList.toggle('d-none', readyCount === 0);
      if (mobTopPill) {
        mobTopPill.classList.toggle('d-none', readyCount === 0 && waitingCount === 0);
        mobTopPill.classList.toggle('is-ready', readyCount > 0);
        const pillIcon = mobTopPill.querySelector('i');
        if (pillIcon) pillIcon.className = readyCount > 0 ? 'bi bi-bell-fill' : 'bi bi-cup-hot-fill';
        if (mobTopText) mobTopText.textContent = readyCount > 0 ? 'พร้อมรับ!' : `รอ ${waitingCount} คิว`;
      }
      if (navWait) {
        navWait.textContent = String(waitingCount);
        navWait.classList.toggle('d-none', !(readyCount === 0 && waitingCount > 0));
      }

      if (banner) {
        if (readyCount > 0 && readyOrders[0]) {
          const firstCode = readyOrders[0].code;
          if (codeSpan) codeSpan.textContent = '#' + firstCode;
          if (linkEl) linkEl.href = 'track.php?c=' + encodeURIComponent(firstCode) + '&ticket=1';
          banner.classList.remove('d-none');

          const chimeKey = 'dekcom_ready_notified_' + firstCode;
          if (!sessionStorage.getItem(chimeKey)) {
            sessionStorage.setItem(chimeKey, '1');
            window.playAlertChime?.(784, 1046.5, 0.15, 0.45);
          }
        } else {
          banner.classList.add('d-none');
        }
      }
    } catch (_) {}
  }

  // Menu Page Controller (index.php)
  function initMenuPage() {
    const swModalEl = document.getElementById('sweetModal');
    const trayPanel = document.getElementById('orderTrayPanel');
    if (!document.getElementById('menuGrid') || !swModalEl || !trayPanel) return;

    const STORAGE_KEY = 'dekcom_cart_v2';
    const DRAFT_KEY = 'dekcom_cart_draft';
    const $ = (s) => document.querySelector(s);
    const escAttr = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const swModal = new bootstrap.Modal(swModalEl);
    const trayBackdrop = document.getElementById('orderTrayBackdrop');
    const closeTrayBtn = document.getElementById('closeOrderTrayBtn');
    const floatBtnTrigger = document.getElementById('cartFloatBtn');

    let cart = [];
    let undoCartSnapshot = null;
    let isConfirmingClear = false;
    let clearConfirmTimer = null;
    let activeProduct = null;
    let selectedSweet = '50%';
    let selectedQty = 1;

    window.openOrderTray = function() {
      if (window.innerWidth < 992) {
        trayPanel.classList.add('is-open');
        document.body.classList.add('order-tray-open');
      } else {
        trayPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        $('#custName')?.focus();
      }
    };

    window.closeOrderTray = function() {
      trayPanel.classList.remove('is-open');
      document.body.classList.remove('order-tray-open');
      resetClearConfirm();
    };

    floatBtnTrigger?.addEventListener('click', window.openOrderTray);
    trayBackdrop?.addEventListener('click', window.closeOrderTray);
    closeTrayBtn?.addEventListener('click', window.closeOrderTray);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && trayPanel.classList.contains('is-open')) {
        window.closeOrderTray();
      }
    });
    window.addEventListener('resize', () => {
      if (window.innerWidth >= 992) {
        window.closeOrderTray();
      }
    });

    try {
      cart = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]') || [];
    } catch (_) {
      cart = [];
    }

    function saveCart() {
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
      } catch (_) {}
    }

    function getProductCartQty(productId) {
      return cart.reduce((sum, item) => sum + (item.id === productId ? item.qty : 0), 0);
    }

    function resetClearConfirm() {
      isConfirmingClear = false;
      clearTimeout(clearConfirmTimer);
      const btn = $('#clearCartBtn');
      if (btn) {
        btn.classList.remove('is-confirming');
        btn.textContent = 'ล้างรายการ';
      }
    }

    // Restore draft customer info if returning from cancel-and-edit or member login
    try {
      const draft = JSON.parse(sessionStorage.getItem(DRAFT_KEY) || 'null');
      if (draft) {
        if (draft.name && !$('#custName').value) $('#custName').value = draft.name;
        if (draft.phone && !$('#custPhone').value) $('#custPhone').value = draft.phone;

        const sepIceEl = $('#noteOptSeparateIce');
        const noStrawEl = $('#noteOptNoStraw');
        if (typeof draft.separateIce === 'boolean' || typeof draft.noStraw === 'boolean') {
          if (sepIceEl) sepIceEl.checked = !!draft.separateIce;
          if (noStrawEl) noStrawEl.checked = !!draft.noStraw;
          if (draft.note && !$('#custNote').value) $('#custNote').value = draft.note;
        } else if (draft.note) {
          const parts = String(draft.note).split(/\s*(?:,|·)\s*/).map((s) => s.trim()).filter(Boolean);
          const rest = [];
          parts.forEach((p) => {
            if (p === 'แยกน้ำแข็ง' && sepIceEl) {
              sepIceEl.checked = true;
            } else if (p === 'ไม่รับหลอด' && noStrawEl) {
              noStrawEl.checked = true;
            } else {
              rest.push(p);
            }
          });
          if (rest.length > 0 && !$('#custNote').value) {
            $('#custNote').value = rest.join(', ');
          }
        }
      }
    } catch (_) {}

    function buildCombinedNote() {
      const chosen = [];
      document.querySelectorAll('.note-opt-chk:checked').forEach((chk) => {
        if (chk.value) chosen.push(chk.value.trim());
      });
      const extra = ($('#custNote')?.value || '').trim();
      if (extra) {
        extra.split(/\s*,\s*/).map((s) => s.trim()).filter(Boolean).forEach((part) => {
          if (!chosen.includes(part)) chosen.push(part);
        });
      }
      return chosen.join(', ');
    }

    function saveCustomerDraft() {
      try {
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({
          name: $('#custName')?.value || '',
          phone: $('#custPhone')?.value || '',
          note: $('#custNote')?.value || '',
          separateIce: !!$('#noteOptSeparateIce')?.checked,
          noStraw: !!$('#noteOptNoStraw')?.checked,
        }));
      } catch (_) {}
    }

    ['#custName', '#custPhone', '#custNote'].forEach((sel) => {
      $(sel)?.addEventListener('input', () => {
        if (sel === '#custPhone') $(sel).classList.remove('is-invalid');
        if ($('#cartErr')) $('#cartErr').textContent = '';
        saveCustomerDraft();
      });
    });

    document.querySelectorAll('.note-opt-chk').forEach((chk) => {
      chk.addEventListener('change', saveCustomerDraft);
    });

    function filterMenu() {
      const activeCat = document.querySelector('.cat-pill.active')?.dataset.cat || 'all';
      const q = $('#searchInput').value.trim().toLowerCase();
      let visible = 0;

      document.querySelectorAll('.menu-cat-section').forEach((sec) => {
        let secVisible = 0;
        sec.querySelectorAll('.menu-col').forEach((col) => {
          const matchCat = activeCat === 'all' || col.dataset.cat === activeCat;
          const matchText = !q || col.dataset.name.includes(q);
          const show = matchCat && matchText;
          const wasHidden = col.classList.contains('d-none');
          col.classList.toggle('d-none', !show);
          if (show) {
            if (wasHidden) {
              col.style.animation = 'none';
              void col.offsetWidth;
              col.style.animation = 'dcFadeOnly 0.22s ease-out';
            }
            secVisible++;
            visible++;
          }
        });
        sec.classList.toggle('d-none', secVisible === 0);
      });

      $('#emptyMenu').classList.toggle('d-none', visible > 0);
    }

    document.querySelectorAll('.cat-pill').forEach((btn) => {
      btn.onclick = () => {
        document.querySelectorAll('.cat-pill').forEach((b) => {
          b.classList.remove('active');
          b.setAttribute('aria-pressed', 'false');
        });
        btn.classList.add('active');
        btn.setAttribute('aria-pressed', 'true');
        filterMenu();
      };
    });

    $('#searchInput')?.addEventListener('input', filterMenu);
    $('#resetFilterBtn')?.addEventListener('click', () => {
      if ($('#searchInput')) $('#searchInput').value = '';
      const allBtn = document.querySelector('.cat-pill[data-cat="all"]');
      if (allBtn) {
        allBtn.click();
      } else {
        filterMenu();
      }
    });

    function updateSweetSubtotal() {
      if (!activeProduct) return;
      const inCartQty = getProductCartQty(activeProduct.id);
      const remaining = Math.max(0, activeProduct.stock - inCartQty);
      const maxSelectable = Math.min(20, remaining);

      $('#swQty').textContent = selectedQty;
      $('#swSubtotal').textContent = (activeProduct.price * selectedQty).toFixed(0);
      $('#swMinus').disabled = selectedQty <= 1 || remaining <= 0;
      $('#swPlus').disabled = selectedQty >= maxSelectable;
      $('#swConfirm').disabled = remaining <= 0;

      const hintEl = $('#swStockHint');
      const errEl = $('#swModalErr');
      if (hintEl) {
        hintEl.textContent = inCartQty > 0
          ? `คงเหลือ ${activeProduct.stock} แก้ว (อยู่ในตะกร้าแล้ว ${inCartQty} แก้ว)`
          : `สต๊อกคงเหลือ ${activeProduct.stock} แก้ว`;
      }
      if (errEl) {
        errEl.textContent = remaining <= 0
          ? `คุณเลือกเมนู "${activeProduct.name}" ครบจำนวนสต๊อกคงเหลือ (${activeProduct.stock} แก้ว) ในตะกร้าแล้ว`
          : '';
      }
    }

    const sweetLabels = {
      '0%': 'ไม่ใส่น้ำตาลเลย · รสชาติเข้มเต็มคำ',
      '25%': 'หวานน้อยมาก · หอมกลมกล่อม',
      '50%': 'หวานน้อยกำลังดี (แนะนำสำหรับทุกเมนู)',
      '75%': 'หวานปานกลาง · กลมกล่อมลงตัว',
      '100%': 'หวานปกติ · เข้มข้นเต็มรสสูตรร้าน',
    };

    function updateSweetTierDesc() {
      const descEl = $('#swTierDesc');
      if (descEl) {
        descEl.textContent = sweetLabels[selectedSweet] || `ระดับความหวานที่เลือก: ${selectedSweet}`;
      }
    }

    document.querySelectorAll('.menu-card').forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('button, a')) return;
        const btn = card.querySelector('.add-btn');
        if (btn && !btn.disabled) btn.click();
      });
    });

    document.querySelectorAll('.add-btn').forEach((btn) => {
      btn.onclick = () => {
        activeProduct = {
          id: parseInt(btn.dataset.id, 10),
          name: btn.dataset.name,
          desc: btn.dataset.desc,
          img: btn.dataset.img,
          price: parseFloat(btn.dataset.price),
          stock: parseInt(btn.dataset.stock, 10),
          sweets: (btn.dataset.sweet || '0%,25%,50%,75%,100%').split(',').map((s) => s.trim()).filter(Boolean),
        };
        const remaining = Math.max(0, activeProduct.stock - getProductCartQty(activeProduct.id));
        selectedSweet = activeProduct.sweets.includes('50%') ? '50%' : (activeProduct.sweets[0] || '100%');
        selectedQty = remaining > 0 ? 1 : 0;

        $('#swName').textContent = activeProduct.name;
        $('#swDesc').textContent = activeProduct.desc;
        $('#swPrice').textContent = '฿' + activeProduct.price;
        const thumb = $('#swThumbWrap');
        thumb.innerHTML = activeProduct.img
          ? `<img src="${activeProduct.img}" alt="">`
          : '<i class="bi bi-cup-straw"></i>';

        const wrap = $('#swOptions');
        wrap.innerHTML = '';
        activeProduct.sweets.forEach((sw) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'sweet-pill' + (sw === selectedSweet ? ' active' : '');
          b.setAttribute('aria-pressed', sw === selectedSweet ? 'true' : 'false');
          b.textContent = sw === '50%' ? 'หวาน 50% (แนะนำ)' : 'หวาน ' + sw;
          b.onclick = () => {
            selectedSweet = sw;
            wrap.querySelectorAll('.sweet-pill').forEach((x) => {
              x.classList.remove('active');
              x.setAttribute('aria-pressed', 'false');
            });
            b.classList.add('active');
            b.setAttribute('aria-pressed', 'true');
            updateSweetTierDesc();
          };
          wrap.appendChild(b);
        });
        updateSweetTierDesc();
        updateSweetSubtotal();
        swModal.show();
      };
    });

    $('#swMinus').onclick = () => {
      if (selectedQty > 1) {
        selectedQty--;
        updateSweetSubtotal();
      }
    };

    $('#swPlus').onclick = () => {
      if (!activeProduct) return;
      const remaining = Math.max(0, activeProduct.stock - getProductCartQty(activeProduct.id));
      if (selectedQty < Math.min(20, remaining)) {
        selectedQty++;
        updateSweetSubtotal();
      } else if ($('#swModalErr')) {
        $('#swModalErr').textContent = `สั่งเมนูนี้ได้สูงสุดไม่เกินสต๊อกคงเหลือ ${activeProduct.stock} แก้ว (รวมทุกความหวาน)`;
      }
    };

    $('#swConfirm').onclick = () => {
      if (!activeProduct) return;
      const remaining = Math.max(0, activeProduct.stock - getProductCartQty(activeProduct.id));
      if (remaining <= 0 || selectedQty <= 0) {
        updateSweetSubtotal();
        return;
      }
      const addQty = Math.min(selectedQty, remaining);
      undoCartSnapshot = null;

      const existing = cart.find((i) => i.id === activeProduct.id && i.sweetness === selectedSweet);
      if (existing) {
        existing.qty += addQty;
        existing.stock = activeProduct.stock;
      } else {
        cart.push({
          id: activeProduct.id,
          name: activeProduct.name,
          price: activeProduct.price,
          sweetness: selectedSweet,
          qty: addQty,
          stock: activeProduct.stock,
        });
      }
      saveCart();
      swModal.hide();
      renderCart();
    };

    // 2-step confirmation + Undo snapshot for Clear Cart button
    $('#clearCartBtn').onclick = () => {
      if (cart.length === 0) return;
      if (!isConfirmingClear) {
        isConfirmingClear = true;
        const btn = $('#clearCartBtn');
        btn.classList.add('is-confirming');
        btn.textContent = 'กดซ้ำเพื่อยืนยันล้าง';
        clearTimeout(clearConfirmTimer);
        clearConfirmTimer = setTimeout(resetClearConfirm, 3500);
        return;
      }
      undoCartSnapshot = cart.map((item) => ({ ...item }));
      cart = [];
      resetClearConfirm();
      saveCart();
      renderCart();
    };

    function renderCart() {
      let count = 0;
      let total = 0;
      const list = $('#cartItemsList');
      list.innerHTML = '';
      if ($('#cartErr')) $('#cartErr').textContent = '';

      cart.forEach((item, idx) => {
        count += item.qty;
        total += item.qty * item.price;
        const row = document.createElement('div');
        row.className = 'd-flex justify-content-between align-items-center py-2 my-1 border-bottom gap-2';
        row.innerHTML = `
          <div style="min-width:0">
            <div class="fw-semibold text-truncate">${item.name}</div>
            <div class="small text-muted">หวาน ${item.sweetness} · ฿${item.price}/แก้ว</div>
          </div>
          <div class="d-flex align-items-center gap-1 flex-shrink-0">
            <button type="button" class="cart-step-btn" onclick="updCart(${idx}, -1)" aria-label="ลดจำนวน ${escAttr(item.name)} หวาน ${escAttr(item.sweetness)}">−</button>
            <b class="px-1" style="min-width:22px;text-align:center">${item.qty}</b>
            <button type="button" class="cart-step-btn" onclick="updCart(${idx}, 1)" aria-label="เพิ่มจำนวน ${escAttr(item.name)} หวาน ${escAttr(item.sweetness)}">+</button>
            <span class="ms-2 fw-bold text-end price" style="min-width:50px">฿${item.qty * item.price}</span>
          </div>
        `;
        list.appendChild(row);
      });

      if (cart.length === 0) {
        resetClearConfirm();
        if (undoCartSnapshot && undoCartSnapshot.length > 0) {
          list.innerHTML = `
            <div class="text-center py-4 px-3 rounded-3 border" style="background:var(--o-soft);border-color:var(--o-border)!important">
              <div class="text-muted small mb-2">ล้างรายการเครื่องดื่มในตะกร้าเรียบร้อยแล้ว</div>
              <button type="button" class="btn btn-sm btn-outline-o" id="undoClearCartBtn">
                <i class="bi bi-arrow-counterclockwise me-1"></i> กู้คืนรายการที่เพิ่งลบ (Undo)
              </button>
            </div>`;
          document.getElementById('undoClearCartBtn')?.addEventListener('click', () => {
            cart = undoCartSnapshot.map((x) => ({ ...x }));
            undoCartSnapshot = null;
            saveCart();
            renderCart();
          });
        } else {
          list.innerHTML = `
            <div class="order-tray-empty">
              <div class="order-tray-empty-icon"><i class="bi bi-cup-hot" aria-hidden="true"></i></div>
              <div class="fw-semibold text-dark small mb-1">ยังไม่มีเครื่องดื่มในออเดอร์</div>
              <div class="small text-muted">แตะเลือกเมนูเพื่อปรับความหวานและเพิ่มลงรายการ</div>
            </div>`;
        }
      }

      $('#clearCartBtn')?.classList.toggle('d-none', cart.length === 0);
      if ($('#checkoutBtn')) $('#checkoutBtn').disabled = cart.length === 0;

      $('#cartCount').textContent = count;
      $('#cartCountBadge').textContent = count;
      $('#cartTotal').textContent = total;
      $('#modalCupCount').textContent = count;
      $('#modalTotal').textContent = total;
      $('#cartFloatWrap').style.display = count > 0 ? 'block' : 'none';
      const floatBtn = $('#cartFloatBtn');
      if (floatBtn) {
        floatBtn.setAttribute('aria-label', `เปิดตะกร้าคำสั่งซื้อ ${count} แก้ว ยอดรวม ${total} บาท`);
      }
      document.querySelectorAll('[data-cart-badge]').forEach((el) => {
        const pid = parseInt(el.getAttribute('data-cart-badge') || '0', 10);
        const q = getProductCartQty(pid);
        el.textContent = q > 0 ? `ในตะกร้า ${q}` : '';
        el.classList.toggle('d-none', q <= 0);
      });
      window.syncNavCartBadge();
    }

    window.updCart = (idx, delta) => {
      const it = cart[idx];
      if (!it) return;
      if (delta > 0) {
        const totalProdQty = getProductCartQty(it.id);
        if (totalProdQty + delta > it.stock) {
          if ($('#cartErr')) {
            $('#cartErr').textContent = `สินค้า "${it.name}" มีสต๊อกคงเหลือสูงสุด ${it.stock} แก้ว (รวมทุกระดับความหวานในตะกร้าแล้ว)`;
          }
          return;
        }
      }
      undoCartSnapshot = null;
      it.qty += delta;
      if (it.qty <= 0) cart.splice(idx, 1);
      saveCart();
      renderCart();
    };

    $('#checkoutBtn').onclick = async () => {
      if (cart.length === 0) {
        $('#cartErr').textContent = 'กรุณาเลือกเครื่องดื่มลงตะกร้าก่อนชำระเงิน';
        return;
      }
      const phoneInput = $('#custPhone');
      const phoneVal = (phoneInput.value || '').trim();
      if (phoneVal !== '' && !/^[0-9]{9,10}$/.test(phoneVal)) {
        $('#cartErr').textContent = 'กรุณากรอกหมายเลขโทรศัพท์เป็นตัวเลข 9-10 หลักเท่านั้น';
        phoneInput.classList.add('is-invalid');
        phoneInput.focus();
        return;
      }
      phoneInput.classList.remove('is-invalid');
      $('#cartErr').textContent = '';

      const btn = $('#checkoutBtn');
      const origBtnHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> กำลังสร้างรายการชำระเงิน...';

      try {
        saveCustomerDraft();
        const res = await fetch('order.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            items: cart.map((i) => ({ id: i.id, qty: i.qty, sweetness: i.sweetness })),
            name: $('#custName').value,
            phone: phoneVal,
            note: buildCombinedNote(),
          }),
        });
        const j = await res.json();
        if (j.code) {
          try {
            localStorage.removeItem('dekcom_recent_orders');
            sessionStorage.removeItem(DRAFT_KEY);
          } catch (_) {}
          undoCartSnapshot = null;
          cart = [];
          saveCart();
          location.href = 'pay.php?c=' + encodeURIComponent(j.code);
          return;
        }
        $('#cartErr').textContent = j.error || 'เกิดข้อผิดพลาด กรุณาลองใหม่';
      } catch (_) {
        $('#cartErr').textContent = 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ กรุณาลองอีกครั้ง';
      }
      btn.disabled = cart.length === 0;
      btn.innerHTML = origBtnHtml;
    };

    renderCart();
    if (new URLSearchParams(location.search).get('open_cart') === '1') {
      window.openOrderTray();
    }
  }

  // Payment Page Controller (pay.php)
  function initPayPage() {
    const payEl = document.getElementById('payData');
    if (!payEl) return;

    const DATA = JSON.parse(payEl.textContent || '{}');
    const c = DATA.code;
    const qrPayload = DATA.qrPayload;
    const shopTitle = DATA.shopTitle;
    const ppIdText = DATA.ppId;
    const accNameText = DATA.accName;
    const payAmtText = DATA.payAmount;
    const end = new Date(DATA.expiresAt).getTime();
    let prevSlipStatus = DATA.slipStatus || 'none';
    const $ = (s) => document.querySelector(s);

    const qrWrap = document.getElementById('qrCanvasWrap');
    if (qrWrap && window.QRCode && qrPayload) {
      new QRCode(qrWrap, {
        text: qrPayload,
        width: 220,
        height: 220,
        colorDark: '#0f172a',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M,
      });
    } else if (qrWrap && qrPayload) {
      qrWrap.innerHTML = `<img id="qrFallbackImg" crossOrigin="anonymous" src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=${encodeURIComponent(qrPayload)}" width="220" height="220" alt="PromptPay QR">`;
    }

    document.getElementById('downloadQrBtn')?.addEventListener('click', async () => {
      const source = qrWrap?.querySelector('canvas') || qrWrap?.querySelector('img');
      if (!source) {
        alert('กำลังสร้างรูป QR กรุณารอสักครู่แล้วกดอีกครั้ง');
        return;
      }

      if (document.fonts?.ready) {
        try {
          await document.fonts.ready;
        } catch (_) {}
      }

      const W = 640;
      const H = 860;
      const out = document.createElement('canvas');
      out.width = W;
      out.height = H;
      const ctx = out.getContext('2d');

      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, W, H);
      ctx.strokeStyle = '#cbd5e1';
      ctx.lineWidth = 4;
      ctx.strokeRect(2, 2, W - 4, H - 4);

      // Official Thai QR Payment Navy Header
      const grad = ctx.createLinearGradient(0, 0, W, 94);
      grad.addColorStop(0, '#0c2b56');
      grad.addColorStop(1, '#113566');
      ctx.fillStyle = grad;
      ctx.fillRect(4, 4, W - 8, 88);

      // Cyan official accent bar
      ctx.fillStyle = '#00a6e6';
      ctx.fillRect(4, 92, W - 8, 6);

      ctx.fillStyle = '#ffffff';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.font = '700 30px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('THAI QR PAYMENT', W / 2, 48);
      ctx.textBaseline = 'alphabetic';

      // Official PromptPay bordered badge
      const badgeW = 250;
      const badgeH = 42;
      const badgeX = (W - badgeW) / 2;
      const badgeY = 132;
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(badgeX, badgeY, badgeW, badgeH);
      ctx.strokeStyle = '#003d6b';
      ctx.lineWidth = 2.5;
      ctx.strokeRect(badgeX, badgeY, badgeW, badgeH);
      ctx.fillStyle = '#003d6b';
      ctx.font = '700 21px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('PromptPay  |  พร้อมเพย์', W / 2, badgeY + 28);

      // QR Matrix & 4 Navy Corner Scan Brackets
      const qrSize = 360;
      const qrX = (W - qrSize) / 2;
      const qrY = 204;
      const pad = 20;
      const bLen = 28;
      ctx.strokeStyle = '#113566';
      ctx.lineWidth = 5;
      ctx.beginPath();
      // Top-left
      ctx.moveTo(qrX - pad, qrY - pad + bLen);
      ctx.lineTo(qrX - pad, qrY - pad);
      ctx.lineTo(qrX - pad + bLen, qrY - pad);
      // Top-right
      ctx.moveTo(qrX + qrSize + pad - bLen, qrY - pad);
      ctx.lineTo(qrX + qrSize + pad, qrY - pad);
      ctx.lineTo(qrX + qrSize + pad, qrY - pad + bLen);
      // Bottom-left
      ctx.moveTo(qrX - pad, qrY + qrSize + pad - bLen);
      ctx.lineTo(qrX - pad, qrY + qrSize + pad);
      ctx.lineTo(qrX - pad + bLen, qrY + qrSize + pad);
      // Bottom-right
      ctx.moveTo(qrX + qrSize + pad - bLen, qrY + qrSize + pad);
      ctx.lineTo(qrX + qrSize + pad, qrY + qrSize + pad);
      ctx.lineTo(qrX + qrSize + pad, qrY + qrSize + pad - bLen);
      ctx.stroke();

      ctx.imageSmoothingEnabled = false;
      ctx.drawImage(source, qrX, qrY, qrSize, qrSize);
      ctx.imageSmoothingEnabled = true;

      // Verified Merchant & Amount Box
      ctx.fillStyle = '#f8fafc';
      ctx.fillRect(40, 602, W - 80, 108);
      ctx.strokeStyle = '#cbd5e1';
      ctx.lineWidth = 1.5;
      ctx.strokeRect(40, 602, W - 80, 108);

      ctx.fillStyle = '#0f172a';
      ctx.font = '700 22px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('ชื่อบัญชี: ' + accNameText, W / 2, 638);
      ctx.fillStyle = '#475569';
      ctx.font = '500 19px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('พร้อมเพย์: ' + ppIdText + '   ·   Ref: #' + c, W / 2, 672);
      ctx.fillStyle = '#cc3c0a';
      ctx.font = '600 17px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText(shopTitle, W / 2, 698);

      ctx.fillStyle = '#113566';
      ctx.font = '700 50px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('฿' + payAmtText, W / 2, 774);

      ctx.fillStyle = '#64748b';
      ctx.font = '500 17px "IBM Plex Sans Thai", sans-serif';
      ctx.fillText('กรุณาโอนยอดให้ตรงตามจำนวน · สแกนจ่ายได้ทุกแอปธนาคาร', W / 2, 818);

      // Bottom #FC642D brand strip
      ctx.fillStyle = '#fc642d';
      ctx.fillRect(4, H - 12, W - 8, 8);

      const triggerDownload = (href) => {
        const a = document.createElement('a');
        a.href = href;
        a.download = `QR-PromptPay-${c}.png`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        document.getElementById('dlMsg')?.classList.remove('d-none');
      };

      if (out.toBlob) {
        out.toBlob((blob) => {
          if (!blob) return;
          const url = URL.createObjectURL(blob);
          triggerDownload(url);
          setTimeout(() => URL.revokeObjectURL(url), 5000);
        }, 'image/png');
      } else {
        triggerDownload(out.toDataURL('image/png'));
      }
    });

    const show = (s) => {
      ['wait', 'ok', 'bad'].forEach((i) => {
        const el = $('#' + i);
        if (el) el.style.display = 'none';
      });
      const target = $(s === 'paid' ? '#ok' : '#bad');
      if (target) target.style.display = 'block';
      if (s === 'late' && $('#badtxt')) {
        $('#badtxt').textContent = 'ตรวจพบการโอนหลังหมดเวลา รอเจ้าหน้าที่ยืนยัน';
      }
    };

    function syncSlipState(slipState) {
      const rejBox = document.getElementById('slipRejectedAlert');
      const waitLbl = document.getElementById('waitLabel');
      const cancelWrap = document.getElementById('cancelEditWrap');
      const slipAcc = document.getElementById('slipAccordion');
      const sm = document.getElementById('sm');

      if (slipState === 'rejected') {
        if (slipAcc) slipAcc.open = true;
        rejBox?.classList.remove('d-none');
        cancelWrap?.classList.remove('d-none');
        if (waitLbl) waitLbl.textContent = 'สลิปไม่ถูกต้อง กรุณาแนบสลิปใหม่ภายในเวลา';
        if (prevSlipStatus !== 'rejected') {
          if (sm) {
            sm.className = 'small mt-2 text-danger fw-semibold';
            sm.textContent = 'สลิปเดิมไม่ผ่านการตรวจสอบ กรุณาเลือกไฟล์สลิปที่ถูกต้องแล้วอัปโหลดใหม่';
          }
          rejBox?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      } else if (slipState === 'uploaded') {
        if (slipAcc) slipAcc.open = true;
        rejBox?.classList.add('d-none');
        cancelWrap?.classList.add('d-none');
        if (waitLbl) waitLbl.textContent = 'ส่งสลิปแล้ว รอเจ้าหน้าที่ตรวจสอบ';
      }
      prevSlipStatus = slipState;
    }

    const waitEl = $('#wait');
    if (!waitEl || waitEl.style.display === 'none') return;

    const tick = () => {
      const d = Math.max(0, end - Date.now());
      const cdEl = $('#cd');
      if (cdEl) {
        cdEl.textContent = Math.floor(d / 60000) + ':' + String(Math.floor(d / 1000) % 60).padStart(2, '0');
      }
    };
    tick();
    setInterval(tick, 1000);

    let polling = true;
    const poll = async () => {
      if (!polling) return;
      try {
        const response = await fetch('pay_status.php?c=' + encodeURIComponent(c) + '&_=' + Date.now(), { cache: 'no-store' });
        if (response.ok) {
          const j = await response.json();
          if (j.status === 'paid') {
            polling = false;
            show('paid');
            return;
          }
          if (['expired', 'late', 'cancelled'].includes(j.status)) {
            polling = false;
            if (j.status === 'cancelled' && $('#badtxt')) {
              $('#badtxt').textContent = 'คำสั่งซื้อนี้ถูกยกเลิกแล้ว';
            }
            show(j.status);
            return;
          }
          if (j.slip_status && j.slip_status !== prevSlipStatus) {
            syncSlipState(j.slip_status);
          }
        }
      } catch (_) {}
      if (polling) setTimeout(poll, 3000);
    };
    setTimeout(poll, 2000);

    const cancelEditBtn = document.getElementById('cancelEditOrderBtn');
    if (cancelEditBtn) {
      cancelEditBtn.addEventListener('click', async () => {
        const errEl = document.getElementById('cancelEditErr');
        if (errEl) errEl.textContent = '';
        cancelEditBtn.disabled = true;
        const origHtml = cancelEditBtn.innerHTML;
        cancelEditBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> กำลังคืนรายการลงตะกร้า...';
        try {
          const fd = new FormData();
          fd.append('c', c);
          fd.append('act', 'cancel_and_edit');
          const res = await fetch('pay.php', { method: 'POST', body: fd });
          const j = await res.json();
          if (j.ok) {
            polling = false;
            try {
              if (Array.isArray(j.restore_cart)) {
                localStorage.setItem('dekcom_cart_v2', JSON.stringify(j.restore_cart));
              }
              if (j.customer) {
                sessionStorage.setItem('dekcom_cart_draft', JSON.stringify(j.customer));
              }
            } catch (_) {}
            location.href = 'index.php?open_cart=1';
            return;
          }
          if (errEl) errEl.textContent = j.error || 'ไม่สามารถยกเลิกคำสั่งซื้อได้';
        } catch (_) {
          if (errEl) errEl.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ กรุณาลองอีกครั้ง';
        }
        cancelEditBtn.disabled = false;
        cancelEditBtn.innerHTML = origHtml;
      });
    }

    const demoBtn = document.getElementById('demoPayBtn');
    if (demoBtn) {
      demoBtn.onclick = async () => {
        demoBtn.disabled = true;
        demoBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังยืนยันยอดชำระ...';
        try {
          const fd = new FormData();
          fd.append('c', c);
          fd.append('act', 'demo_pay');
          const r = await fetch('pay.php', { method: 'POST', body: fd });
          const j = await r.json();
          if (j.status === 'paid') {
            polling = false;
            show('paid');
          } else {
            alert(j.error || 'ไม่สามารถยืนยันได้');
            demoBtn.disabled = false;
          }
        } catch (_) {
          demoBtn.disabled = false;
        }
      };
    }

    const slipInput = document.getElementById('slipFileInput');
    const previewWrap = document.getElementById('slipPreviewWrap');
    let previewObjUrl = '';
    slipInput?.addEventListener('change', () => {
      if (previewObjUrl) {
        URL.revokeObjectURL(previewObjUrl);
        previewObjUrl = '';
      }
      const file = slipInput.files?.[0];
      if (file && file.type.startsWith('image/') && previewWrap) {
        previewObjUrl = URL.createObjectURL(file);
        previewWrap.innerHTML = '';
        const img = document.createElement('img');
        img.src = previewObjUrl;
        img.alt = 'ตัวอย่างสลิปที่เลือก';
        img.className = 'rounded-3 border bg-white p-1';
        img.style.maxHeight = '110px';
        img.style.width = 'auto';
        previewWrap.appendChild(img);
        previewWrap.classList.remove('d-none');
      } else if (previewWrap) {
        previewWrap.innerHTML = '';
        previewWrap.classList.add('d-none');
      }
    });

    const M = {
      SLIP_UPLOADED: 'บันทึกสลิปเรียบร้อยแล้ว กรุณารอเจ้าหน้าที่ตรวจสอบสักครู่ (หน้านี้จะอัปเดตอัตโนมัติ)',
      INVALID_FILE: 'ไฟล์ไม่ใช่รูปภาพที่รองรับ (รองรับ JPG, PNG, WEBP ขนาดไม่เกิน 5MB)',
      DUPLICATE_SLIP: 'รูปสลิปนี้เคยถูกใช้งานในระบบแล้ว กรุณาแนบสลิปของรายการโอนนี้',
      TOO_MANY: 'ส่งสลิปเกินจำนวนครั้งที่กำหนด กรุณาติดต่อเจ้าหน้าที่หน้าเคาน์เตอร์',
      FORBIDDEN_ORDER: 'ไม่สามารถอัปโหลดสลิปให้คำสั่งซื้อของบัญชีอื่นได้',
      LATE: 'โอนหลังเวลาที่กำหนด รอเจ้าหน้าที่ยืนยัน',
    };

    const sfForm = $('#sf');
    const slipSubmitBtn = document.getElementById('slipSubmitBtn');
    if (sfForm) {
      sfForm.onsubmit = async (e) => {
        e.preventDefault();
        const sm = $('#sm');
        sm.className = 'small mt-2 text-muted';
        sm.textContent = 'กำลังอัปโหลดและตรวจสอบสลิป...';
        if (slipSubmitBtn) slipSubmitBtn.disabled = true;
        try {
          const res = await fetch('upload_slip.php', { method: 'POST', body: new FormData(e.target) });
          const j = await res.json();
          if (j.code === 'PAID') {
            polling = false;
            show('paid');
          } else {
            sm.className = 'small mt-2 ' + (j.code === 'SLIP_UPLOADED' ? 'text-success fw-semibold' : 'text-danger fw-semibold');
            sm.textContent = M[j.code] || j.code;
            if (j.code === 'SLIP_UPLOADED') {
              syncSlipState('uploaded');
            }
          }
        } catch (_) {
          sm.className = 'small mt-2 text-danger fw-semibold';
          sm.textContent = 'อัปโหลดสลิปไม่สำเร็จ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองอีกครั้ง';
        } finally {
          if (slipSubmitBtn) slipSubmitBtn.disabled = false;
        }
      };
    }
  }

  // Track Page Controller (track.php)
  function initTrackPage() {
    const trackEl = document.getElementById('trackData');
    if (!trackEl) return;

    const DATA = JSON.parse(trackEl.textContent || '{}');
    const orderCode = DATA.code;
    const prevStatus = DATA.status;
    const prevSlip = DATA.slipStatus || 'none';
    const prevStep = DATA.step;

    if (DATA.openTicket) {
      const modalEl = document.getElementById('pickupTicketModal');
      if (modalEl && window.bootstrap) {
        new bootstrap.Modal(modalEl).show();
      }
    }

    if (DATA.noPoll || !orderCode) return;

    setInterval(async () => {
      try {
        const r = await fetch(`track.php?ajax=1&c=${encodeURIComponent(orderCode)}&_=${Date.now()}`, {
          cache: 'no-store',
        });
        if (!r.ok) return;
        const j = await r.json();
        const nextSlip = j.slip_status || 'none';
        if (j.status !== prevStatus || j.step !== prevStep || nextSlip !== prevSlip) {
          if (j.status === 'paid' && j.step === 3) {
            location.href = `track.php?c=${encodeURIComponent(orderCode)}&ticket=1`;
          } else {
            location.href = `track.php?c=${encodeURIComponent(orderCode)}`;
          }
        }
      } catch (_) {}
    }, 3500);
  }

  // Profile Reorder Controller (profile.php)
  function initProfilePage() {
    document.querySelectorAll('.reorder-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        try {
          const items = JSON.parse(btn.dataset.reorder || '[]');
          if (!Array.isArray(items) || items.length === 0) return;
          localStorage.setItem('dekcom_cart_v2', JSON.stringify(items));
          location.href = 'index.php?open_cart=1';
        } catch (_) {}
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.syncNavCartBadge();

    document.getElementById('mobileNavBackdrop')?.addEventListener('click', () => {
      window.closeMobileNav();
    });

    document.querySelectorAll('#mobileNavPanel .nav-item-btn').forEach((link) => {
      link.addEventListener('click', () => window.closeMobileNav());
    });

    pollCustomerReadyStatus();
    setInterval(pollCustomerReadyStatus, 4000);

    initMenuPage();
    initPayPage();
    initTrackPage();
    initProfilePage();
  });
})();
