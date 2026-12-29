<template>
  <AdminLayout>
    <!-- Page Header -->
    <div class="row mb-3">
      <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">Riwayat Transaksi Penjualan (POS)</h4>
            <p class="text-muted mb-0 fs-13">
              Daftar seluruh nota penjualan kasir secara real-time beserta rincian item dan metode pembayaran.
            </p>
          </div>
          <div class="d-flex gap-2">
            <button class="btn btn-light border d-flex align-items-center gap-1" @click="fetchSales" :disabled="loading">
              <i :class="['mdi mdi-refresh fs-16', loading ? 'mdi-spin' : '']"></i>
              <span>Refresh</span>
            </button>
            <router-link to="/pos" class="btn btn-success d-flex align-items-center gap-1 shadow-sm fw-semibold">
              <i class="mdi mdi-calculator fs-16"></i>
              <span>Buka Kasir POS</span>
            </router-link>
          </div>
        </div>
      </div>
    </div>

    <!-- Summary Cards -->
    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Transaksi</p>
                <h4 class="fs-22 fw-bold mb-0 text-dark">{{ summary.total_transactions }} Nota</h4>
                <small class="text-muted fs-11">Sesuai filter aktif</small>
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

      <div class="col-md-4">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Omzet Penjualan</p>
                <h4 class="fs-22 fw-bold mb-0 text-success">{{ formatCurrency(summary.total_revenue) }}</h4>
                <small class="text-muted fs-11">Nilai bersih setelah diskon</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-success-subtle text-success rounded-circle fs-20 p-3">
                  <i class="mdi mdi-cash-multiple"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-md-4">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div v-if="authStore.isSuperAdmin">
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Estimasi Laba Kotor Item</p>
                <h4 class="fs-22 fw-bold mb-0 text-info">{{ formatCurrency(summary.total_profit) }}</h4>
                <small class="text-muted fs-11">Berdasarkan snapshot HPP saat transaksi</small>
              </div>
              <div v-else>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Rata-rata Per Transaksi</p>
                <h4 class="fs-22 fw-bold mb-0 text-info">{{ formatCurrency(averageBasket) }}</h4>
                <small class="text-muted fs-11">Nilai rata-rata belanja pelanggan</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                  <i class="mdi mdi-chart-line"></i>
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
        <div class="row g-2 align-items-center">
          <div class="col-md-3">
            <div class="input-group">
              <span class="input-group-text bg-light border-end-0">
                <i class="mdi mdi-magnify text-muted fs-16"></i>
              </span>
              <input
                type="text"
                class="form-control border-start-0 ps-0"
                v-model="filters.search"
                @input="handleSearch"
                placeholder="Cari No. Invoice / Pelanggan..."
              />
            </div>
          </div>
          <div class="col-md-2">
            <select
              class="form-select"
              v-model="filters.branch_id"
              @change="fetchSales"
              :disabled="authStore.isBranchCashier"
            >
              <option v-if="!authStore.isBranchCashier" value="">Semua Cabang</option>
              <option v-for="b in branches" :key="b.id" :value="b.id">
                {{ b.name }}
              </option>
            </select>
          </div>
          <div class="col-md-2">
            <select class="form-select" v-model="filters.payment_method" @change="fetchSales">
              <option value="">Semua Metode</option>
              <option value="cash">Tunai (Cash)</option>
              <option value="qris">QRIS</option>
              <option value="transfer">Transfer Bank</option>
              <option value="debit">Kartu Debit</option>
            </select>
          </div>
          <div class="col-md-2">
            <input type="date" class="form-control" v-model="filters.date_from" @change="fetchSales" title="Dari Tanggal" />
          </div>
          <div class="col-md-2">
            <input type="date" class="form-control" v-model="filters.date_to" @change="fetchSales" title="Sampai Tanggal" />
          </div>
          <div class="col-md-1 text-end">
            <button type="button" class="btn btn-light border w-100" @click="resetFilters" title="Reset Filter">
              <i class="mdi mdi-filter-remove-outline"></i>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Sales Table -->
    <div class="card shadow-sm border-0 rounded-3">
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light fs-12 text-uppercase text-muted">
              <tr>
                <th style="width: 50px;" class="text-center">#</th>
                <th>No. Invoice</th>
                <th>Waktu Transaksi</th>
                <th>Cabang &amp; Kasir</th>
                <th>Pelanggan</th>
                <th class="text-center">Item</th>
                <th class="text-center">Metode</th>
                <th class="text-end">Total Bayar</th>
                <th v-if="authStore.isSuperAdmin" class="text-end">Laba Item</th>
                <th style="width: 110px;" class="text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="fs-13">
              <tr v-if="loading">
                <td :colspan="authStore.isSuperAdmin ? 10 : 9" class="text-center py-4 text-muted">
                  <div class="spinner-border spinner-border-sm text-primary me-2"></div> Memuat riwayat penjualan...
                </td>
              </tr>
              <tr v-else-if="sales.length === 0">
                <td :colspan="authStore.isSuperAdmin ? 10 : 9" class="text-center py-5 text-muted">
                  <i class="mdi mdi-receipt-text-clock-outline fs-36 d-block mb-2"></i>
                  Belum ada transaksi penjualan pada filter yang dipilih.
                </td>
              </tr>
              <tr v-for="(s, idx) in sales" :key="s.id">
                <td class="text-center text-muted fw-semibold">{{ idx + 1 }}</td>
                <td>
                  <span class="badge bg-light text-primary border font-monospace fs-12 px-2 py-1">
                    {{ s.invoice_number }}
                  </span>
                </td>
                <td>{{ formatDateTime(s.created_at) }}</td>
                <td>
                  <div class="fw-semibold text-dark">{{ s.branch?.name }}</div>
                  <small class="text-muted">Kasir: {{ s.cashier?.name }}</small>
                </td>
                <td>{{ s.customer_name }}</td>
                <td class="text-center">
                  <span class="badge bg-secondary-subtle text-secondary">{{ s.items?.length || 0 }} Item</span>
                </td>
                <td class="text-center">
                  <span :class="['badge text-uppercase px-2 py-1', methodBadge(s.payment_method)]">
                    {{ s.payment_method }}
                  </span>
                </td>
                <td class="text-end fw-bold text-dark">{{ formatCurrency(s.final_amount) }}</td>
                <td v-if="authStore.isSuperAdmin" class="text-end fw-semibold text-success">
                  {{ formatCurrency(s.total_profit) }}
                </td>
                <td class="text-center">
                  <div class="d-flex justify-content-center gap-1">
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-primary"
                      @click="openDetail(s)"
                      title="Lihat Rincian Nota"
                    >
                      <i class="mdi mdi-eye-outline"></i>
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-secondary"
                      @click="printThermalReceipt(s, '80mm')"
                      title="Cetak Struk Thermal 80mm"
                    >
                      <i class="mdi mdi-printer-outline"></i>
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-danger"
                      @click="handlePdf(s, '80mm', false)"
                      :disabled="pdfLoading"
                      title="Buka Nota PDF (DomPDF)"
                    >
                      <i class="mdi mdi-file-pdf-box"></i>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL DETAIL INVOICE -->
    <div v-if="showDetailModal && selectedSale" class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.5);">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
          <div class="modal-header border-bottom py-3">
            <div>
              <h5 class="modal-title fw-bold text-dark">
                Nota Transaksi: {{ selectedSale.invoice_number }}
              </h5>
              <small class="text-muted">{{ formatDateTime(selectedSale.created_at) }}</small>
            </div>
            <button type="button" class="btn-close" @click="showDetailModal = false"></button>
          </div>
          <div class="modal-body p-4">

            <div class="row g-2 bg-light p-3 rounded-3 mb-3 fs-13 border">
              <div class="col-sm-6">
                <span class="text-muted d-block">Cabang Penjualan:</span>
                <strong>{{ selectedSale.branch?.name }} ({{ selectedSale.branch?.code }})</strong>
              </div>
              <div class="col-sm-6">
                <span class="text-muted d-block">Kasir Bertugas:</span>
                <strong>{{ selectedSale.cashier?.name }}</strong>
              </div>
              <div class="col-sm-6">
                <span class="text-muted d-block">Pelanggan:</span>
                <strong>{{ selectedSale.customer_name }}</strong>
              </div>
              <div class="col-sm-6">
                <span class="text-muted d-block">Metode Pembayaran:</span>
                <span :class="['badge text-uppercase', methodBadge(selectedSale.payment_method)]">
                  {{ selectedSale.payment_method }}
                </span>
              </div>
              <div v-if="selectedSale.notes" class="col-12 mt-1">
                <span class="text-muted d-block">Catatan:</span>
                <span class="fst-italic">{{ selectedSale.notes }}</span>
              </div>
            </div>

            <div class="table-responsive border rounded-3 mb-3">
              <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light fs-11 text-uppercase text-muted">
                  <tr>
                    <th>Produk &amp; Varian</th>
                    <th class="text-center">Qty &amp; Satuan</th>
                    <th class="text-end">Harga Satuan</th>
                    <th class="text-end">Diskon/Unit</th>
                    <th class="text-end">Subtotal</th>
                    <th v-if="authStore.isSuperAdmin" class="text-end">HPP Snapshot</th>
                    <th v-if="authStore.isSuperAdmin" class="text-end">Laba</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in selectedSale.items" :key="item.id">
                    <td>
                      <div class="fw-semibold text-dark">{{ item.variant?.product?.name }}</div>
                      <small class="text-muted">{{ item.variant?.variant_name }} ({{ item.variant?.sku }})</small>
                    </td>
                    <td class="text-center fw-semibold">
                      {{ Number(item.quantity) }} {{ item.unit?.short_name || 'pcs' }}
                    </td>
                    <td class="text-end">{{ formatCurrency(item.unit_price) }}</td>
                    <td class="text-end text-danger">
                      {{ Number(item.discount_per_item) > 0 ? '-' + formatCurrency(item.discount_per_item) : '-' }}
                    </td>
                    <td class="text-end fw-bold">{{ formatCurrency(item.subtotal) }}</td>
                    <td v-if="authStore.isSuperAdmin" class="text-end text-muted">
                      {{ formatCurrency(item.hpp) }}
                    </td>
                    <td v-if="authStore.isSuperAdmin" class="text-end text-success fw-semibold">
                      {{ formatCurrency(item.profit) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row justify-content-end">
              <div class="col-md-6">
                <div class="bg-light p-3 rounded-3 fs-13 border">
                  <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Subtotal Item:</span>
                    <span class="fw-semibold">{{ formatCurrency(selectedSale.subtotal) }}</span>
                  </div>
                  <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Diskon Nota:</span>
                    <span class="text-danger fw-semibold">-{{ formatCurrency(selectedSale.discount_amount) }}</span>
                  </div>
                  <div class="d-flex justify-content-between pt-2 border-top mb-1 fs-15">
                    <span class="fw-bold text-dark">Total Tagihan:</span>
                    <span class="fw-bold text-primary">{{ formatCurrency(selectedSale.final_amount) }}</span>
                  </div>
                  <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Dibayar:</span>
                    <span>{{ formatCurrency(selectedSale.paid_amount) }}</span>
                  </div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted">Kembalian:</span>
                    <span class="fw-bold text-success">{{ formatCurrency(selectedSale.change_amount) }}</span>
                  </div>
                </div>
              </div>
            </div>

          </div>
          <div class="modal-footer bg-light border-top py-2 px-4 d-flex flex-wrap justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
              <select class="form-select form-select-sm w-auto" v-model="pdfSize">
                <option value="80mm">Thermal 80mm</option>
                <option value="58mm">Thermal 58mm</option>
                <option value="a4">Kertas A4 (PDF)</option>
              </select>
              <button
                v-if="pdfSize !== 'a4'"
                type="button"
                class="btn btn-sm btn-primary d-flex align-items-center gap-1"
                @click="printThermalReceipt(selectedSale, pdfSize)"
              >
                <i class="mdi mdi-printer-pos-outline"></i>
                <span>Cetak Struk</span>
              </button>
              <button
                type="button"
                class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1"
                :disabled="pdfLoading"
                @click="handlePdf(selectedSale, pdfSize, false)"
              >
                <i class="mdi mdi-file-pdf-box"></i>
                <span>Preview PDF</span>
              </button>
              <button
                type="button"
                class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"
                :disabled="pdfLoading"
                @click="handlePdf(selectedSale, pdfSize, true)"
              >
                <i class="mdi mdi-download"></i>
                <span>Unduh PDF</span>
              </button>
            </div>
            <button type="button" class="btn btn-light border btn-sm" @click="showDetailModal = false">Tutup</button>
          </div>
        </div>
      </div>
    </div>

  </AdminLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../api/axios';
import AdminLayout from '../../layouts/AdminLayout.vue';
import { useAuthStore } from '../../stores/auth';
import { fetchReceiptPdf, printThermalReceipt } from '../../utils/receipt';

const authStore = useAuthStore();

const sales = ref([]);
const branches = ref([]);
const loading = ref(false);

const summary = reactive({
  total_transactions: 0,
  total_revenue: 0,
  total_profit: 0,
});

const filters = reactive({
  search: '',
  branch_id: authStore.isBranchCashier ? authStore.user?.branch_id : '',
  payment_method: '',
  date_from: '',
  date_to: '',
});

const showDetailModal = ref(false);
const selectedSale = ref(null);
const pdfSize = ref('80mm');
const pdfLoading = ref(false);

async function handlePdf(sale, size = '80mm', download = false) {
  if (!sale) return;
  pdfLoading.value = true;
  try {
    await fetchReceiptPdf(sale.id, sale.invoice_number, { size, download });
  } catch (err) {
    console.error('Gagal mencetak PDF nota:', err);
  } finally {
    pdfLoading.value = false;
  }
}

const averageBasket = computed(() => {
  if (!summary.total_transactions) return 0;
  return summary.total_revenue / summary.total_transactions;
});

let searchTimer = null;
function handleSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    fetchSales();
  }, 350);
}

async function fetchSales() {
  loading.value = true;
  try {
    const params = {};
    if (filters.search) params.search = filters.search;
    if (filters.branch_id) params.branch_id = filters.branch_id;
    if (filters.payment_method) params.payment_method = filters.payment_method;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;

    const res = await api.get('/pos/sales', { params });
    sales.value = res.data.data || [];

    const s = res.data.summary || {};
    summary.total_transactions = s.total_transactions || 0;
    summary.total_revenue = s.total_revenue || 0;
    summary.total_profit = s.total_profit || 0;
  } catch (err) {
    console.error('Gagal mengambil riwayat penjualan:', err);
  } finally {
    loading.value = false;
  }
}

async function fetchBranches() {
  try {
    const res = await api.get('/branches');
    branches.value = res.data.data || [];
  } catch (err) {
    console.error('Gagal memuat cabang:', err);
  }
}

function resetFilters() {
  filters.search = '';
  filters.branch_id = authStore.isBranchCashier ? authStore.user?.branch_id : '';
  filters.payment_method = '';
  filters.date_from = '';
  filters.date_to = '';
  fetchSales();
}

function openDetail(sale) {
  selectedSale.value = sale;
  showDetailModal.value = true;
}

function methodBadge(method) {
  switch (method) {
    case 'cash':
      return 'bg-success-subtle text-success';
    case 'qris':
      return 'bg-primary-subtle text-primary';
    case 'transfer':
      return 'bg-info-subtle text-info';
    case 'debit':
      return 'bg-warning-subtle text-warning';
    default:
      return 'bg-secondary-subtle text-secondary';
  }
}

function formatCurrency(val) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
  }).format(Number(val || 0));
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
  fetchSales();
});
</script>
