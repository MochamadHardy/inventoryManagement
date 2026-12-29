<template>
  <div class="app-menu navbar-menu">
    <!-- Brand Logo -->
    <div class="navbar-brand-box">
      <router-link to="/dashboard" class="logo logo-dark" title="Multi-Branch Inventory & POS">
        <span class="logo-sm">
          <i class="mdi mdi-store text-primary fs-24"></i>
        </span>
        <span class="logo-lg">
          <i class="mdi mdi-store text-primary fs-24 me-2"></i>
          <span class="fw-bold fs-18 text-primary letter-spacing-1">INVENTORY POS</span>
        </span>
      </router-link>
    </div>

    <!-- Navigation Menu Items -->
    <div id="scrollbar" class="sidebar-scroll">
      <div class="container-fluid">
        <ul class="navbar-nav py-2" id="navbar-nav">

          <!-- SECTION: UTAMA -->
          <li class="menu-title"><span class="text-uppercase fs-11 fw-bold text-muted">Menu Utama</span></li>
          <li class="nav-item">
            <router-link to="/dashboard" class="nav-link menu-link" active-class="active" title="Dashboard">
              <i class="mdi mdi-view-dashboard-outline menu-icon"></i>
              <span class="menu-text">Dashboard</span>
            </router-link>
          </li>

          <!-- SECTION: POINT OF SALE (KASIR CEPAT) -->
          <li v-if="authStore.isSuperAdmin || authStore.isBranchCashier" class="menu-title mt-2">
            <span class="text-uppercase fs-11 fw-bold text-muted">Point of Sale</span>
          </li>
          <li v-if="authStore.isSuperAdmin || authStore.isBranchCashier" class="nav-item">
            <router-link to="/pos" class="nav-link menu-link text-success fw-semibold" active-class="active" title="Kasir Cepat (POS)">
              <i class="mdi mdi-calculator menu-icon text-success"></i>
              <span class="menu-text">Kasir Cepat (POS)</span>
            </router-link>
          </li>
          <li v-if="authStore.isSuperAdmin || authStore.isBranchCashier" class="nav-item">
            <router-link to="/sales" class="nav-link menu-link" active-class="active" title="Riwayat Penjualan">
              <i class="mdi mdi-receipt-text-outline menu-icon"></i>
              <span class="menu-text">Riwayat Penjualan</span>
            </router-link>
          </li>

          <!-- SECTION: INVENTARIS & LOGISTIK -->
          <li class="menu-title mt-2">
            <span class="text-uppercase fs-11 fw-bold text-muted">Inventaris &amp; Stok</span>
          </li>
          <li class="nav-item">
            <router-link to="/inventory" class="nav-link menu-link" active-class="active" title="Stok Cabang">
              <i class="mdi mdi-warehouse menu-icon"></i>
              <span class="menu-text">Stok Cabang</span>
            </router-link>
          </li>
          <li class="nav-item">
            <router-link to="/transfers" class="nav-link menu-link" active-class="active" title="Mutasi & Surat Jalan">
              <i class="mdi mdi-truck-fast-outline menu-icon"></i>
              <span class="menu-text">Mutasi &amp; Surat Jalan</span>
            </router-link>
          </li>
          <li class="nav-item">
            <router-link
              to="/alerts/low-stock"
              class="nav-link menu-link position-relative"
              active-class="active"
              :title="`Alert Stok Menipis${alertStore.totalAlerts > 0 ? ' (' + alertStore.totalAlerts + ')' : ''}`"
            >
              <i class="mdi mdi-alert-octagon-outline menu-icon text-warning"></i>
              <span class="menu-text">Alert Stok Menipis</span>
              <span
                v-if="alertStore.totalAlerts > 0"
                class="badge rounded-pill bg-danger ms-auto fs-10 alert-pill"
              >
                {{ alertStore.totalAlerts > 99 ? '99+' : alertStore.totalAlerts }}
              </span>
              <span
                v-if="alertStore.totalAlerts > 0"
                class="alert-dot"
                aria-hidden="true"
              ></span>
            </router-link>
          </li>
          <li v-if="authStore.isSuperAdmin || authStore.isCentralWarehouse" class="nav-item">
            <router-link to="/stock-movements" class="nav-link menu-link" active-class="active" title="Kartu Stok (Audit)">
              <i class="mdi mdi-file-document-outline menu-icon"></i>
              <span class="menu-text">Kartu Stok (Audit)</span>
            </router-link>
          </li>

          <!-- SECTION: MASTER DATA (OWNER & GUDANG) -->
          <li v-if="authStore.isSuperAdmin || authStore.isCentralWarehouse" class="menu-title mt-2">
            <span class="text-uppercase fs-11 fw-bold text-muted">Master Data</span>
          </li>
          <li v-if="authStore.isSuperAdmin" class="nav-item">
            <router-link to="/branches" class="nav-link menu-link" active-class="active" title="Data Cabang">
              <i class="mdi mdi-store-cog-outline menu-icon"></i>
              <span class="menu-text">Data Cabang</span>
            </router-link>
          </li>
          <li v-if="authStore.isSuperAdmin" class="nav-item">
            <router-link to="/categories-units" class="nav-link menu-link" active-class="active" title="Kategori & Satuan">
              <i class="mdi mdi-tag-multiple-outline menu-icon"></i>
              <span class="menu-text">Kategori &amp; Satuan</span>
            </router-link>
          </li>
          <li v-if="authStore.isSuperAdmin || authStore.isCentralWarehouse" class="nav-item">
            <router-link to="/products" class="nav-link menu-link" active-class="active" title="Produk & Varian">
              <i class="mdi mdi-package-variant-closed menu-icon"></i>
              <span class="menu-text">Produk &amp; Varian</span>
            </router-link>
          </li>

          <!-- SECTION: LAPORAN & KEUANGAN (KHUSUS OWNER) -->
          <li v-if="authStore.isSuperAdmin" class="menu-title mt-2">
            <span class="text-uppercase fs-11 fw-bold text-muted">Laporan &amp; Profit</span>
          </li>
          <li v-if="authStore.isSuperAdmin" class="nav-item">
            <router-link to="/reports/sales" class="nav-link menu-link" active-class="active" title="Laporan Omzet">
              <i class="mdi mdi-chart-line menu-icon"></i>
              <span class="menu-text">Laporan Omzet</span>
            </router-link>
          </li>
          <li v-if="authStore.isSuperAdmin" class="nav-item">
            <router-link to="/reports/profit-loss" class="nav-link menu-link" active-class="active" title="Laba Kotor & HPP">
              <i class="mdi mdi-cash-multiple menu-icon"></i>
              <span class="menu-text">Laba Kotor &amp; HPP</span>
            </router-link>
          </li>

          <!-- SECTION: MANAJEMEN SISTEM -->
          <li v-if="authStore.isSuperAdmin" class="menu-title mt-2">
            <span class="text-uppercase fs-11 fw-bold text-muted">Sistem</span>
          </li>
          <li v-if="authStore.isSuperAdmin" class="nav-item">
            <router-link to="/users" class="nav-link menu-link" active-class="active" title="Karyawan & Role">
              <i class="mdi mdi-account-group-outline menu-icon"></i>
              <span class="menu-text">Karyawan &amp; Role</span>
            </router-link>
          </li>

        </ul>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useAlertStore } from '../../stores/alert';
import { useAuthStore } from '../../stores/auth';

const authStore = useAuthStore();
const alertStore = useAlertStore();
</script>

<style scoped>
.app-menu.navbar-menu {
  display: flex;
  flex-direction: column;
  padding-bottom: 0 !important;
}

.navbar-brand-box {
  height: 70px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.logo {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
}

.logo .logo-lg {
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.logo .logo-sm {
  display: none;
}

.sidebar-scroll {
  flex: 1 1 auto;
  overflow-y: auto;
  overflow-x: hidden;
}

.navbar-nav .nav-link {
  display: flex;
  align-items: center;
  padding: 0.65rem 1.15rem;
  font-size: 0.9rem;
  color: #555b6d;
  transition: all 0.2s ease;
  border-radius: 0.35rem;
  margin: 0.15rem 0.75rem;
  white-space: nowrap;
}

.navbar-nav .nav-link .menu-icon {
  font-size: 1.15rem;
  margin-right: 0.65rem;
  line-height: 1;
  flex-shrink: 0;
}

.navbar-nav .nav-link:hover,
.navbar-nav .nav-link.active {
  color: #405189;
  background-color: rgba(64, 81, 137, 0.08);
  font-weight: 600;
}

.menu-title {
  padding: 0.75rem 1.25rem 0.25rem;
  letter-spacing: 0.05em;
}

.alert-dot {
  display: none;
}
</style>

<style>
/* Override Invoika CSS ketika Sidebar Desktop ditutup (mode icon-only 70px) */
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu.navbar-menu {
  position: fixed !important;
  top: 0;
  bottom: 0;
  width: 70px !important;
  padding-top: 0 !important;
  overflow: visible;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-brand-box {
  position: relative !important;
  width: 70px !important;
  padding: 0 !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .logo .logo-lg {
  display: none !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .logo .logo-sm {
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .menu-title {
  height: 1px;
  background-color: #e9ebec;
  margin: 0.5rem 0.9rem !important;
  padding: 0 !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .menu-title span {
  display: none !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link,
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-item:hover > a.menu-link {
  width: auto !important;
  justify-content: center !important;
  padding: 0.65rem 0 !important;
  margin: 0.2rem 0.65rem !important;
  background-color: transparent;
  color: #555b6d;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link:hover,
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link.active,
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-item:hover > a.menu-link {
  color: #405189 !important;
  background-color: rgba(64, 81, 137, 0.1) !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link .menu-icon {
  margin-right: 0 !important;
  font-size: 1.35rem !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link .menu-text,
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-item:hover > a.menu-link .menu-text,
[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link .alert-pill {
  display: none !important;
}

[data-layout='vertical'][data-sidebar-size='sm'] .app-menu .navbar-nav .nav-link .alert-dot {
  display: block;
  position: absolute;
  top: 7px;
  right: 11px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background-color: #f06548;
  border: 1.5px solid #fff;
}
</style>
