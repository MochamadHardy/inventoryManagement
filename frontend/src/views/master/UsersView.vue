<template>
  <AdminLayout>
    <!-- Header -->
    <div class="row mb-3">
      <div class="col-12">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <h4 class="fs-18 mb-1 fw-bold text-dark">Manajemen Karyawan &amp; Role</h4>
            <p class="text-muted mb-0 fs-13">
              Kelola akun pengguna (Owner, Kepala Gudang Pusat, dan Kasir Cabang) beserta penempatan cabangnya.
            </p>
          </div>
          <button type="button" class="btn btn-primary d-flex align-items-center gap-1 shadow-sm" @click="openModal()">
            <i class="mdi mdi-account-plus-outline fs-16"></i>
            <span>Tambah Karyawan Baru</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Alert Banner -->
    <div v-if="alertMessage" :class="['alert', alertType === 'success' ? 'alert-success' : 'alert-danger', 'alert-dismissible', 'fade', 'show']" role="alert">
      <i :class="[alertType === 'success' ? 'mdi mdi-check-circle' : 'mdi mdi-alert-circle', 'me-2 fs-16']"></i>
      {{ alertMessage }}
      <button type="button" class="btn-close" @click="alertMessage = ''"></button>
    </div>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 rounded-3 mb-3">
      <div class="card-body p-3">
        <div class="row g-2 align-items-center">
          <div class="col-md-5">
            <div class="input-group">
              <span class="input-group-text bg-light border-end-0">
                <i class="mdi mdi-magnify text-muted fs-16"></i>
              </span>
              <input
                type="text"
                class="form-control border-start-0 ps-0"
                v-model="filters.search"
                @input="handleSearch"
                placeholder="Cari nama, email, atau nomor telepon..."
              />
            </div>
          </div>
          <div class="col-md-3">
            <select class="form-select" v-model="filters.role" @change="fetchUsers">
              <option value="">Semua Role</option>
              <option value="super_admin">Super Admin (Owner)</option>
              <option value="central_warehouse">Gudang Pusat</option>
              <option value="branch_cashier">Kasir Cabang</option>
            </select>
          </div>
          <div class="col-md-3">
            <select class="form-select" v-model="filters.branch_id" @change="fetchUsers">
              <option value="">Semua Penempatan</option>
              <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div class="col-md-1 text-end text-muted fs-13">
            <strong>{{ users.length }}</strong> akun
          </div>
        </div>
      </div>
    </div>

    <!-- Users Table -->
    <div class="card shadow-sm border-0 rounded-3">
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light fs-12 text-uppercase text-muted">
              <tr>
                <th style="width: 50px;" class="text-center">#</th>
                <th>Nama &amp; Email</th>
                <th>Role Hak Akses</th>
                <th>Cabang Penempatan</th>
                <th>No. Telepon</th>
                <th class="text-center">Status</th>
                <th style="width: 120px;" class="text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="fs-13">
              <tr v-if="loading">
                <td colspan="7" class="text-center py-4 text-muted">
                  <div class="spinner-border spinner-border-sm text-primary me-2"></div> Memuat daftar karyawan...
                </td>
              </tr>
              <tr v-else-if="users.length === 0">
                <td colspan="7" class="text-center py-4 text-muted">Tidak ada karyawan yang sesuai filter.</td>
              </tr>
              <tr v-for="(u, idx) in users" :key="u.id">
                <td class="text-center fw-semibold text-muted">{{ idx + 1 }}</td>
                <td>
                  <div class="fw-bold text-dark">
                    {{ u.name }}
                    <span v-if="Number(u.id) === Number(authStore.user?.id)" class="badge bg-primary-subtle text-primary fs-10 ms-1">
                      Anda
                    </span>
                  </div>
                  <small class="text-muted">{{ u.email }}</small>
                </td>
                <td>
                  <span :class="['badge px-2 py-1', roleBadgeClass(u.role)]">
                    {{ roleText(u.role) }}
                  </span>
                </td>
                <td>
                  <div v-if="u.branch">
                    <span class="fw-semibold text-dark">{{ u.branch.name }}</span>
                    <small class="text-muted d-block font-monospace fs-11">{{ u.branch.code }}</small>
                  </div>
                  <span v-else class="text-muted fst-italic">Akses Global (Pusat)</span>
                </td>
                <td>{{ u.phone || '-' }}</td>
                <td class="text-center">
                  <span :class="['badge', u.is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger']">
                    {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                  </span>
                </td>
                <td class="text-center">
                  <div class="d-flex justify-content-center gap-1">
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="openModal(u)" title="Edit Akun">
                      <i class="mdi mdi-pencil-outline"></i>
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-danger"
                      @click="deleteUser(u)"
                      :disabled="Number(u.id) === Number(authStore.user?.id)"
                      title="Hapus Akun"
                    >
                      <i class="mdi mdi-trash-can-outline"></i>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL TAMBAH / EDIT KARYAWAN -->
    <div v-if="showModal" class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0, 0, 0, 0.5);">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
          <div class="modal-header border-bottom py-3">
            <h5 class="modal-title fw-bold text-dark">
              {{ editingUser ? 'Edit Akun Karyawan' : 'Tambah Karyawan Baru' }}
            </h5>
            <button type="button" class="btn-close" @click="showModal = false"></button>
          </div>
          <form @submit.prevent="saveUser">
            <div class="modal-body p-4">
              <div class="mb-3">
                <label class="form-label fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" class="form-control" v-model="form.name" required placeholder="Contoh: Rina Wijaya" />
              </div>

              <div class="row g-2 mb-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Email Login <span class="text-danger">*</span></label>
                  <input type="email" class="form-control" v-model="form.email" required placeholder="nama@pos.com" />
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">No. Telepon</label>
                  <input type="text" class="form-control" v-model="form.phone" placeholder="0812..." />
                </div>
              </div>

              <div class="row g-2 mb-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Role Hak Akses <span class="text-danger">*</span></label>
                  <select class="form-select" v-model="form.role" required>
                    <option value="branch_cashier">Kasir Cabang</option>
                    <option value="central_warehouse">Gudang Pusat</option>
                    <option value="super_admin">Super Admin (Owner)</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">
                    Penempatan Cabang
                    <span v-if="form.role !== 'super_admin'" class="text-danger">*</span>
                  </label>
                  <select
                    class="form-select"
                    v-model="form.branch_id"
                    :required="form.role !== 'super_admin'"
                  >
                    <option :value="null">
                      {{ form.role === 'super_admin' ? '-- Global (Tanpa Cabang) --' : '-- Pilih Cabang --' }}
                    </option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">
                      {{ b.name }} ({{ b.code }})
                    </option>
                  </select>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">
                  Password
                  <span v-if="!editingUser" class="text-danger">*</span>
                </label>
                <input
                  type="password"
                  class="form-control"
                  v-model="form.password"
                  :required="!editingUser"
                  minlength="6"
                  :placeholder="editingUser ? 'Kosongkan jika tidak ingin mengganti password' : 'Minimal 6 karakter'"
                />
              </div>

              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="userActiveSwitch" v-model="form.is_active" />
                <label class="form-check-label fw-semibold" for="userActiveSwitch">
                  Akun Aktif (Diizinkan Login)
                </label>
              </div>
            </div>

            <div class="modal-footer bg-light border-top py-2 px-4">
              <button type="button" class="btn btn-light border" @click="showModal = false">Batal</button>
              <button type="submit" class="btn btn-primary fw-semibold" :disabled="submitting">
                <span v-if="submitting" class="spinner-border spinner-border-sm me-1"></span>
                <span>{{ editingUser ? 'Simpan Perubahan' : 'Daftarkan Akun' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

  </AdminLayout>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../api/axios';
import AdminLayout from '../../layouts/AdminLayout.vue';
import { useAuthStore } from '../../stores/auth';

const authStore = useAuthStore();

const users = ref([]);
const branches = ref([]);
const loading = ref(false);
const submitting = ref(false);

const alertMessage = ref('');
const alertType = ref('success');

const filters = reactive({
  search: '',
  role: '',
  branch_id: '',
});

const showModal = ref(false);
const editingUser = ref(null);
const form = reactive({
  name: '',
  email: '',
  phone: '',
  role: 'branch_cashier',
  branch_id: null,
  password: '',
  is_active: true,
});

let searchTimer = null;
function handleSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    fetchUsers();
  }, 350);
}

async function fetchUsers() {
  loading.value = true;
  try {
    const params = {};
    if (filters.search) params.search = filters.search;
    if (filters.role) params.role = filters.role;
    if (filters.branch_id) params.branch_id = filters.branch_id;

    const res = await api.get('/users', { params });
    users.value = res.data.data || [];
  } catch (err) {
    showAlert('Gagal memuat data karyawan.', 'danger');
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

function openModal(user = null) {
  editingUser.value = user;
  if (user) {
    form.name = user.name;
    form.email = user.email;
    form.phone = user.phone || '';
    form.role = user.role;
    form.branch_id = user.branch_id || null;
    form.password = '';
    form.is_active = Boolean(user.is_active);
  } else {
    form.name = '';
    form.email = '';
    form.phone = '';
    form.role = 'branch_cashier';
    form.branch_id = branches.value.find((b) => !b.is_central_warehouse)?.id || null;
    form.password = '';
    form.is_active = true;
  }
  showModal.value = true;
}

async function saveUser() {
  submitting.value = true;
  try {
    const payload = { ...form };
    if (editingUser.value && !payload.password) {
      delete payload.password;
    }

    if (editingUser.value) {
      const res = await api.put(`/users/${editingUser.value.id}`, payload);
      showAlert(res.data.message || 'Akun karyawan diperbarui.', 'success');
    } else {
      const res = await api.post('/users', payload);
      showAlert(res.data.message || 'Akun karyawan ditambahkan.', 'success');
    }
    showModal.value = false;
    fetchUsers();
  } catch (err) {
    const errors = err.response?.data?.errors;
    const firstError = errors ? Object.values(errors).flat()[0] : null;
    showAlert(firstError || err.response?.data?.message || 'Gagal menyimpan data karyawan.', 'danger');
  } finally {
    submitting.value = false;
  }
}

async function deleteUser(user) {
  if (!confirm(`Hapus akun '${user.name}' (${user.email})?`)) return;
  try {
    const res = await api.delete(`/users/${user.id}`);
    showAlert(res.data.message || 'Akun dihapus.', 'success');
    fetchUsers();
  } catch (err) {
    showAlert(err.response?.data?.message || 'Gagal menghapus akun karyawan.', 'danger');
  }
}

function roleText(role) {
  switch (role) {
    case 'super_admin':
      return 'Super Admin (Owner)';
    case 'central_warehouse':
      return 'Gudang Pusat';
    case 'branch_cashier':
      return 'Kasir Cabang';
    default:
      return role;
  }
}

function roleBadgeClass(role) {
  switch (role) {
    case 'super_admin':
      return 'bg-primary text-white';
    case 'central_warehouse':
      return 'bg-info text-white';
    case 'branch_cashier':
      return 'bg-success-subtle text-success';
    default:
      return 'bg-secondary-subtle text-secondary';
  }
}

function showAlert(msg, type = 'success') {
  alertMessage.value = msg;
  alertType.value = type;
  setTimeout(() => {
    alertMessage.value = '';
  }, 4500);
}

onMounted(() => {
  fetchBranches();
  fetchUsers();
});
</script>
