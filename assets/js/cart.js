/**
 * OrderGo Cart State Management & Cross-Device Synchronization
 * Uses per-user localStorage cache for instant UI + MySQL API sync when logged in.
 */

const Cart = {
  GUEST_KEY: 'ordergo_cart_guest',
  LEGACY_KEY: 'ordergo_cart',
  _pendingOps: 0,
  _lastMutationAt: 0,
  _syncQueue: Promise.resolve(),
  _pollTimer: null,
  _syncInFlight: false,

  getUserId() {
    return (typeof window.ORDERGO_USER_ID === 'number' && window.ORDERGO_USER_ID > 0)
      ? window.ORDERGO_USER_ID
      : null;
  },

  getKey() {
    const uid = this.getUserId();
    return uid ? `ordergo_cart_${uid}` : this.GUEST_KEY;
  },

  _readStorage(key) {
    try {
      const parsed = JSON.parse(localStorage.getItem(key));
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  },

  getItems() {
    return this._readStorage(this.getKey());
  },

  saveItems(items, emit = true) {
    const normalized = (Array.isArray(items) ? items : []).map(i => ({
      item_id: parseInt(i.item_id, 10),
      name: i.name,
      price: parseFloat(i.price),
      image_url: i.image_url,
      quantity: parseInt(i.quantity, 10) || 1
    }));

    const key = this.getKey();
    const prevRaw = localStorage.getItem(key);
    const nextRaw = JSON.stringify(normalized);
    localStorage.setItem(key, nextRaw);

    this.updateUI();
    if (emit && prevRaw !== nextRaw) {
      window.dispatchEvent(new CustomEvent('cart-updated', { detail: normalized }));
    }
  },

  _apiEndpoint(action = '') {
    const path = action ? `cart_sync.php?action=${encodeURIComponent(action)}` : 'cart_sync.php';
    return typeof apiUrl === 'function' ? apiUrl(path) : `/api/${path}`;
  },

  _queueSync(action, payload = {}) {
    if (!this.getUserId()) return;

    this._pendingOps += 1;
    this._lastMutationAt = Date.now();

    this._syncQueue = this._syncQueue
      .then(async () => {
        const res = await fetch(this._apiEndpoint(action), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          cache: 'no-store',
          body: JSON.stringify(payload)
        });
        if (!res.ok) return;
        const data = await res.json();
        if (data && data.success && Array.isArray(data.items) && this._pendingOps <= 1) {
          this.saveItems(data.items, true);
        }
      })
      .catch(() => {})
      .finally(() => {
        this._pendingOps = Math.max(0, this._pendingOps - 1);
      });
  },

  async syncFromServer(force = false) {
    if (!this.getUserId()) return;
    if (this._syncInFlight) return;
    if (!force && (this._pendingOps > 0 || Date.now() - this._lastMutationAt < 1500)) {
      return;
    }

    this._syncInFlight = true;
    try {
      // Merge any guest cart items added right before logging in
      const guestItems = this._readStorage(this.GUEST_KEY);
      if (guestItems.length > 0) {
        const mergeRes = await fetch(this._apiEndpoint('merge'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          cache: 'no-store',
          body: JSON.stringify({
            items: guestItems.map(i => ({ item_id: i.item_id, quantity: i.quantity }))
          })
        });
        if (mergeRes.ok) {
          const mergeData = await mergeRes.json();
          if (mergeData && mergeData.success && Array.isArray(mergeData.items)) {
            localStorage.removeItem(this.GUEST_KEY);
            localStorage.removeItem(this.LEGACY_KEY);
            if (this._pendingOps === 0) {
              this.saveItems(mergeData.items, true);
            }
            return;
          }
        }
      }

      const res = await fetch(this._apiEndpoint(), {
        method: 'GET',
        cache: 'no-store'
      });
      if (!res.ok) return;
      const data = await res.json();
      if (data && data.success && Array.isArray(data.items)) {
        if (this._pendingOps === 0 && (force || Date.now() - this._lastMutationAt >= 1500)) {
          this.saveItems(data.items, true);
        }
      }
    } catch (e) {
      // Ignore transient network failures
    } finally {
      this._syncInFlight = false;
    }
  },

  addItem(item) {
    const items = this.getItems();
    const targetId = parseInt(item.item_id, 10);
    const existing = items.find(i => parseInt(i.item_id, 10) === targetId);
    if (existing) {
      existing.quantity += 1;
    } else {
      items.push({
        item_id: targetId,
        name: item.name,
        price: parseFloat(item.price),
        image_url: item.image_url,
        quantity: 1
      });
    }
    this.saveItems(items);
    this.showToast(`Added ${item.name} to cart!`, 'success');
    this._queueSync('add', { item_id: targetId, quantity: 1 });
  },

  addItems(newItems) {
    if (!Array.isArray(newItems) || newItems.length === 0) return;
    const items = this.getItems();
    const syncEntries = [];

    newItems.forEach(item => {
      const targetId = parseInt(item.item_id, 10);
      const existing = items.find(i => parseInt(i.item_id, 10) === targetId);
      if (existing) {
        existing.quantity += 1;
      } else {
        items.push({
          item_id: targetId,
          name: item.name,
          price: parseFloat(item.price),
          image_url: item.image_url,
          quantity: 1
        });
      }
      syncEntries.push({ item_id: targetId, quantity: 1 });
    });

    this.saveItems(items);
    this.showToast(`Added ${newItems.length} items to cart! 🛒`, 'success');
    this._queueSync('add_items', { items: syncEntries });
  },

  updateQuantity(itemId, quantity) {
    const targetId = parseInt(itemId, 10);
    const nextQty = parseInt(quantity, 10);
    let items = this.getItems();
    if (nextQty <= 0) {
      items = items.filter(i => parseInt(i.item_id, 10) !== targetId);
    } else {
      items = items.map(i => parseInt(i.item_id, 10) === targetId ? { ...i, quantity: nextQty } : i);
    }
    this.saveItems(items);
    this._queueSync('update', { item_id: targetId, quantity: nextQty });
  },

  removeItem(itemId) {
    const targetId = parseInt(itemId, 10);
    const items = this.getItems().filter(i => parseInt(i.item_id, 10) !== targetId);
    this.saveItems(items);
    this._queueSync('remove', { item_id: targetId });
  },

  clearLocal() {
    localStorage.removeItem(this.getKey());
    localStorage.removeItem(this.LEGACY_KEY);
    this.updateUI();
    window.dispatchEvent(new CustomEvent('cart-updated', { detail: [] }));
  },

  clear() {
    this.clearLocal();
    this._queueSync('clear');
  },

  getTotalCount() {
    return this.getItems().reduce((sum, item) => sum + item.quantity, 0);
  },

  getTotalPrice() {
    return this.getItems().reduce((sum, item) => sum + (item.price * item.quantity), 0);
  },

  updateUI() {
    const count = this.getTotalCount();
    const badges = document.querySelectorAll('.cart-badge');
    badges.forEach(badge => {
      badge.textContent = count;
      badge.style.display = count > 0 ? 'flex' : 'none';
    });

    // Update food card quantity controls if on menu/home page
    const items = this.getItems();
    document.querySelectorAll('[data-cart-item-id]').forEach(el => {
      const id = parseInt(el.getAttribute('data-cart-item-id'), 10);
      const inCart = items.find(i => parseInt(i.item_id, 10) === id);
      const qtyEl = el.querySelector('.qty-value');
      const addBtn = el.querySelector('.btn-add-cart');
      const ctrl = el.querySelector('.quantity-control');

      if (inCart && inCart.quantity > 0) {
        if (addBtn) addBtn.style.display = 'none';
        if (ctrl) ctrl.style.display = 'flex';
        if (qtyEl) qtyEl.textContent = inCart.quantity;
      } else {
        if (addBtn) addBtn.style.display = 'inline-flex';
        if (ctrl) ctrl.style.display = 'none';
      }
    });
  },

  showToast(message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toast-container';
      document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    container.appendChild(toast);

    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transition = 'opacity 0.3s ease';
      setTimeout(() => toast.remove(), 300);
    }, 2500);
  },

  initSync() {
    // Migrate legacy single-key guest items into guest key once if not logged in
    if (!this.getUserId()) {
      const legacy = this._readStorage(this.LEGACY_KEY);
      if (legacy.length > 0 && this._readStorage(this.GUEST_KEY).length === 0) {
        localStorage.setItem(this.GUEST_KEY, JSON.stringify(legacy));
        localStorage.removeItem(this.LEGACY_KEY);
      }
      this.updateUI();
      return;
    }

    this.updateUI();
    this.syncFromServer(true);

    // Same-browser multi-tab instant sync
    window.addEventListener('storage', (e) => {
      if (e.key === this.getKey()) {
        this.updateUI();
        window.dispatchEvent(new CustomEvent('cart-updated', { detail: this.getItems() }));
      }
    });

    // Cross-device sync on resume / focus / bfcache restore
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        this.syncFromServer();
      }
    });
    window.addEventListener('focus', () => this.syncFromServer());
    window.addEventListener('pageshow', (e) => {
      if (e.persisted) this.syncFromServer(true);
    });

    // Background polling every 8 seconds while page is visible
    if (!this._pollTimer) {
      this._pollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
          this.syncFromServer();
        }
      }, 8000);
    }
  }
};

// Initialize badges and cross-device sync on page load
document.addEventListener('DOMContentLoaded', () => {
  Cart.initSync();
});
