<template>
  <AdminLayout>
    <!-- Header -->
    <div class="row mb-3">
      <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">Laporan Omzet &amp; Penjualan</h4>
            <p class="text-muted mb-0 fs-13">
              Rekapitulasi penjualan harian maupun bulanan di seluruh cabang, kasir, dan metode pembayaran.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <router-link to="/reports/profit-loss" class="btn btn-outline-primary d-flex align-items-center gap-1">
              <i class="mdi mdi-cash-multiple fs-16"></i>
              <span>Analisis Laba Kotor</span>
            </router-link>
            <button
              type="button"
              class="btn btn-success d-flex align-items-center gap-1 shadow-sm fw-semibold"
              :disabled="exporting"
              @click="handleExportExcel"
            >
              <span v-if="exporting" class="spinner-border spinner-border-sm"></span>
              <i v-else class="mdi mdi-microsoft-excel fs-17"></i>
              <span>{{ exporting ? 'Menyiapkan Excel...' : 'Ekspor Excel (.xlsx)' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="errorMsg" class="alert alert-danger alert-dismissible fade show" role="alert">
      <i class="mdi mdi-alert-circle me-2"></i>{{ errorMsg }}
      <button type="button" class="btn-close" @click="errorMsg = ''"></button>
    </div>

    <!-- 4 KPI Cards -->
    <div class="row g-3 mb-3">
      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Omzet Bersih</p>
                <h4 class="fs-20 fw-bold mb-0 text-success">{{ formatCurrency(summary.total_revenue) }}</h4>
                <small class="text-muted fs-11">Bruto: {{ formatCurrency(summary.gross_subtotal) }}</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-success-subtle text-success rounded-circle fs-20 p-3">
                  <i class="mdi mdi-currency-usd"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Jumlah Transaksi</p>
                <h4 class="fs-20 fw-bold mb-0 text-primary">{{ summary.total_transactions }} Nota</h4>
                <small class="text-muted fs-11">{{ formatNumber(summary.total_items_qty) }} unit terjual</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                  <i class="mdi mdi-receipt-text-outline"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Rata-rata Nilai Nota</p>
                <h4 class="fs-20 fw-bold mb-0 text-info">{{ formatCurrency(summary.average_order_value) }}</h4>
                <small class="text-muted fs-11">Per transaksi checkout</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                  <i class="mdi mdi-cart-check"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Diskon Nota</p>
                <h4 class="fs-20 fw-bold mb-0 text-danger">{{ formatCurrency(summary.total_invoice_discount) }}</h4>
                <small class="text-muted fs-11">Potongan langsung di kasir</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-danger-subtle text-danger rounded-circle fs-20 p-3">
                  <i class="mdi mdi-tag-minus-outline"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 rounded-3 mb-3">
      <div class="card-body p-3">
        <div class="row g-2 align-items-end">
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Pengelompokan</label>
            <select class="form-select form-select-sm" v-model="filters.group_by" @change="fetchReport">
              <option value="daily">Rekap Harian</option>
              <option value="monthly">Rekap Bulanan</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Cabang</label>
            <select class="form-select form-select-sm" v-model="filters.branch_id" @change="fetchReport">
              <option value="">Semua Cabang</option>
              <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Kasir</label>
            <select class="form-select form-select-sm" v-model="filters.cashier_id" @change="fetchReport">
              <option value="">Semua Kasir</option>
              <option v-for="c in cashiers" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Metode Bayar</label>
            <select class="form-select form-select-sm" v-model="filters.payment_method" @change="fetchReport">
              <option value="">Semua Metode</option>
              <option value="cash">Tunai (Cash)</option>
              <option value="qris">QRIS</option>
              <option value="transfer">Transfer Bank</option>
              <option value="debit">Kartu Debit</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Dari Tanggal</label>
            <input type="date" class="form-control form-control-sm" v-model="filters.date_from" @change="fetchReport" />
          </div>
          <div class="col-md-2">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Sampai Tanggal</label>
            <div class="d-flex gap-1">
              <input type="date" class="form-control form-control-sm" v-model="filters.date_to" @change="fetchReport" />
              <button type="button" class="btn btn-sm btn-light border" @click="resetFilters" title="Reset Filter">
                <i class="mdi mdi-refresh"></i>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Breakdown Section -->
    <div class="row g-3 mb-3">
      <!-- Tabel Rekap Harian / Bulanan -->
      <div class="col-lg-7">
        <div class="card shadow-sm border-0 rounded-3 h-100">
          <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark fs-14">
              <i class="mdi mdi-calendar-range text-primary me-1"></i>
              Rekap Omzet {{ filters.group_by === 'monthly' ? 'Bulanan' : 'Harian' }}
            </h6>
            <span class="badge bg-light text-muted border fs-11">{{ breakdown.length }} Periode</span>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0 fs-13">
                <thead class="table-light fs-11 text-uppercase text-muted">
                  <tr>
                    <th>Periode</th>
                    <th class="text-center">Nota</th>
                    <th class="text-end">Subtotal Bruto</th>
                    <th class="text-end">Diskon</th>
                    <th class="text-end">Omzet Bersih</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="loading">
                    <td colspan="5" class="text-center py-4 text-muted">Memuat rekap periode...</td>
                  </tr>
                  <tr v-else-if="breakdown.length === 0">
                    <td colspan="5" class="text-center py-4 text-muted">Belum ada data penjualan pada periode ini.</td>
                  </tr>
                  <tr v-for="row in breakdown" :key="row.period">
                    <td class="fw-semibold font-monospace">{{ formatPeriod(row.period) }}</td>
                    <td class="text-center">
                      <span class="badge bg-primary-subtle text-primary">{{ row.transactions_count }}</span>
                    </td>
                    <td class="text-end">{{ formatCurrency(row.gross_subtotal) }}</td>
                    <td class="text-end text-danger">
                      {{ Number(row.discount_amount) > 0 ? '-' + formatCurrency(row.discount_amount) : '-' }}
                    </td>
                    <td class="text-end fw-bold text-success">{{ formatCurrency(row.total_revenue) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- Kontribusi Cabang & Metode Pembayaran -->
      <div class="col-lg-5 d-flex flex-column gap-3">
        <div class="card shadow-sm border-0 rounded-3">
          <div class="card-header bg-white border-bottom py-2 px-3">
            <h6 class="mb-0 fw-bold text-dark fs-14">
              <i class="mdi mdi-store-outline text-info me-1"></i> Kontribusi Per Cabang
            </h6>
          </div>
          <div class="card-body p-3">
            <div v-if="byBranch.length === 0" class="text-center text-muted fs-13 py-2">Belum ada transaksi.</div>
            <div v-for="b in byBranch" :key="b.branch_id" class="mb-3 last-mb-0">
              <div class="d-flex justify-content-between fs-13 mb-1">
                <span class="fw-semibold text-dark">{{ b.branch_name }} ({{ b.transactions_count }} nota)</span>
                <span class="fw-bold text-primary">{{ formatCurrency(b.total_revenue) }}</span>
              </div>
              <div class="progress" style="height: 6px;">
                <div
                  class="progress-bar bg-primary"
                  role="progressbar"
                  :style="{ width: branchSharePct(b.total_revenue) + '%' }"
                ></div>
              </div>
            </div>
          </div>
        </div>

        <div class="card shadow-sm border-0 rounded-3 flex-grow-1">
          <div class="card-header bg-white border-bottom py-2 px-3">
            <h6 class="mb-0 fw-bold text-dark fs-14">
              <i class="mdi mdi-credit-card-check-outline text-success me-1"></i> Metode Pembayaran
            </h6>
          </div>
          <div class="card-body p-0">
            <table class="table table-sm align-middle mb-0 fs-13">
              <tbody>
                <tr v-if="byPaymentMethod.length === 0">
                  <td class="text-center text-muted py-3">Belum ada data metode pembayaran.</td>
                </tr>
                <tr v-for="pm in byPaymentMethod" :key="pm.payment_method">
                  <td class="ps-3 py-2">
                    <span class="badge bg-secondary-subtle text-secondary text-uppercase">{{ pm.payment_method }}</span>
                  </td>
                  <td class="text-center text-muted">{{ pm.transactions_count }} Nota</td>
                  <td class="text-end pe-3 fw-bold text-dark">{{ formatCurrency(pm.total_revenue) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Tabel Rincian Transaksi -->
    <div class="card shadow-sm border-0 rounded-3">
      <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold text-dark fs-14">
          <i class="mdi mdi-format-list-bulleted text-primary me-1"></i> Daftar Transaksi Terfilter
        </h6>
        <small class="text-muted">Menampilkan maksimal 200 nota terbaru</small>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 fs-13">
            <thead class="table-light fs-11 text-uppercase text-muted">
              <tr>
                <th>No. Invoice</th>
                <th>Waktu</th>
                <th>Cabang</th>
                <th>Kasir</th>
                <th>Pelanggan</th>
                <th class="text-center">Metode</th>
                <th class="text-end">Total Bayar</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="sales.length === 0">
                <td colspan="7" class="text-center py-4 text-muted">Tidak ada transaksi sesuai filter.</td>
              </tr>
              <tr v-for="s in sales" :key="s.id">
                <td class="font-monospace fw-bold text-primary">{{ s.invoice_number }}</td>
                <td>{{ formatDateTime(s.created_at) }}</td>
                <td>{{ s.branch?.name }}</td>
                <td>{{ s.cashier?.name }}</td>
                <td>{{ s.customer_name }}</td>
                <td class="text-center">
                  <span class="badge bg-light text-dark border text-uppercase fs-11">{{ s.payment_method }}</span>
                </td>
                <td class="text-end fw-bold">{{ formatCurrency(s.final_amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../api/axios';
import AdminLayout from '../../layouts/AdminLayout.vue';
import { downloadSalesProfitExcel } from '../../utils/reportExport';

const loading = ref(false);
const exporting = ref(false);
const errorMsg = ref('');

const branches = ref([]);
const cashiers = ref([]);
const breakdown = ref([]);
const byPaymentMethod = ref([]);
const byBranch = ref([]);
const sales = ref([]);

const summary = reactive({
  total_transactions: 0,
  total_items_qty: 0,
  gross_subtotal: 0,
  total_invoice_discount: 0,
  total_revenue: 0,
  average_order_value: 0,
});

const filters = reactive({
  group_by: 'daily',
  branch_id: '',
  cashier_id: '',
  payment_method: '',
  date_from: '',
  date_to: '',
});

async function fetchBranches() {
  try {
    const res = await api.get('/branches');
    branches.value = res.data.data || [];
  } catch (err) {
    console.error('Gagal memuat cabang:', err);
  }
}

async function fetchReport() {
  loading.value = true;
  errorMsg.value = '';
  try {
    const params = { group_by: filters.group_by };
    if (filters.branch_id) params.branch_id = filters.branch_id;
    if (filters.cashier_id) params.cashier_id = filters.cashier_id;
    if (filters.payment_method) params.payment_method = filters.payment_method;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;

    const res = await api.get('/reports/sales', { params });
    Object.assign(summary, res.data.summary || {});
    breakdown.value = res.data.breakdown || [];
    byPaymentMethod.value = res.data.by_payment_method || [];
    byBranch.value = res.data.by_branch || [];
    cashiers.value = res.data.cashiers || [];
    sales.value = res.data.data || [];
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Gagal memuat laporan penjualan.';
  } finally {
    loading.value = false;
  }
}

async function handleExportExcel() {
  exporting.value = true;
  errorMsg.value = '';
  try {
    await downloadSalesProfitExcel(filters);
  } catch (err) {
    errorMsg.value = 'Gagal mengekspor laporan ke Excel.';
  } finally {
    exporting.value = false;
  }
}

function resetFilters() {
  filters.branch_id = '';
  filters.cashier_id = '';
  filters.payment_method = '';
  filters.date_from = '';
  filters.date_to = '';
  fetchReport();
}

function branchSharePct(rev) {
  if (!summary.total_revenue || summary.total_revenue <= 0) return 0;
  return Math.min(100, Math.round((Number(rev) / Number(summary.total_revenue)) * 100));
}

function formatPeriod(p) {
  if (!p) return '-';
  if (filters.group_by === 'monthly') {
    const [yr, mo] = String(p).split('-');
    const date = new Date(Number(yr), Number(mo) - 1, 1);
    return date.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
  }
  return new Date(p).toLocaleDateString('id-ID', {
    weekday: 'short',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
}

function formatCurrency(val) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
  }).format(Number(val || 0));
}

function formatNumber(val) {
  return Number(val || 0).toLocaleString('id-ID');
}

function formatDateTime(dt) {
  if (!dt) return '-';
  return new Date(dt).toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

onMounted(() => {
  fetchBranches();
  fetchReport();
});
</script>
