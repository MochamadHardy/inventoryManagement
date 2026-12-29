<template>
  <AdminLayout>
    <!-- Header Greeting & Contextual Quick Actions -->
    <div class="row mb-3 pb-1">
      <div class="col-12">
        <div class="d-flex align-items-lg-center flex-lg-row flex-column justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">
              Selamat Datang, {{ authStore.user?.name }}!
            </h4>
            <p class="text-muted mb-0 fs-13">
              Role: <span class="badge bg-primary-subtle text-primary fw-semibold">{{ authStore.roleLabel }}</span>
              • Lokasi: <span class="fw-semibold text-dark">{{ authStore.user?.branch?.name || 'Kantor Pusat (Global)' }}</span>
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button
              type="button"
              class="btn btn-light border d-flex align-items-center gap-1"
              @click="fetchDashboard"
              :disabled="loading"
            >
              <i :class="['mdi mdi-refresh fs-16', loading ? 'mdi-spin' : '']"></i>
              <span>Refresh Live</span>
            </button>
            <router-link
              v-if="authStore.isSuperAdmin || authStore.isBranchCashier"
              to="/pos"
              class="btn btn-success d-flex align-items-center gap-1 shadow-sm fw-semibold"
            >
              <i class="mdi mdi-cash-register fs-16"></i>
              <span>Buka POS Kasir</span>
            </router-link>
            <router-link
              v-if="authStore.isSuperAdmin || authStore.isCentralWarehouse"
              to="/transfers"
              class="btn btn-primary d-flex align-items-center gap-1 shadow-sm"
            >
              <i class="mdi mdi-truck-fast-outline fs-16"></i>
              <span>Mutasi &amp; Surat Jalan</span>
            </router-link>
            <button
              type="button"
              class="btn btn-outline-secondary d-flex align-items-center gap-1"
              @click="showRbacPlayground = !showRbacPlayground"
              title="Uji Endpoint Proteksi RBAC"
            >
              <i class="mdi mdi-shield-check-outline fs-16"></i>
              <span>{{ showRbacPlayground ? 'Tutup Uji RBAC' : 'Uji RBAC' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="loading && !loadedOnce" class="text-center py-5 text-muted">
      <div class="spinner-border text-primary mb-2"></div>
      <p class="mb-0 fs-13">Memuat analitik live dashboard...</p>
    </div>

    <!-- ================================================================== -->
    <!-- 1. DASHBOARD KHUSUS SUPER ADMIN (OWNER PUSAT)                      -->
    <!-- ================================================================== -->
    <template v-else-if="authStore.isSuperAdmin">
      <!-- 4 Live KPI Cards -->
      <div class="row g-3 mb-3">
        <div class="col-xl-3 col-md-6">
          <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
              <div class="d-flex align-items-center justify-content-between">
                <div>
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Omzet Hari Ini</p>
                  <h4 class="fs-20 fw-bold mb-1 text-primary">{{ formatCurrency(kpis.today_revenue) }}</h4>
                  <small class="text-muted fs-11">
                    {{ kpis.today_transactions || 0 }} nota • Bulan ini: <strong>{{ formatCurrency(kpis.month_revenue) }}</strong>
                  </small>
                </div>
                <div class="avatar-sm flex-shrink-0">
                  <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                    <i class="mdi mdi-cash-multiple"></i>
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
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Laba Kotor Hari Ini</p>
                  <h4 class="fs-20 fw-bold mb-1 text-success">{{ formatCurrency(kpis.today_gross_profit) }}</h4>
                  <small class="text-muted fs-11">
                    Laba bulan ini: <strong class="text-success">{{ formatCurrency(kpis.month_gross_profit) }}</strong>
                  </small>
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
          <router-link to="/alerts/low-stock" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Safety Stock Alert</p>
                    <h4 :class="['fs-20 fw-bold mb-1', liveAlertCount > 0 ? 'text-danger' : 'text-success']">
                      {{ liveAlertCount }} Item
                    </h4>
                    <small :class="['fs-11', liveAlertCount > 0 ? 'text-danger' : 'text-success']">
                      {{ liveAlertCount > 0 ? 'Klik untuk restock segera' : 'Seluruh cabang aman' }}
                    </small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span :class="['avatar-title rounded-circle fs-20 p-3', liveAlertCount > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success']">
                      <i class="mdi mdi-alert-octagon-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>

        <div class="col-xl-3 col-md-6">
          <router-link to="/transfers" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Logistik Mutasi Stok</p>
                    <h4 class="fs-20 fw-bold mb-1 text-info">{{ kpis.in_transit_transfers || 0 }} In Transit</h4>
                    <small class="text-muted fs-11">
                      {{ kpis.pending_transfers || 0 }} surat jalan menunggu kirim
                    </small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                      <i class="mdi mdi-truck-delivery-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>
      </div>

      <!-- Charts Row: 7-Day Sales Trend + Top Branches -->
      <div class="row g-3 mb-3">
        <div class="col-xl-8">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-chart-areaspline text-primary me-1"></i> Tren Omzet &amp; Laba Kotor (7 Hari Terakhir)
              </h6>
              <router-link to="/reports/profit-loss" class="btn btn-sm btn-soft-primary fs-11">
                Laporan Lengkap <i class="mdi mdi-arrow-right ms-1"></i>
              </router-link>
            </div>
            <div class="card-body p-3">
              <ApexChart
                type="area"
                height="285"
                :series="ownerTrendSeries"
                :options="ownerTrendOptions"
              />
            </div>
          </div>
        </div>

        <div class="col-xl-4">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-store-check text-success me-1"></i> Cabang Paling Laris
              </h6>
            </div>
            <div class="card-body p-3 d-flex flex-column">
              <div v-if="hasBranchSales">
                <ApexChart
                  type="donut"
                  height="210"
                  :series="ownerBranchSeries"
                  :options="ownerBranchOptions"
                />
              </div>
              <div v-else class="text-center py-4 text-muted fs-13">
                Belum ada transaksi cabang untuk grafik distribusi.
              </div>

              <div class="mt-auto pt-2 border-top">
                <div
                  v-for="(b, idx) in topBranches"
                  :key="b.id"
                  class="d-flex justify-content-between align-items-center py-1 fs-12"
                >
                  <span class="text-dark fw-semibold text-truncate" style="max-width: 170px;">
                    {{ idx + 1 }}. {{ b.name }}
                  </span>
                  <span class="text-primary fw-bold">{{ formatCurrency(b.total_revenue) }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Tables Row: Top Products + Recent Sales -->
      <div class="row g-3 mb-4">
        <div class="col-lg-6">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-trophy-outline text-warning me-1"></i> Produk Terlaris
              </h6>
              <router-link to="/products" class="text-primary fs-12 text-decoration-none">Master Produk</router-link>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 fs-13">
                  <thead class="table-light fs-11 text-uppercase text-muted">
                    <tr>
                      <th>Produk &amp; Varian</th>
                      <th class="text-center">Qty Terjual</th>
                      <th class="text-end">Omzet</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-if="topProducts.length === 0">
                      <td colspan="3" class="text-center py-4 text-muted">Belum ada data penjualan produk.</td>
                    </tr>
                    <tr v-for="p in topProducts" :key="p.sku">
                      <td>
                        <div class="fw-semibold text-dark">{{ p.product_name }}</div>
                        <small class="text-muted">{{ p.variant_name }} • {{ p.sku }}</small>
                      </td>
                      <td class="text-center fw-bold text-primary">{{ formatNumber(p.total_qty) }}</td>
                      <td class="text-end fw-bold text-success">{{ formatCurrency(p.total_revenue) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-receipt-text-outline text-info me-1"></i> Transaksi POS Terbaru
              </h6>
              <router-link to="/sales" class="text-primary fs-12 text-decoration-none">Lihat Semua</router-link>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 fs-13">
                  <thead class="table-light fs-11 text-uppercase text-muted">
                    <tr>
                      <th>Invoice</th>
                      <th>Cabang &amp; Kasir</th>
                      <th class="text-end">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-if="recentSales.length === 0">
                      <td colspan="3" class="text-center py-4 text-muted">Belum ada transaksi penjualan POS.</td>
                    </tr>
                    <tr v-for="s in recentSales" :key="s.id">
                      <td>
                        <span class="font-monospace fw-bold text-primary">{{ s.invoice_number }}</span>
                        <small class="d-block text-muted fs-11">{{ formatDateTime(s.created_at) }}</small>
                      </td>
                      <td>
                        <div class="fw-semibold text-dark">{{ s.branch?.name }}</div>
                        <small class="text-muted">{{ s.cashier?.name }}</small>
                      </td>
                      <td class="text-end fw-bold text-success">{{ formatCurrency(s.final_amount) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ================================================================== -->
    <!-- 2. DASHBOARD KEPALA GUDANG PUSAT (CENTRAL WAREHOUSE)               -->
    <!-- ================================================================== -->
    <template v-else-if="authStore.isCentralWarehouse">
      <div class="row g-3 mb-3">
        <div class="col-xl-3 col-md-6">
          <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
              <div class="d-flex align-items-center justify-content-between">
                <div>
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Stok Fisik Gudang Pusat</p>
                  <h4 class="fs-20 fw-bold mb-1 text-primary">{{ formatNumber(kpis.warehouse_total_qty) }} pcs</h4>
                  <small class="text-muted fs-11">Reserved Transit: {{ formatNumber(kpis.warehouse_reserved_qty) }} pcs</small>
                </div>
                <div class="avatar-sm flex-shrink-0">
                  <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                    <i class="mdi mdi-warehouse"></i>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-xl-3 col-md-6">
          <router-link to="/transfers" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Surat Jalan Pending</p>
                    <h4 class="fs-20 fw-bold mb-1 text-warning">{{ kpis.pending_transfers || 0 }} Dokumen</h4>
                    <small class="text-muted fs-11">Menunggu persetujuan kirim</small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-warning-subtle text-warning rounded-circle fs-20 p-3">
                      <i class="mdi mdi-clock-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>

        <div class="col-xl-3 col-md-6">
          <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
              <div class="d-flex align-items-center justify-content-between">
                <div>
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Sedang In Transit</p>
                  <h4 class="fs-20 fw-bold mb-1 text-info">{{ kpis.in_transit_transfers || 0 }} Pengiriman</h4>
                  <small class="text-muted fs-11">Dalam perjalanan ke cabang</small>
                </div>
                <div class="avatar-sm flex-shrink-0">
                  <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                    <i class="mdi mdi-truck-fast-outline"></i>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-xl-3 col-md-6">
          <router-link to="/alerts/low-stock" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Alert Stok Cabang/Pusat</p>
                    <h4 :class="['fs-20 fw-bold mb-1', liveAlertCount > 0 ? 'text-danger' : 'text-success']">
                      {{ liveAlertCount }} Item
                    </h4>
                    <small class="text-muted fs-11">Klik untuk kirim restock</small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-danger-subtle text-danger rounded-circle fs-20 p-3">
                      <i class="mdi mdi-alert-octagon-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-lg-7">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-file-document-multiple-outline text-primary me-1"></i> Aktivitas Surat Jalan Terbaru
              </h6>
              <router-link to="/transfers" class="text-primary fs-12 text-decoration-none">Kelola Mutasi</router-link>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 fs-13">
                  <thead class="table-light fs-11 text-uppercase text-muted">
                    <tr>
                      <th>No. Surat Jalan</th>
                      <th>Tujuan</th>
                      <th class="text-center">Item</th>
                      <th class="text-center">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-if="recentTransfers.length === 0">
                      <td colspan="4" class="text-center py-4 text-muted">Belum ada aktivitas mutasi barang.</td>
                    </tr>
                    <tr v-for="t in recentTransfers" :key="t.id">
                      <td class="font-monospace fw-bold text-primary">{{ t.transfer_number }}</td>
                      <td>{{ t.to_branch?.name }}</td>
                      <td class="text-center">{{ t.items_count }} varian</td>
                      <td class="text-center">
                        <span :class="['badge text-uppercase', transferStatusBadge(t.status)]">{{ t.status }}</span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <div class="col-lg-5">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-chart-donut text-success me-1"></i> Kesehatan Stok Gudang Pusat
              </h6>
            </div>
            <div class="card-body p-3">
              <ApexChart
                type="donut"
                height="245"
                :series="warehouseHealthSeries"
                :options="warehouseHealthOptions"
              />
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ================================================================== -->
    <!-- 3. DASHBOARD KASIR CABANG (BRANCH CASHIER)                         -->
    <!-- ================================================================== -->
    <template v-else>
      <div class="row g-3 mb-3">
        <div class="col-xl-3 col-md-6">
          <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
            <div class="card-body">
              <div class="d-flex align-items-center justify-content-between">
                <div>
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Omzet Saya Hari Ini</p>
                  <h4 class="fs-20 fw-bold mb-1 text-success">{{ formatCurrency(kpis.my_today_revenue) }}</h4>
                  <small class="text-muted fs-11">{{ kpis.my_today_transactions || 0 }} transaksi oleh Anda</small>
                </div>
                <div class="avatar-sm flex-shrink-0">
                  <span class="avatar-title bg-success-subtle text-success rounded-circle fs-20 p-3">
                    <i class="mdi mdi-account-cash-outline"></i>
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
                  <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Omzet Cabang Hari Ini</p>
                  <h4 class="fs-20 fw-bold mb-1 text-primary">{{ formatCurrency(kpis.branch_today_revenue) }}</h4>
                  <small class="text-muted fs-11">{{ kpis.branch_today_transactions || 0 }} total nota cabang</small>
                </div>
                <div class="avatar-sm flex-shrink-0">
                  <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20 p-3">
                    <i class="mdi mdi-store-outline"></i>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-xl-3 col-md-6">
          <router-link to="/transfers" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Kiriman Masuk Cabang</p>
                    <h4 class="fs-20 fw-bold mb-1 text-info">{{ kpis.incoming_transfers || 0 }} Surat Jalan</h4>
                    <small class="text-muted fs-11">Menunggu konfirmasi terima</small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-info-subtle text-info rounded-circle fs-20 p-3">
                      <i class="mdi mdi-truck-check-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>

        <div class="col-xl-3 col-md-6">
          <router-link to="/alerts/low-stock" class="text-decoration-none">
            <div class="card card-animate border-0 shadow-sm rounded-3 h-100">
              <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                  <div>
                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Stok Cabang Menipis</p>
                    <h4 :class="['fs-20 fw-bold mb-1', liveAlertCount > 0 ? 'text-danger' : 'text-success']">
                      {{ liveAlertCount }} Item
                    </h4>
                    <small class="text-muted fs-11">Klik untuk ajukan restock</small>
                  </div>
                  <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-danger-subtle text-danger rounded-circle fs-20 p-3">
                      <i class="mdi mdi-alert-octagon-outline"></i>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </router-link>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-lg-7">
          <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-bottom py-2 px-3">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-chart-bar text-primary me-1"></i> Tren Penjualan Cabang (7 Hari Terakhir)
              </h6>
            </div>
            <div class="card-body p-3">
              <ApexChart
                type="bar"
                height="260"
                :series="cashierTrendSeries"
                :options="cashierTrendOptions"
              />
            </div>
          </div>
        </div>

        <div class="col-lg-5 d-flex flex-column gap-3">
          <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-receipt-text-outline text-success me-1"></i> Nota Terakhir Cabang
              </h6>
              <router-link to="/sales" class="text-primary fs-12 text-decoration-none">Riwayat</router-link>
            </div>
            <div class="card-body p-0">
              <table class="table table-sm align-middle mb-0 fs-12">
                <tbody>
                  <tr v-if="recentSales.length === 0">
                    <td class="text-center py-3 text-muted">Belum ada transaksi hari ini.</td>
                  </tr>
                  <tr v-for="s in recentSales" :key="s.id">
                    <td class="ps-3 py-2 font-monospace fw-bold text-primary">{{ s.invoice_number }}</td>
                    <td>{{ s.customer_name }}</td>
                    <td class="pe-3 text-end fw-bold text-success">{{ formatCurrency(s.final_amount) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="card border-0 shadow-sm rounded-3 flex-grow-1">
            <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
              <h6 class="mb-0 fw-bold text-dark fs-14">
                <i class="mdi mdi-alert-circle-outline text-warning me-1"></i> Barang Perlu Restock
              </h6>
              <router-link to="/alerts/low-stock" class="text-primary fs-12 text-decoration-none">Semua</router-link>
            </div>
            <div class="card-body p-0">
              <table class="table table-sm align-middle mb-0 fs-12">
                <tbody>
                  <tr v-if="branchLowStocks.length === 0">
                    <td class="text-center py-3 text-success">Semua stok cabang aman!</td>
                  </tr>
                  <tr v-for="item in branchLowStocks" :key="item.id">
                    <td class="ps-3 py-2">
                      <div class="fw-semibold text-dark">{{ item.variant?.product?.name }}</div>
                      <small class="text-muted">{{ item.variant?.variant_name }}</small>
                    </td>
                    <td class="pe-3 text-end">
                      <span class="badge bg-danger text-white">Sisa {{ Number(item.quantity) }} pcs</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ================================================================== -->
    <!-- COLLAPSIBLE RBAC PLAYGROUND (MODE BELAJAR FASE 2)                  -->
    <!-- ================================================================== -->
    <div v-if="showRbacPlayground" class="row">
      <div class="col-12">
        <div class="card shadow-sm border-0 rounded-3 mb-4">
          <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
            <div>
              <h5 class="fw-bold mb-0 text-dark">
                <i class="mdi mdi-shield-check text-success me-2 fs-18"></i>
                Verifikasi Hak Akses (RBAC Playground)
              </h5>
              <small class="text-muted">Uji proteksi endpoint API backend secara langsung sesuai role login Anda.</small>
            </div>
            <span class="badge bg-primary text-white fs-12">Peran: {{ authStore.user?.role }}</span>
          </div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-md-4">
                <div class="card border border-primary-subtle h-100 p-3 bg-light-subtle rounded-3">
                  <h6 class="fw-bold text-primary mb-1">Endpoint Khusus Owner</h6>
                  <small class="text-muted d-block mb-3">GET /api/rbac-test/owner-only</small>
                  <button
                    class="btn btn-primary btn-sm w-100 py-2 fw-semibold"
                    @click="testEndpoint('/rbac-test/owner-only', 'Owner Endpoint')"
                    :disabled="isTesting"
                  >
                    Uji Akses Owner
                  </button>
                </div>
              </div>
              <div class="col-md-4">
                <div class="card border border-info-subtle h-100 p-3 bg-light-subtle rounded-3">
                  <h6 class="fw-bold text-info mb-1">Endpoint Khusus Gudang</h6>
                  <small class="text-muted d-block mb-3">GET /api/rbac-test/warehouse-only</small>
                  <button
                    class="btn btn-info text-white btn-sm w-100 py-2 fw-semibold"
                    @click="testEndpoint('/rbac-test/warehouse-only', 'Warehouse Endpoint')"
                    :disabled="isTesting"
                  >
                    Uji Akses Gudang
                  </button>
                </div>
              </div>
              <div class="col-md-4">
                <div class="card border border-success-subtle h-100 p-3 bg-light-subtle rounded-3">
                  <h6 class="fw-bold text-success mb-1">Endpoint Khusus Kasir</h6>
                  <small class="text-muted d-block mb-3">GET /api/rbac-test/cashier-only</small>
                  <button
                    class="btn btn-success btn-sm w-100 py-2 fw-semibold"
                    @click="testEndpoint('/rbac-test/cashier-only', 'Cashier Endpoint')"
                    :disabled="isTesting"
                  >
                    Uji Akses Kasir
                  </button>
                </div>
              </div>
            </div>

            <div v-if="testResult" class="mt-4">
              <div :class="['alert', testResult.isSuccess ? 'alert-success' : 'alert-danger', 'border-0', 'shadow-sm']">
                <div class="d-flex align-items-center mb-2">
                  <i :class="[testResult.isSuccess ? 'mdi mdi-check-circle' : 'mdi mdi-close-circle', 'fs-20 me-2']"></i>
                  <strong>Status: {{ testResult.status }} ({{ testResult.endpoint }})</strong>
                </div>
                <pre class="bg-dark text-white p-3 rounded-2 fs-12 mb-0 overflow-auto"><code>{{ testResult.data }}</code></pre>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

  </AdminLayout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api/axios';
import ApexChart from '../../components/charts/ApexChart.vue';
import AdminLayout from '../../layouts/AdminLayout.vue';
import { useAlertStore } from '../../stores/alert';
import { useAuthStore } from '../../stores/auth';

const authStore = useAuthStore();
const alertStore = useAlertStore();

const loading = ref(false);
const loadedOnce = ref(false);

const kpis = ref({});
const salesTrend7d = ref([]);
const topBranches = ref([]);
const topProducts = ref([]);
const recentSales = ref([]);
const recentTransfers = ref([]);
const stockHealth = ref({ safe: 0, critical: 0, out_of_stock: 0 });
const branchLowStocks = ref([]);

const showRbacPlayground = ref(false);
const isTesting = ref(false);
const testResult = ref(null);

const liveAlertCount = computed(() => {
  if (alertStore.lastUpdated) return alertStore.totalAlerts;
  return kpis.value.low_stock_alerts ?? kpis.value.branch_low_stock_alerts ?? 0;
});

const hasBranchSales = computed(() =>
  topBranches.value.some((b) => Number(b.total_revenue) > 0)
);

const ownerTrendSeries = computed(() => [
  {
    name: 'Omzet Penjualan',
    data: salesTrend7d.value.map((d) => Number(d.revenue || 0)),
  },
  {
    name: 'Laba Kotor',
    data: salesTrend7d.value.map((d) => Number(d.gross_profit || 0)),
  },
]);

const ownerTrendOptions = computed(() => ({
  colors: ['#405189', '#0ab39c'],
  dataLabels: { enabled: false },
  stroke: { curve: 'smooth', width: 2.5 },
  fill: {
    type: 'gradient',
    gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.05 },
  },
  xaxis: {
    categories: salesTrend7d.value.map((d) => d.label),
  },
  yaxis: {
    labels: {
      formatter: (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID'),
    },
  },
  tooltip: {
    y: {
      formatter: (val) => formatCurrency(val),
    },
  },
  legend: { position: 'top' },
}));

const ownerBranchSeries = computed(() =>
  topBranches.value.map((b) => Number(b.total_revenue || 0))
);

const ownerBranchOptions = computed(() => ({
  labels: topBranches.value.map((b) => b.name),
  colors: ['#405189', '#0ab39c', '#f7b84b', '#f06548'],
  legend: { position: 'bottom' },
  tooltip: {
    y: {
      formatter: (val) => formatCurrency(val),
    },
  },
}));

const warehouseHealthSeries = computed(() => [
  Number(stockHealth.value.safe || 0),
  Number(stockHealth.value.critical || 0),
  Number(stockHealth.value.out_of_stock || 0),
]);

const warehouseHealthOptions = {
  labels: ['Stok Aman', 'Menipis', 'Habis'],
  colors: ['#0ab39c', '#f7b84b', '#f06548'],
  legend: { position: 'bottom' },
};

const cashierTrendSeries = computed(() => [
  {
    name: 'Omzet Harian Cabang',
    data: salesTrend7d.value.map((d) => Number(d.revenue || 0)),
  },
]);

const cashierTrendOptions = computed(() => ({
  colors: ['#0ab39c'],
  plotOptions: {
    bar: { borderRadius: 4, columnWidth: '48%' },
  },
  dataLabels: { enabled: false },
  xaxis: {
    categories: salesTrend7d.value.map((d) => d.label),
  },
  yaxis: {
    labels: {
      formatter: (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID'),
    },
  },
  tooltip: {
    y: {
      formatter: (val) => formatCurrency(val),
    },
  },
}));

async function fetchDashboard() {
  loading.value = true;
  try {
    const res = await api.get('/dashboard');
    const data = res.data || {};
    kpis.value = data.kpis || {};
    salesTrend7d.value = data.sales_trend_7d || [];
    topBranches.value = data.top_branches || [];
    topProducts.value = data.top_products || [];
    recentSales.value = data.recent_sales || [];
    recentTransfers.value = data.recent_transfers || [];
    stockHealth.value = data.stock_health || { safe: 0, critical: 0, out_of_stock: 0 };
    branchLowStocks.value = data.branch_low_stocks || [];
    loadedOnce.value = true;
  } catch (err) {
    console.error('Gagal memuat dashboard live:', err);
  } finally {
    loading.value = false;
  }
}

async function testEndpoint(endpoint, label) {
  isTesting.value = true;
  testResult.value = null;
  try {
    const res = await api.get(endpoint);
    testResult.value = {
      isSuccess: true,
      status: '200 OK - Diizinkan',
      endpoint: label,
      data: JSON.stringify(res.data, null, 2),
    };
  } catch (err) {
    testResult.value = {
      isSuccess: false,
      status: `${err.response?.status || 500} - Ditolak (Forbidden)`,
      endpoint: label,
      data: JSON.stringify(err.response?.data || { message: err.message }, null, 2),
    };
  } finally {
    isTesting.value = false;
  }
}

function transferStatusBadge(status) {
  switch (status) {
    case 'pending':
      return 'bg-warning-subtle text-warning';
    case 'in_transit':
      return 'bg-info-subtle text-info';
    case 'received':
      return 'bg-success-subtle text-success';
    default:
      return 'bg-danger-subtle text-danger';
  }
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
    hour: '2-digit',
    minute: '2-digit',
  });
}

onMounted(() => {
  fetchDashboard();
});
</script>
