<template>
  <AdminLayout>
    <!-- Page Header -->
    <div class="row mb-3">
      <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">Peringatan Stok Menipis (Safety Stock Alert)</h4>
            <p class="text-muted mb-0 fs-13">
              Pantau seluruh varian produk dengan stok &le; batas aman minimum agar tidak kehabisan barang saat transaksi POS.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button
              class="btn btn-light border d-flex align-items-center gap-1"
              @click="refreshAll"
              :disabled="loading"
            >
              <i :class="['mdi mdi-refresh fs-16', loading ? 'mdi-spin' : '']"></i>
              <span>Refresh</span>
            </button>
            <router-link to="/inventory" class="btn btn-outline-primary d-flex align-items-center gap-1">
              <i class="mdi mdi-warehouse fs-16"></i>
              <span>Semua Stok</span>
            </router-link>
            <router-link to="/transfers" class="btn btn-primary d-flex align-items-center gap-1 shadow-sm">
              <i class="mdi mdi-truck-fast-outline fs-16"></i>
              <span>Mutasi &amp; Surat Jalan</span>
            </router-link>
          </div>
        </div>
      </div>
    </div>

    <!-- Alert Banner Notifikasi Aksi -->
    <div v-if="alertMessage" :class="['alert', alertType === 'success' ? 'alert-success' : 'alert-danger', 'alert-dismissible', 'fade', 'show']" role="alert">
      <i :class="[alertType === 'success' ? 'mdi mdi-check-circle' : 'mdi mdi-alert-circle', 'me-2 fs-16']"></i>
      {{ alertMessage }}
      <button type="button" class="btn-close" @click="alertMessage = ''"></button>
    </div>

    <!-- Ringkasan Statistik Alert (4 Cards Invoika) -->
    <div class="row g-3 mb-3">
      <div class="col-xl-3 col-md-6">
        <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Alert Aktif</p>
                <h4 :class="['fs-22 fw-bold mb-0', summary.total_alerts > 0 ? 'text-danger' : 'text-success']">
                  {{ summary.total_alerts }} Item
                </h4>
                <small class="text-muted fs-11">Stok &le; batas aman</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-danger-subtle text-danger rounded-circle fs-20 p-3">
                  <i class="mdi mdi-bell-alert-outline"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Stok Habis (Kosong)</p>
                <h4 class="fs-22 fw-bold mb-0 text-danger">{{ summary.out_of_stock_count }} Item</h4>
                <small class="text-danger fs-11">Kuantitas &le; 0 (Prioritas Tinggi)</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-danger text-white rounded-circle fs-20 p-3">
                  <i class="mdi mdi-close-octagon-outline"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Stok Menipis (Kritis)</p>
                <h4 class="fs-22 fw-bold mb-0 text-warning">{{ summary.critical_count }} Item</h4>
                <small class="text-muted fs-11">Mendekati batas minimum</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-warning-subtle text-warning rounded-circle fs-20 p-3">
                  <i class="mdi mdi-alert-outline"></i>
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
                <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Cabang Terdampak</p>
                <h4 class="fs-22 fw-bold mb-0 text-primary">{{ summary.affected_branches_count }} Lokasi</h4>
                <small class="text-muted fs-11">Dari seluruh jaringan cabang</small>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                  <i class="mdi mdi-store-alert-outline"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Ringkasan Cepat Per Cabang (Khusus Owner / Gudang Pusat) -->
    <div v-if="!authStore.isBranchCashier && summary.by_branch?.length" class="card shadow-sm border-0 rounded-3 mb-3">
      <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center gap-2">
        <span class="text-muted fs-12 fw-semibold me-1">
          <i class="mdi mdi-filter-variant me-1"></i>Ringkasan Cabang:
        </span>
        <button
          type="button"
          :class="['btn btn-sm rounded-pill', selectedBranch === '' ? 'btn-primary' : 'btn-light border']"
          @click="selectBranchPill('')"
        >
          Semua ({{ globalAlertsTotal }})
        </button>
        <button
          v-for="b in summary.by_branch"
          :key="b.branch_id"
          type="button"
          :class="[
            'btn btn-sm rounded-pill d-inline-flex align-items-center gap-1',
            String(selectedBranch) === String(b.branch_id) ? 'btn-danger text-white' : 'btn-light border'
          ]"
          @click="selectBranchPill(b.branch_id)"
        >
          <span>{{ b.branch_name }}</span>
          <span class="badge bg-white text-danger rounded-pill fs-10">{{ b.alert_count }}</span>
        </button>
      </div>
    </div>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 rounded-3 mb-3">
      <div class="card-body p-3">
        <div class="row g-2 align-items-center">
          <div class="col-md-4">
            <div class="input-group">
              <span class="input-group-text bg-light border-end-0">
                <i class="mdi mdi-magnify text-muted fs-16"></i>
              </span>
              <input
                type="text"
                class="form-control border-start-0 ps-0"
                v-model="searchKeyword"
                @input="handleSearch"
                placeholder="Cari SKU, Barcode, atau nama produk..."
              />
            </div>
          </div>
          <div class="col-md-3">
            <select
              class="form-select"
              v-model="selectedBranch"
              @change="fetchAlerts"
              :disabled="authStore.isBranchCashier"
            >
              <option v-if="!authStore.isBranchCashier" value="">Semua Cabang &amp; Gudang</option>
              <option v-for="b in branches" :key="b.id" :value="b.id">
                {{ b.name }} ({{ b.code }})
              </option>
            </select>
          </div>
          <div class="col-md-3">
            <select class="form-select" v-model="severityFilter" @change="fetchAlerts">
              <option value="">Semua Tingkat Peringatan</option>
              <option value="out_of_stock">Stok Habis (Kuantitas &le; 0)</option>
              <option value="critical">Stok Menipis (1 s/d Batas Aman)</option>
            </select>
          </div>
          <div class="col-md-2 text-md-end text-muted fs-13">
            Ditampilkan: <strong>{{ alerts.length }}</strong> item
          </div>
        </div>
      </div>
    </div>

    <!-- Tabel Daftar Peringatan Stok Menipis -->
    <div class="card shadow-sm border-0 rounded-3">
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light fs-12 text-uppercase text-muted">
              <tr>
                <th style="width: 50px;" class="text-center">#</th>
                <th>Cabang / Lokasi</th>
                <th>SKU &amp; Barcode</th>
                <th>Produk &amp; Varian</th>
                <th class="text-center">Stok Fisik</th>
                <th class="text-center">Batas Aman</th>
                <th class="text-center">Dalam Perjalanan</th>
                <th class="text-center">Tingkat Alert</th>
                <th style="width: 210px;" class="text-center">Tindakan Cepat</th>
              </tr>
            </thead>
            <tbody class="fs-13">
              <tr v-if="loading">
                <td colspan="9" class="text-center py-4 text-muted">
                  <div class="spinner-border spinner-border-sm text-primary me-2"></div> Memeriksa ambang batas stok cabang...
                </td>
              </tr>
              <tr v-else-if="alerts.length === 0">
                <td colspan="9" class="text-center py-5">
                  <i class="mdi mdi-check-decagram text-success fs-40 d-block mb-2"></i>
                  <h6 class="fw-bold text-dark mb-1">Tidak Ada Peringatan Stok Menipis</h6>
                  <p class="text-muted mb-0 fs-13">Seluruh stok produk pada filter saat ini masih berada di atas batas minimum.</p>
                </td>
              </tr>
              <tr v-for="(item, idx) in alerts" :key="item.id">
                <td class="text-center fw-semibold text-muted">{{ idx + 1 }}</td>
                <td>
                  <div class="fw-bold text-dark">{{ item.branch?.name }}</div>
                  <span class="badge bg-light text-dark border font-monospace fs-11">{{ item.branch?.code }}</span>
                </td>
                <td>
                  <span class="font-monospace fw-bold text-primary">{{ item.variant?.sku }}</span>
                  <small class="text-muted d-block font-monospace">{{ item.variant?.barcode || '-' }}</small>
                </td>
                <td>
                  <div class="fw-semibold text-dark">{{ item.variant?.product?.name }}</div>
                  <small class="text-muted">Varian: {{ item.variant?.variant_name }}</small>
                </td>
                <td class="text-center">
                  <span :class="['fs-16 fw-bold', item.severity === 'out_of_stock' ? 'text-danger' : 'text-warning']">
                    {{ formatNumber(item.quantity) }}
                  </span>
                </td>
                <td class="text-center">
                  <span class="badge bg-light text-dark border font-monospace fs-12 px-2 py-1">
                    {{ item.min_stock_alert }} pcs
                  </span>
                </td>
                <td class="text-center">
                  <span
                    v-if="Number(item.incoming_transit_qty) > 0"
                    class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1 fs-12"
                    title="Sudah ada surat jalan berstatus In Transit menuju cabang ini"
                  >
                    <i class="mdi mdi-truck-fast me-1"></i> +{{ formatNumber(item.incoming_transit_qty) }} OTW
                  </span>
                  <span v-else class="text-muted fs-12">Belum ada</span>
                </td>
                <td class="text-center">
                  <span v-if="item.severity === 'out_of_stock'" class="badge bg-danger text-white px-2 py-1">
                    <i class="mdi mdi-close-octagon-outline me-1"></i> Habis
                  </span>
                  <span v-else class="badge bg-warning text-dark px-2 py-1">
                    <i class="mdi mdi-alert-circle me-1"></i> Menipis (-{{ formatNumber(item.deficit_qty) }})
                  </span>
                </td>
                <td class="text-center">
                  <div class="d-flex justify-content-center gap-1 flex-wrap">
                    <router-link
                      v-if="!item.branch?.is_central_warehouse"
                      :to="{
                        path: '/transfers',
                        query: {
                          restock_variant: item.product_variant_id,
                          target_branch: item.branch_id,
                          qty: suggestedRestockQty(item),
                        }
                      }"
                      class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                      title="Buat Surat Jalan Restock dari Gudang Pusat"
                    >
                      <i class="mdi mdi-truck-delivery-outline"></i>
                      <span>Restock</span>
                    </router-link>
                    <span
                      v-else
                      class="badge bg-secondary-subtle text-secondary border px-2 py-2 fs-11"
                      title="Gudang Pusat perlu pengisian stok awal / pembelian supplier"
                    >
                      Stok Pusat
                    </span>

                    <button
                      v-if="authStore.isSuperAdmin || authStore.isCentralWarehouse"
                      type="button"
                      class="btn btn-sm btn-outline-secondary"
                      @click="openThresholdModal(item)"
                      title="Atur Batas Aman Minimum (Safety Stock)"
                    >
                      <i class="mdi mdi-tune"></i>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL ATUR BATAS AMAN MINIMUM (SAFETY STOCK) -->
    <div v-if="showThresholdModal && editingStock" class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.5);">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
          <div class="modal-header border-bottom py-3">
            <h5 class="modal-title fw-bold text-dark">
              <i class="mdi mdi-tune text-primary me-1"></i> Atur Batas Aman Minimum
            </h5>
            <button type="button" class="btn-close" @click="showThresholdModal = false"></button>
          </div>
          <form @submit.prevent="saveThreshold">
            <div class="modal-body p-4">
              <div class="bg-light p-3 rounded-3 mb-3 fs-13">
                <div class="fw-bold text-dark">{{ editingStock.variant?.product?.name }} ({{ editingStock.variant?.variant_name }})</div>
                <div class="text-muted">Cabang: <strong>{{ editingStock.branch?.name }}</strong> • Stok Fisik: <strong>{{ formatNumber(editingStock.quantity) }} pcs</strong></div>
              </div>

              <div class="mb-2">
                <label class="form-label fw-semibold">Batas Minimum Alert (Safety Stock) <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input
                    type="number"
                    class="form-control fw-bold"
                    v-model.number="thresholdValue"
                    min="0"
                    max="100000"
                    required
                  />
                  <span class="input-group-text">pcs</span>
                </div>
                <small class="text-muted d-block mt-1">
                  Peringatan akan aktif otomatis apabila stok fisik berada di angka &le; batas ini.
                </small>
              </div>
            </div>
            <div class="modal-footer bg-light border-top py-2 px-4">
              <button type="button" class="btn btn-light" @click="showThresholdModal = false">Batal</button>
              <button type="submit" class="btn btn-primary fw-semibold" :disabled="savingThreshold">
                <span v-if="savingThreshold" class="spinner-border spinner-border-sm me-1"></span>
                <span>Simpan Batas Aman</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

  </AdminLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../api/axios';
import AdminLayout from '../../layouts/AdminLayout.vue';
import { useAlertStore } from '../../stores/alert';
import { useAuthStore } from '../../stores/auth';

const authStore = useAuthStore();
const alertStore = useAlertStore();

const alerts = ref([]);
const branches = ref([]);
const loading = ref(false);

const summary = reactive({
  total_alerts: 0,
  out_of_stock_count: 0,
  critical_count: 0,
  affected_branches_count: 0,
  by_branch: [],
});

const searchKeyword = ref('');
const selectedBranch = ref(authStore.isBranchCashier ? authStore.user?.branch_id : '');
const severityFilter = ref('');

const globalAlertsTotal = computed(() =>
  (summary.by_branch || []).reduce((total, b) => total + Number(b.alert_count || 0), 0)
);

const alertMessage = ref('');
const alertType = ref('success');

// Modal Edit Batas Aman
const showThresholdModal = ref(false);
const editingStock = ref(null);
const thresholdValue = ref(10);
const savingThreshold = ref(false);

let searchTimeout = null;
function handleSearch() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchAlerts();
  }, 350);
}

function selectBranchPill(branchId) {
  selectedBranch.value = branchId;
  fetchAlerts();
}

async function fetchAlerts() {
  loading.value = true;
  try {
    const params = {};
    if (searchKeyword.value) params.search = searchKeyword.value;
    if (selectedBranch.value) params.branch_id = selectedBranch.value;
    if (severityFilter.value) params.severity = severityFilter.value;

    const res = await api.get('/alerts/low-stock', { params });
    alerts.value = res.data.data || [];

    const s = res.data.summary || {};
    summary.total_alerts = s.total_alerts || 0;
    summary.out_of_stock_count = s.out_of_stock_count || 0;
    summary.critical_count = s.critical_count || 0;
    summary.affected_branches_count = s.affected_branches_count || 0;
    summary.by_branch = s.by_branch || [];
  } catch (err) {
    showNotice('Gagal mengambil data peringatan stok menipis.', 'danger');
  } finally {
    loading.value = false;
  }
}

async function fetchBranches() {
  try {
    const res = await api.get('/branches');
    branches.value = res.data.data || [];
  } catch (err) {
    console.error('Gagal mengambil daftar cabang:', err);
  }
}

async function refreshAll() {
  await Promise.all([
    fetchAlerts(),
    alertStore.fetchSummaryPreview(),
  ]);
}

function suggestedRestockQty(item) {
  const minAlert = Number(item.min_stock_alert || 10);
  const current = Math.max(0, Number(item.quantity || 0));
  return Math.max(10, (minAlert * 2) - current);
}

function openThresholdModal(item) {
  editingStock.value = item;
  thresholdValue.value = Number(item.min_stock_alert || 0);
  showThresholdModal.value = true;
}

async function saveThreshold() {
  if (!editingStock.value) return;
  savingThreshold.value = true;
  try {
    await api.patch(`/alerts/low-stock/${editingStock.value.id}`, {
      min_stock_alert: thresholdValue.value,
    });
    showThresholdModal.value = false;
    showNotice('Batas aman minimum (Safety Stock) berhasil diperbarui.', 'success');
    await refreshAll();
  } catch (err) {
    showNotice(err.response?.data?.message || 'Gagal memperbarui batas aman.', 'danger');
  } finally {
    savingThreshold.value = false;
  }
}

function showNotice(msg, type = 'success') {
  alertMessage.value = msg;
  alertType.value = type;
  setTimeout(() => {
    alertMessage.value = '';
  }, 4500);
}

function formatNumber(num) {
  return Number(num || 0).toLocaleString('id-ID');
}

onMounted(() => {
  fetchBranches();
  fetchAlerts();
});
</script>
