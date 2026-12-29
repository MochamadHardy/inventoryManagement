import { defineStore } from 'pinia';
import api from '../api/axios';

const defaultSummary = () => ({
  total_alerts: 0,
  out_of_stock_count: 0,
  critical_count: 0,
  affected_branches_count: 0,
  by_branch: [],
});

export const useAlertStore = defineStore('alert', {
  state: () => ({
    summary: defaultSummary(),
    previewAlerts: [],
    loading: false,
    lastUpdated: null,
    _pollingInterval: null,
  }),

  getters: {
    totalAlerts: (state) => state.summary.total_alerts || 0,
    outOfStockCount: (state) => state.summary.out_of_stock_count || 0,
    criticalCount: (state) => state.summary.critical_count || 0,
  },

  actions: {
    /**
     * Ambil ringkasan alert stok menipis + 5 item paling kritis untuk Topbar & Sidebar.
     */
    async fetchSummaryPreview(limit = 5) {
      if (!localStorage.getItem('token')) return;

      this.loading = true;
      try {
        const res = await api.get('/alerts/low-stock', {
          params: { limit },
        });
        this.summary = res.data.summary || defaultSummary();
        this.previewAlerts = res.data.data || [];
        this.lastUpdated = new Date();
      } catch (err) {
        console.warn('Gagal menyinkronkan alert safety stock:', err);
      } finally {
        this.loading = false;
      }
    },

    /**
     * Mulai polling berkala agar notifikasi Topbar tetap segar secara real-time.
     */
    startPolling(intervalMs = 60000) {
      this.stopPolling();
      this.fetchSummaryPreview();
      this._pollingInterval = setInterval(() => {
        this.fetchSummaryPreview();
      }, intervalMs);
    },

    stopPolling() {
      if (this._pollingInterval) {
        clearInterval(this._pollingInterval);
        this._pollingInterval = null;
      }
    },

    reset() {
      this.stopPolling();
      this.summary = defaultSummary();
      this.previewAlerts = [];
      this.lastUpdated = null;
    },
  },
});
