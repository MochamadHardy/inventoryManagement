<template>
  <header id="page-topbar">
    <div class="layout-width">
      <div class="navbar-header">
        <div class="d-flex align-items-center">
          <!-- Logo Brand Box (Responsive) -->
          <div class="navbar-brand-box horizontal-logo me-2">
            <router-link to="/dashboard" class="logo logo-dark">
              <span class="logo-sm">
                <i class="mdi mdi-store text-primary fs-22"></i>
              </span>
              <span class="logo-lg text-primary fw-bold fs-18">
                <i class="mdi mdi-store me-1"></i> Multi-POS
              </span>
            </router-link>
          </div>

          <!-- Hamburger Button to collapse/expand Sidebar -->
          <button
            type="button"
            class="btn btn-sm px-3 fs-18 header-item vertical-menu-btn topnav-hamburger"
            @click="$emit('toggle-sidebar')"
            title="Sembunyikan/Tampilkan Menu"
          >
            <i class="mdi mdi-menu"></i>
          </button>

          <!-- Current Active Branch Indicator -->
          <div class="ms-3 d-none d-sm-flex align-items-center">
            <span class="badge bg-light text-dark border fs-12 px-3 py-2 d-flex align-items-center gap-1 shadow-sm">
              <i class="mdi mdi-map-marker text-danger fs-14"></i>
              <span class="fw-semibold">Lokasi:</span>
              <span class="text-primary fw-bold">
                {{ authStore.user?.branch ? authStore.user.branch.name + ' (' + authStore.user.branch.code + ')' : 'Pusat (Akses Global)' }}
              </span>
            </span>
          </div>
        </div>

        <!-- Right Side Header Icons -->
        <div class="d-flex align-items-center">

          <!-- Shortcut Button ke POS Kasir (Khusus Kasir & Owner) -->
          <router-link
            v-if="authStore.isSuperAdmin || authStore.isBranchCashier"
            to="/pos"
            class="btn btn-sm btn-success me-2 d-none d-md-inline-flex align-items-center gap-1 shadow-sm fw-semibold"
          >
            <i class="mdi mdi-calculator fs-15"></i>
            <span>Buka POS Kasir</span>
          </router-link>

          <!-- Safety Stock Alert Bell Dropdown (Invoika Style) -->
          <div class="dropdown topbar-head-dropdown ms-1 header-item" ref="notifDropdownRef">
            <button
              type="button"
              class="btn btn-icon btn-topbar btn-ghost-secondary rounded-circle position-relative"
              @click="toggleNotifDropdown"
              :aria-expanded="isNotifOpen"
              title="Peringatan Stok Menipis"
            >
              <i :class="['mdi', alertStore.totalAlerts > 0 ? 'mdi-bell-ring-outline text-danger' : 'mdi-bell-outline', 'fs-22']"></i>
              <span
                v-if="alertStore.totalAlerts > 0"
                class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger fs-10"
              >
                {{ alertStore.totalAlerts > 99 ? '99+' : alertStore.totalAlerts }}
                <span class="visually-hidden">Stok menipis</span>
              </span>
            </button>

            <div
              class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0 shadow-lg border-0"
              :class="{ show: isNotifOpen }"
              style="min-width: 340px;"
            >
              <div class="dropdown-head rounded-top">
                <div class="p-3 bg-primary">
                  <div class="row align-items-center">
                    <div class="col">
                      <h6 class="m-0 fs-15 fw-semibold text-white">Safety Stock Alert</h6>
                      <small class="text-white-50 fs-11">Stok &le; batas aman minimum</small>
                    </div>
                    <div class="col-auto">
                      <span class="badge bg-light text-primary fs-12 fw-bold">
                        {{ alertStore.totalAlerts }} Item
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              <div style="max-height: 300px; overflow-y: auto;">
                <div v-if="alertStore.loading && alertStore.previewAlerts.length === 0" class="text-center py-4 text-muted fs-13">
                  <div class="spinner-border spinner-border-sm text-primary me-1"></div> Memuat notifikasi...
                </div>

                <div v-else-if="alertStore.previewAlerts.length === 0" class="text-center py-4 px-3">
                  <i class="mdi mdi-check-decagram text-success fs-32 d-block mb-1"></i>
                  <h6 class="fs-14 fw-semibold text-dark mb-1">Semua Stok Aman</h6>
                  <p class="text-muted fs-12 mb-0">Tidak ada barang di bawah batas minimum saat ini.</p>
                </div>

                <div v-else>
                  <router-link
                    v-for="item in alertStore.previewAlerts"
                    :key="item.id"
                    to="/alerts/low-stock"
                    class="dropdown-item notify-item py-2 px-3 border-bottom"
                    @click="isNotifOpen = false"
                  >
                    <div class="d-flex align-items-start gap-2">
                      <div class="avatar-xs flex-shrink-0 mt-1">
                        <span
                          :class="[
                            'avatar-title rounded-circle fs-15 p-2',
                            item.severity === 'out_of_stock' ? 'bg-danger text-white' : 'bg-warning-subtle text-warning'
                          ]"
                        >
                          <i :class="item.severity === 'out_of_stock' ? 'mdi mdi-close-octagon-outline' : 'mdi mdi-alert-outline'"></i>
                        </span>
                      </div>
                      <div class="flex-grow-1 overflow-hidden">
                        <h6 class="mt-0 mb-0 fs-13 fw-semibold text-dark text-truncate">
                          {{ item.variant?.product?.name }}
                        </h6>
                        <small class="text-muted d-block text-truncate fs-11">
                          {{ item.variant?.variant_name }} • {{ item.branch?.name }}
                        </small>
                        <div class="d-flex align-items-center justify-content-between mt-1 fs-11">
                          <span :class="['fw-bold', item.severity === 'out_of_stock' ? 'text-danger' : 'text-warning']">
                            Sisa: {{ formatNumber(item.quantity) }} (Min: {{ item.min_stock_alert }})
                          </span>
                          <span v-if="item.incoming_transit_qty > 0" class="badge bg-info-subtle text-info fs-10">
                            OTW +{{ formatNumber(item.incoming_transit_qty) }}
                          </span>
                        </div>
                      </div>
                    </div>
                  </router-link>
                </div>
              </div>

              <div class="p-2 border-top bg-light rounded-bottom text-center">
                <router-link
                  to="/alerts/low-stock"
                  class="btn btn-soft-primary btn-sm w-100 fw-semibold"
                  @click="isNotifOpen = false"
                >
                  Lihat Semua Peringatan <i class="mdi mdi-arrow-right ms-1"></i>
                </router-link>
              </div>
            </div>
          </div>

          <!-- User Profile Dropdown -->
          <div class="dropdown ms-sm-3 header-item" ref="userDropdownRef">
            <button
              type="button"
              class="btn shadow-none"
              id="page-header-user-dropdown"
              @click="toggleUserDropdown"
              :aria-expanded="isUserMenuOpen"
            >
              <span class="d-flex align-items-center">
                <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-16 p-2 me-2">
                  <i class="mdi mdi-account"></i>
                </span>
                <span class="text-start d-none d-xl-inline-block">
                  <span class="d-block fw-semibold user-name-text fs-14 lh-1">{{ authStore.user?.name }}</span>
                  <small class="text-muted fs-11">{{ authStore.roleLabel }}</small>
                </span>
                <i class="mdi mdi-chevron-down fs-14 ms-2 text-muted"></i>
              </span>
            </button>
            <div
              class="dropdown-menu dropdown-menu-end shadow-sm"
              :class="{ show: isUserMenuOpen }"
            >
              <h6 class="dropdown-header">Halo, {{ authStore.user?.name }}</h6>
              <div class="dropdown-divider"></div>
              <router-link to="/dashboard" class="dropdown-item" @click="isUserMenuOpen = false">
                <i class="mdi mdi-view-dashboard-outline fs-16 align-middle me-2 text-primary"></i>
                <span>Dashboard</span>
              </router-link>
              <router-link to="/alerts/low-stock" class="dropdown-item" @click="isUserMenuOpen = false">
                <i class="mdi mdi-alert-octagon-outline fs-16 align-middle me-2 text-warning"></i>
                <span>Alert Stok Menipis</span>
                <span v-if="alertStore.totalAlerts > 0" class="badge bg-danger ms-2 fs-10">
                  {{ alertStore.totalAlerts }}
                </span>
              </router-link>
              <div class="dropdown-divider"></div>
              <button class="dropdown-item text-danger" @click="handleLogout">
                <i class="mdi mdi-logout fs-16 align-middle me-2"></i>
                <span>Keluar (Logout)</span>
              </button>
            </div>
          </div>

        </div>
      </div>
    </div>
  </header>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAlertStore } from '../../stores/alert';
import { useAuthStore } from '../../stores/auth';

defineEmits(['toggle-sidebar']);

const router = useRouter();
const authStore = useAuthStore();
const alertStore = useAlertStore();

const isNotifOpen = ref(false);
const isUserMenuOpen = ref(false);
const notifDropdownRef = ref(null);
const userDropdownRef = ref(null);

function toggleNotifDropdown() {
  isNotifOpen.value = !isNotifOpen.value;
  if (isNotifOpen.value) {
    isUserMenuOpen.value = false;
    alertStore.fetchSummaryPreview();
  }
}

function toggleUserDropdown() {
  isUserMenuOpen.value = !isUserMenuOpen.value;
  if (isUserMenuOpen.value) {
    isNotifOpen.value = false;
  }
}

function handleClickOutside(event) {
  if (notifDropdownRef.value && !notifDropdownRef.value.contains(event.target)) {
    isNotifOpen.value = false;
  }
  if (userDropdownRef.value && !userDropdownRef.value.contains(event.target)) {
    isUserMenuOpen.value = false;
  }
}

function formatNumber(num) {
  return Number(num || 0).toLocaleString('id-ID');
}

async function handleLogout() {
  isUserMenuOpen.value = false;
  alertStore.reset();
  await authStore.logout();
  router.push('/login');
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleClickOutside);
});
</script>

<style scoped>
.user-name-text {
  max-width: 140px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.dropdown-menu.show {
  right: 0;
  left: auto;
  top: 100%;
  margin-top: 0.35rem;
}
</style>
