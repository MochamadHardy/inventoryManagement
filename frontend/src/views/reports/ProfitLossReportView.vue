<template>
  <AdminLayout>
    <!-- Header -->
    <div class="row mb-3">
      <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">Analisis Laba Kotor (HPP vs Harga Jual)</h4>
            <p class="text-muted mb-0 fs-13">
              Evaluasi omzet bersih terhadap modal HPP riil (snapshot saat transaksi) dan marjin keuntungan per cabang maupun varian produk.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <router-link to="/reports/sales" class="btn btn-outline-primary d-flex align-items-center gap-1">
              <i class="mdi mdi-chart-line fs-16"></i>
              <span>Laporan Omzet</span>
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

    <!-- 4 KPI Profit Cards -->
    <div class="row g-3 mb-3">
      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Omzet Bersih</p>
                <h4 class="fs-20 fw-bold mb-0 text-primary">{{ formatCurrency(summary.net_revenue) }}</h4>
                <small class="text-muted fs-11">
                  Setelah diskon nota {{ formatCurrency(summary.total_invoice_discount) }}
                </small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                  <i class="mdi mdi-cash-register"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total HPP (Modal)</p>
                <h4 class="fs-20 fw-bold mb-0 text-warning">{{ formatCurrency(summary.total_hpp) }}</h4>
                <small class="text-muted fs-11">{{ formatNumber(summary.total_units_sold) }} unit terjual</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-warning-subtle text-warning rounded-circle fs-20 p-3">
                  <i class="mdi mdi-package-variant-closed"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Laba Kotor (Gross Profit)</p>
                <h4 :class="['fs-20 fw-bold mb-0', summary.gross_profit >= 0 ? 'text-success' : 'text-danger']">
                  {{ formatCurrency(summary.gross_profit) }}
                </h4>
                <small class="text-muted fs-11">Omzet Bersih - Total HPP</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-success-subtle text-success rounded-circle fs-20 p-3">
                  <i class="mdi mdi-trending-up"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Marjin Keuntungan</p>
                <h4 class="fs-20 fw-bold mb-0 text-info">{{ summary.profit_margin_pct }}%</h4>
                <small class="text-muted fs-11">Dari {{ summary.total_transactions }} transaksi</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                  <i class="mdi mdi-percent-outline"></i>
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
          <div class="col-md-3">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Cabang</label>
            <select class="form-select form-select-sm" v-model="filters.branch_id" @change="fetchProfitLoss">
              <option value="">Semua Cabang</option>
              <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Metode Pembayaran</label>
            <select class="form-select form-select-sm" v-model="filters.payment_method" @change="fetchProfitLoss">
              <option value="">Semua Metode</option>
              <option value="cash">Tunai (Cash)</option>
              <option value="qris">QRIS</option>
              <option value="transfer">Transfer Bank</option>
              <option value="debit">Kartu Debit</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Dari Tanggal</label>
            <input type="date" class="form-control form-control-sm" v-model="filters.date_from" @change="fetchProfitLoss" />
          </div>
          <div class="col-md-3">
            <label class="form-label fs-11 fw-semibold text-muted mb-1">Sampai Tanggal</label>
            <div class="d-flex gap-1">
              <input type="date" class="form-control form-control-sm" v-model="filters.date_to" @change="fetchProfitLoss" />
              <button type="button" class="btn btn-sm btn-light border" @click="resetFilters" title="Reset Filter">
                <i class="mdi mdi-refresh"></i>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Performa Laba Per Cabang -->
    <div class="card shadow-sm border-0 rounded-3 mb-3">
      <div class="card-header bg-white border-bottom py-2 px-3">
        <h6 class="mb-0 fw-bold text-dark fs-14">
          <i class="mdi mdi-store-check-outline text-primary me-1"></i> Perbandingan Profitabilitas Per Cabang
        </h6>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 fs-13">
            <thead class="table-light fs-11 text-uppercase text-muted">
              <tr>
                <th>Cabang</th>
                <th class="text-center">Transaksi</th>
                <th class="text-end">Omzet Bersih</th>
                <th class="text-end">Total HPP Modal</th>
                <th class="text-end">Laba Kotor</th>
                <th class="text-center" style="width: 170px;">Marjin Profit</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="6" class="text-center py-4 text-muted">Menghitung laba per cabang...</td>
              </tr>
              <tr v-else-if="byBranch.length === 0">
                <td colspan="6" class="text-center py-4 text-muted">Belum ada data transaksi pada filter ini.</td>
              </tr>
              <tr v-for="b in byBranch" :key="b.branch_id">
                <td>
                  <span class="fw-bold text-dark">{{ b.branch_name }}</span>
                  <span class="badge bg-light text-dark border font-monospace ms-2 fs-10">{{ b.branch_code }}</span>
                </td>
                <td class="text-center">{{ b.transactions_count }} Nota</td>
                <td class="text-end fw-semibold">{{ formatCurrency(b.net_revenue) }}</td>
                <td class="text-end text-muted">{{ formatCurrency(b.total_hpp) }}</td>
                <td class="text-end fw-bold text-success">{{ formatCurrency(b.gross_profit) }}</td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height: 7px;">
                      <div
                        class="progress-bar bg-success"
                        :style="{ width: Math.max(0, Math.min(100, b.margin_pct)) + '%' }"
                      ></div>
                    </div>
                    <span class="fw-bold fs-12">{{ b.margin_pct }}%</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Analisis Profit Per Varian Produk -->
    <div class="card shadow-sm border-0 rounded-3">
      <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold text-dark fs-14">
          <i class="mdi mdi-trophy-outline text-warning me-1"></i> Profitabilitas Per Varian Produk (Terlaris s/d Terendah)
        </h6>
        <span class="badge bg-light text-muted border fs-11">{{ byProduct.length }} Varian Terjual</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 fs-13">
            <thead class="table-light fs-11 text-uppercase text-muted">
              <tr>
                <th class="text-center" style="width: 45px;">#</th>
                <th>SKU &amp; Produk</th>
                <th class="text-center">Qty Terjual</th>
                <th class="text-end">Nilai Jual Bruto</th>
                <th class="text-end">Diskon Item</th>
                <th class="text-end">Penjualan Bersih</th>
                <th class="text-end">Total HPP</th>
                <th class="text-end">Laba Item</th>
                <th class="text-center">Marjin</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="byProduct.length === 0">
                <td colspan="9" class="text-center py-4 text-muted">Belum ada rincian penjualan produk.</td>
              </tr>
              <tr v-for="(p, idx) in byProduct" :key="p.product_variant_id">
                <td class="text-center fw-semibold text-muted">{{ idx + 1 }}</td>
                <td>
                  <div class="fw-bold text-dark">{{ p.product_name }}</div>
                  <small class="text-muted">
                    {{ p.variant_name }} • <span class="font-monospace text-primary">{{ p.sku }}</span>
                  </small>
                </td>
                <td class="text-center fw-bold">{{ formatNumber(p.total_qty_sold) }}</td>
                <td class="text-end">{{ formatCurrency(p.gross_item_revenue) }}</td>
                <td class="text-end text-danger">
                  {{ Number(p.total_item_discount) > 0 ? '-' + formatCurrency(p.total_item_discount) : '-' }}
                </td>
                <td class="text-end fw-semibold">{{ formatCurrency(p.net_item_revenue) }}</td>
                <td class="text-end text-muted">{{ formatCurrency(p.total_hpp) }}</td>
                <td class="text-end fw-bold text-success">{{ formatCurrency(p.item_gross_profit) }}</td>
                <td class="text-center">
                  <span :class="['badge', p.margin_pct >= 20 ? 'bg-success-subtle text-success' : 'bg-info-subtle text-info']">
                    {{ p.margin_pct }}%
                  </span>
                </td>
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
const byBranch = ref([]);
const byProduct = ref([]);

const summary = reactive({
  total_transactions: 0,
  total_units_sold: 0,
  gross_sales: 0,
  total_item_discount: 0,
  total_invoice_discount: 0,
  net_revenue: 0,
  total_hpp: 0,
  gross_profit: 0,
  profit_margin_pct: 0,
});

const filters = reactive({
  branch_id: '',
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

async function fetchProfitLoss() {
  loading.value = true;
  errorMsg.value = '';
  try {
    const params = {};
    if (filters.branch_id) params.branch_id = filters.branch_id;
    if (filters.payment_method) params.payment_method = filters.payment_method;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;

    const res = await api.get('/reports/profit-loss', { params });
    Object.assign(summary, res.data.summary || {});
    byBranch.value = res.data.by_branch || [];
    byProduct.value = res.data.by_product || [];
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Gagal memuat analisis laba kotor.';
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
  filters.payment_method = '';
  filters.date_from = '';
  filters.date_to = '';
  fetchProfitLoss();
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

onMounted(() => {
  fetchBranches();
  fetchProfitLoss();
});
</script>
