<template>
  <PosLayout :branch-name="activeBranch?.name">
    <div class="row h-100 g-3">

      <!-- LEFT COLUMN: SEARCH BARCODE, CATEGORY FILTER & PRODUCT CATALOG -->
      <div class="col-lg-7 col-xl-8 d-flex flex-column h-100 overflow-hidden">

        <!-- Search & Branch Selector Card -->
        <div class="card shadow-sm border-0 mb-3 rounded-3 flex-shrink-0">
          <div class="card-body p-3">
            <div class="row g-2 align-items-center">
              <div :class="authStore.isSuperAdmin ? 'col-md-8' : 'col-12'">
                <div class="input-group">
                  <span class="input-group-text bg-white border-end-0">
                    <i class="mdi mdi-barcode-scan fs-20 text-primary"></i>
                  </span>
                  <input
                    ref="searchInputRef"
                    type="text"
                    class="form-control form-control-lg border-start-0 ps-0 fs-14"
                    v-model="searchQuery"
                    @keydown.enter.prevent="handleBarcodeOrSearchEnter"
                    placeholder="Scan barcode fisik atau ketik nama barang / SKU (Tekan F2)..."
                    autofocus
                  />
                  <button
                    v-if="searchQuery"
                    class="btn btn-light border border-start-0 text-muted"
                    type="button"
                    @click="clearSearch"
                    title="Bersihkan pencarian"
                  >
                    <i class="mdi mdi-close"></i>
                  </button>
                  <button
                    class="btn btn-outline-primary px-3 fw-semibold d-flex align-items-center gap-1"
                    type="button"
                    @click="openScannerModal"
                    title="Buka Kamera Barcode Scanner (F4)"
                  >
                    <i class="mdi mdi-camera-outline fs-17"></i>
                    <span class="d-none d-md-inline fs-13">Kamera</span>
                  </button>
                  <button
                    class="btn btn-primary px-3 fw-semibold"
                    type="button"
                    @click="fetchCatalog"
                    :disabled="loadingCatalog"
                    title="Sinkronkan ulang stok cabang"
                  >
                    <i :class="['mdi mdi-refresh fs-16', loadingCatalog ? 'mdi-spin' : '']"></i>
                  </button>
                </div>
                <div class="d-flex align-items-center justify-content-between mt-1 px-1">
                  <small class="text-muted fs-11">
                    <i class="mdi mdi-usb-port text-success me-1"></i>
                    Scanner USB (Keyboard-Wedge) aktif otomatis • Tekan <kbd>F4</kbd> untuk kamera
                  </small>
                </div>
              </div>

              <!-- Dropdown Pilih Cabang Khusus Super Admin -->
              <div v-if="authStore.isSuperAdmin" class="col-md-4">
                <select
                  class="form-select form-select-lg fs-14 fw-semibold"
                  v-model="selectedBranchId"
                  @change="onBranchChange"
                >
                  <option v-for="b in branches" :key="b.id" :value="b.id">
                    {{ b.name }} ({{ b.code }})
                  </option>
                </select>
              </div>
            </div>

            <!-- Category Filter Pills -->
            <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top">
              <button
                type="button"
                :class="['btn btn-sm rounded-pill px-3', selectedCategoryId === '' ? 'btn-primary' : 'btn-light border']"
                @click="selectedCategoryId = ''"
              >
                Semua Kategori ({{ catalog.length }})
              </button>
              <button
                v-for="cat in categories"
                :key="cat.id"
                type="button"
                :class="['btn btn-sm rounded-pill px-3', selectedCategoryId === cat.id ? 'btn-primary' : 'btn-light border']"
                @click="selectedCategoryId = cat.id"
              >
                {{ cat.name }}
              </button>
            </div>
          </div>
        </div>

        <!-- Inline Toast / Alert Feedback -->
        <div
          v-if="toastMessage"
          :class="[
            'alert py-2 px-3 mb-2 border-0 shadow-sm d-flex align-items-center justify-content-between flex-shrink-0 fs-13',
            toastType === 'success' ? 'alert-success' : toastType === 'warning' ? 'alert-warning' : 'alert-danger'
          ]"
        >
          <div>
            <i :class="[toastType === 'success' ? 'mdi mdi-check-circle' : 'mdi mdi-alert-circle', 'me-2']"></i>
            <span>{{ toastMessage }}</span>
          </div>
          <button type="button" class="btn-close btn-sm" @click="toastMessage = ''"></button>
        </div>

        <!-- Catalog Product Cards Grid -->
        <div class="card shadow-sm border-0 flex-grow-1 overflow-hidden rounded-3 d-flex flex-column">
          <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center flex-shrink-0">
            <h6 class="mb-0 fw-bold text-dark fs-14">
              <i class="mdi mdi-package-variant me-1 text-primary"></i>
              Katalog Cabang {{ activeBranch?.name || '' }}
            </h6>
            <span class="badge bg-light text-muted border fs-11">
              Menampilkan {{ filteredVariants.length }} varian
            </span>
          </div>

          <div class="card-body p-3 overflow-auto flex-grow-1">
            <div v-if="loadingCatalog" class="text-center py-5 text-muted">
              <div class="spinner-border text-primary mb-2"></div>
              <p class="mb-0 fs-13">Memuat katalog produk &amp; stok cabang...</p>
            </div>

            <div v-else-if="filteredVariants.length === 0" class="text-center py-5 text-muted">
              <i class="mdi mdi-package-variant-closed-remove fs-40 d-block mb-2 text-secondary"></i>
              <h6 class="fw-bold text-dark mb-1">Produk Tidak Ditemukan</h6>
              <p class="mb-0 fs-13">Coba kata kunci SKU/barcode lain atau ubah filter kategori.</p>
            </div>

            <div v-else class="row g-3">
              <div v-for="v in filteredVariants" :key="v.id" class="col-xl-3 col-md-4 col-sm-6">
                <div
                  :class="[
                    'card border h-100 product-card shadow-sm',
                    remainingStockFor(v) <= 0 ? 'opacity-75 bg-light' : ''
                  ]"
                  @click="handleAddVariant(v)"
                >
                  <div class="card-body p-3 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-1 mb-2">
                      <span class="badge bg-primary-subtle text-primary fs-10 text-truncate" style="max-width: 110px;">
                        {{ v.product?.category?.name || 'Umum' }}
                      </span>
                      <span :class="['badge fs-10', stockBadgeClass(v)]">
                        {{ remainingStockFor(v) > 0 ? `Stok: ${formatNumber(remainingStockFor(v))}` : 'Habis' }}
                      </span>
                    </div>

                    <h6 class="fw-bold mb-0 fs-14 text-dark text-truncate" :title="v.product?.name">
                      {{ v.product?.name }}
                    </h6>
                    <small class="text-muted text-truncate d-block mb-1">{{ v.variant_name }}</small>
                    <small class="text-muted font-monospace fs-11 mb-2 d-block">
                      {{ v.sku }}
                    </small>

                    <div class="mt-auto pt-2 border-top">
                      <div class="d-flex justify-content-between align-items-center">
                        <div>
                          <span class="fw-bold text-primary fs-15 d-block lh-1">
                            {{ formatCurrency(getRetailPrice(v)) }}
                          </span>
                          <small v-if="getWholesaleHint(v)" class="text-success fs-10 fw-semibold">
                            {{ getWholesaleHint(v) }}
                          </small>
                        </div>
                        <button
                          type="button"
                          class="btn btn-sm btn-soft-primary"
                          :disabled="remainingStockFor(v) <= 0"
                          @click.stop="handleAddVariant(v)"
                        >
                          <i class="mdi mdi-plus"></i>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- RIGHT COLUMN: ACTIVE POS CART & CHECKOUT SUMMARY -->
      <div class="col-lg-5 col-xl-4 d-flex flex-column h-100 overflow-hidden">
        <div class="card shadow-sm border-0 flex-grow-1 d-flex flex-column rounded-3 overflow-hidden h-100">
          <!-- Cart Header -->
          <div class="card-header bg-primary text-white py-2 px-3 d-flex justify-content-between align-items-center flex-shrink-0">
            <div class="d-flex align-items-center gap-2">
              <i class="mdi mdi-cart-outline fs-18"></i>
              <h6 class="mb-0 fw-bold text-white fs-14">Keranjang Belanja</h6>
              <span class="badge bg-white text-primary fw-bold fs-11">
                {{ cartStore.totalItemsCount }} Item
              </span>
            </div>
            <button
              type="button"
              class="btn btn-sm btn-outline-light py-0 px-2 fs-11"
              @click="confirmResetCart"
              :disabled="cartStore.items.length === 0"
            >
              <i class="mdi mdi-trash-can-outline me-1"></i> Reset
            </button>
          </div>

          <!-- Customer Name Bar -->
          <div class="bg-light border-bottom px-3 py-2 flex-shrink-0">
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-white">
                <i class="mdi mdi-account-outline text-muted"></i>
              </span>
              <input
                type="text"
                class="form-control"
                v-model="cartStore.customerName"
                placeholder="Nama Pelanggan (Default: Pelanggan Umum)"
              />
            </div>
          </div>

          <!-- Cart Items List -->
          <div class="card-body p-0 flex-grow-1 overflow-auto">
            <div v-if="cartStore.enrichedItems.length === 0" class="text-center py-5 px-3 text-muted">
              <i class="mdi mdi-cart-arrow-down fs-40 d-block mb-2 text-secondary opacity-50"></i>
              <h6 class="fw-semibold text-dark mb-1">Keranjang Masih Kosong</h6>
              <p class="fs-12 mb-0">
                Scan barcode atau klik produk di sebelah kiri untuk memulai transaksi.
              </p>
            </div>

            <div v-else class="divide-y">
              <div
                v-for="(item, idx) in cartStore.enrichedItems"
                :key="`${item.product_variant_id}-${item.unit_id}-${idx}`"
                class="p-2 px-3 border-bottom cart-row"
              >
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                  <div class="overflow-hidden">
                    <div class="fw-bold text-dark fs-13 text-truncate">
                      {{ item.product_name }}
                    </div>
                    <div class="d-flex align-items-center gap-1 flex-wrap fs-11 text-muted">
                      <span>{{ item.variant_name }}</span>
                      <span>•</span>
                      <span class="font-monospace">{{ item.sku }}</span>
                      <span
                        v-if="item.pricing.priceType === 'wholesale'"
                        class="badge bg-success-subtle text-success fs-10 fw-bold"
                      >
                        GROSIR
                      </span>
                    </div>
                  </div>
                  <button
                    type="button"
                    class="btn btn-sm btn-link text-danger p-0"
                    @click="cartStore.removeItem(idx)"
                    title="Hapus baris"
                  >
                    <i class="mdi mdi-close-circle fs-16"></i>
                  </button>
                </div>

                <!-- Qty Stepper, Unit, Item Discount & Line Subtotal -->
                <div class="row g-1 align-items-center mt-1">
                  <div class="col-5">
                    <div class="input-group input-group-sm">
                      <button
                        class="btn btn-outline-secondary px-2"
                        type="button"
                        @click="changeQty(idx, Number(item.quantity) - 1)"
                      >
                        -
                      </button>
                      <input
                        type="number"
                        class="form-control text-center fw-bold px-1"
                        :value="item.quantity"
                        @change="onQtyInput(idx, $event)"
                        min="1"
                      />
                      <button
                        class="btn btn-outline-secondary px-2"
                        type="button"
                        @click="changeQty(idx, Number(item.quantity) + 1)"
                      >
                        +
                      </button>
                    </div>
                  </div>

                  <div class="col-3">
                    <select
                      v-if="item.units.length > 1"
                      class="form-select form-select-sm px-1 fs-11"
                      :value="item.unit_id"
                      @change="changeUnit(idx, $event.target.value)"
                    >
                      <option v-for="u in item.units" :key="u.unit_id" :value="u.unit_id">
                        {{ u.short_name }}{{ Number(u.conversion_factor) > 1 ? ` (x${Number(u.conversion_factor)})` : '' }}
                      </option>
                    </select>
                    <span v-else class="badge bg-light text-dark border w-100 py-1 fs-11">
                      {{ item.pricing.unitName }}
                    </span>
                  </div>

                  <div class="col-4 text-end">
                    <div class="fw-bold text-primary fs-13">
                      {{ formatCurrency(item.pricing.lineSubtotal) }}
                    </div>
                    <small class="text-muted fs-10 d-block">
                      @ {{ formatCurrency(item.pricing.unitPrice) }}
                    </small>
                  </div>
                </div>

                <!-- Per-item Discount Row -->
                <div class="d-flex align-items-center justify-content-between mt-1 pt-1">
                  <small class="text-muted fs-11">Diskon per unit (Rp):</small>
                  <input
                    type="number"
                    class="form-control form-control-sm text-end fs-11 py-0"
                    style="max-width: 110px;"
                    :value="item.discount_per_item"
                    @input="cartStore.updateItemDiscount(idx, $event.target.value)"
                    min="0"
                    placeholder="0"
                  />
                </div>
              </div>
            </div>
          </div>

          <!-- Cart Totals & Pay Button -->
          <div class="card-footer bg-light p-3 border-top flex-shrink-0">
            <div class="d-flex justify-content-between mb-1 fs-13">
              <span class="text-muted">Subtotal Item:</span>
              <span class="fw-semibold">{{ formatCurrency(cartStore.subtotal) }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2 fs-13">
              <span class="text-muted">Diskon Nota (Rp):</span>
              <input
                type="number"
                class="form-control form-control-sm text-end text-danger fw-semibold"
                style="max-width: 130px;"
                v-model.number="cartStore.invoiceDiscount"
                min="0"
                :max="cartStore.subtotal"
              />
            </div>
            <div class="d-flex justify-content-between align-items-center mb-3 pt-2 border-top">
              <span class="fs-15 fw-bold text-dark">TOTAL TAGIHAN:</span>
              <span class="fs-20 fw-bold text-success">{{ formatCurrency(cartStore.finalAmount) }}</span>
            </div>
            <button
              type="button"
              class="btn btn-success w-100 py-2 fs-15 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2"
              :disabled="cartStore.items.length === 0 || cartStore.submitting"
              @click="openPaymentModal"
            >
              <i class="mdi mdi-cash-check fs-20"></i>
              <span>PROSES BAYAR (F8)</span>
            </button>
          </div>
        </div>
      </div>

    </div>

    <!-- MODAL 1: PEMBAYARAN KASIR -->
    <div v-if="showPaymentModal" class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.55);">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
          <div class="modal-header bg-primary text-white py-3">
            <h5 class="modal-title fw-bold text-white">
              <i class="mdi mdi-cash-register me-2"></i> Pembayaran Transaksi POS
            </h5>
            <button type="button" class="btn-close btn-close-white" @click="closePaymentModal"></button>
          </div>
          <form @submit.prevent="submitTransaction">
            <div class="modal-body p-4">

              <div class="bg-light rounded-3 p-3 text-center mb-3 border">
                <small class="text-muted text-uppercase fw-semibold d-block">Total Yang Harus Dibayar</small>
                <h2 class="fw-bold text-success mb-0">{{ formatCurrency(cartStore.finalAmount) }}</h2>
                <small class="text-muted fs-12">
                  {{ cartStore.totalItemsCount }} Item • {{ cartStore.customerName || 'Pelanggan Umum' }}
                </small>
              </div>

              <!-- Metode Pembayaran -->
              <div class="mb-3">
                <label class="form-label fw-semibold fs-13">Metode Pembayaran</label>
                <div class="row g-2">
                  <div v-for="m in paymentMethods" :key="m.value" class="col-3">
                    <button
                      type="button"
                      :class="[
                        'btn w-100 py-2 fs-12 fw-semibold',
                        cartStore.paymentMethod === m.value ? 'btn-primary' : 'btn-outline-secondary'
                      ]"
                      @click="selectPaymentMethod(m.value)"
                    >
                      <i :class="[m.icon, 'd-block fs-18 mb-1']"></i>
                      {{ m.label }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- Nominal Tunai & Kembalian -->
              <div v-if="cartStore.paymentMethod === 'cash'">
                <div class="mb-2">
                  <label class="form-label fw-semibold fs-13">Nominal Uang Diterima (Rp)</label>
                  <input
                    ref="cashInputRef"
                    type="number"
                    class="form-control form-control-lg fw-bold text-end fs-20 text-primary"
                    v-model.number="cartStore.paidAmount"
                    min="0"
                    required
                  />
                </div>

                <!-- Tombol Nominal Cepat -->
                <div class="d-flex flex-wrap gap-1 mb-3">
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-success fw-semibold"
                    @click="cartStore.paidAmount = cartStore.finalAmount"
                  >
                    Uang Pas
                  </button>
                  <button
                    v-for="preset in [20000, 50000, 100000, 200000, 500000]"
                    :key="preset"
                    type="button"
                    class="btn btn-sm btn-light border"
                    @click="cartStore.paidAmount = preset"
                  >
                    {{ formatCurrency(preset) }}
                  </button>
                </div>

                <div
                  :class="[
                    'p-3 rounded-3 d-flex justify-content-between align-items-center',
                    cartStore.isPaymentSufficient ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'
                  ]"
                >
                  <span class="fw-bold fs-14">
                    {{ cartStore.isPaymentSufficient ? 'Uang Kembalian:' : 'Pembayaran Kurang:' }}
                  </span>
                  <span class="fw-bold fs-20">
                    {{
                      cartStore.isPaymentSufficient
                        ? formatCurrency(cartStore.changeAmount)
                        : formatCurrency(cartStore.finalAmount - Number(cartStore.paidAmount || 0))
                    }}
                  </span>
                </div>
              </div>

              <div v-else class="alert alert-info py-2 px-3 fs-13 mb-3">
                <i class="mdi mdi-information-outline me-1"></i>
                Pembayaran non-tunai (<strong>{{ cartStore.paymentMethod.toUpperCase() }}</strong>) akan dicatat sesuai total tagihan
                <strong>{{ formatCurrency(cartStore.finalAmount) }}</strong>.
              </div>

              <div class="mt-3">
                <label class="form-label fw-semibold fs-12 text-muted">Catatan Transaksi (Opsional)</label>
                <input
                  type="text"
                  class="form-control form-control-sm"
                  v-model="cartStore.notes"
                  placeholder="Contoh: Ref QRIS / No. Kartu..."
                />
              </div>

              <!-- Opsi Cetak Struk Otomatis -->
              <div class="mt-3 p-2 px-3 bg-light rounded-3 border d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="form-check form-switch mb-0">
                  <input
                    class="form-check-input"
                    type="checkbox"
                    id="autoPrintSwitch"
                    v-model="autoPrintReceipt"
                  />
                  <label class="form-check-label fs-12 fw-semibold" for="autoPrintSwitch">
                    Auto-cetak struk setelah bayar
                  </label>
                </div>
                <select
                  class="form-select form-select-sm w-auto fs-12"
                  v-model="receiptSize"
                  title="Ukuran Kertas Struk"
                >
                  <option value="80mm">Thermal 80mm</option>
                  <option value="58mm">Thermal 58mm</option>
                </select>
              </div>

              <div v-if="checkoutError" class="alert alert-danger py-2 px-3 mt-3 mb-0 fs-13">
                {{ checkoutError }}
              </div>
            </div>
            <div class="modal-footer bg-light border-top py-2 px-4">
              <button type="button" class="btn btn-light" @click="closePaymentModal">Batal (ESC)</button>
              <button
                type="submit"
                class="btn btn-success fw-bold px-4"
                :disabled="!cartStore.isPaymentSufficient || cartStore.submitting"
              >
                <span v-if="cartStore.submitting" class="spinner-border spinner-border-sm me-1"></span>
                <span>Selesaikan &amp; Simpan Transaksi</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- MODAL 2: TRANSAKSI BERHASIL (RINGKASAN & CETAK NOTA) -->
    <div v-if="showSuccessModal && lastSale" class="modal fade show d-block" tabindex="-1" style="background-color: rgba(0,0,0,0.55);">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
          <div class="modal-body p-4 text-center">
            <div class="avatar-md mx-auto mb-3">
              <span class="avatar-title bg-success-subtle text-success rounded-circle fs-36 p-3 d-inline-flex">
                <i class="mdi mdi-check-decagram"></i>
              </span>
            </div>
            <h4 class="fw-bold text-dark mb-1">Transaksi Berhasil!</h4>
            <p class="text-muted fs-13 mb-3">
              Stok cabang telah dipotong secara real-time &amp; dicatat pada Kartu Stok.
            </p>

            <div class="bg-light rounded-3 p-3 text-start mb-3 fs-13 border">
              <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">No. Invoice:</span>
                <span class="fw-bold font-monospace text-primary">{{ lastSale.invoice_number }}</span>
              </div>
              <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Cabang:</span>
                <span class="fw-semibold">{{ lastSale.branch?.name }}</span>
              </div>
              <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Metode Bayar:</span>
                <span class="badge bg-primary-subtle text-primary text-uppercase">{{ lastSale.payment_method }}</span>
              </div>
              <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Total Tagihan:</span>
                <span class="fw-bold">{{ formatCurrency(lastSale.final_amount) }}</span>
              </div>
              <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Dibayar:</span>
                <span>{{ formatCurrency(lastSale.paid_amount) }}</span>
              </div>
              <div class="d-flex justify-content-between pt-2 border-top">
                <span class="fw-bold text-success">Kembalian:</span>
                <span class="fw-bold fs-16 text-success">{{ formatCurrency(lastSale.change_amount) }}</span>
              </div>
            </div>

            <!-- Pilihan Ukuran & Tombol Cetak Nota / PDF -->
            <div class="bg-light border rounded-3 p-2 mb-3">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-2 px-1">
                <small class="fw-semibold text-muted fs-12">Format Cetak Nota:</small>
                <div class="btn-group btn-group-sm" role="group">
                  <button
                    type="button"
                    :class="['btn', receiptSize === '58mm' ? 'btn-primary' : 'btn-outline-secondary']"
                    @click="receiptSize = '58mm'"
                  >
                    58mm
                  </button>
                  <button
                    type="button"
                    :class="['btn', receiptSize === '80mm' ? 'btn-primary' : 'btn-outline-secondary']"
                    @click="receiptSize = '80mm'"
                  >
                    80mm
                  </button>
                  <button
                    type="button"
                    :class="['btn', receiptSize === 'a4' ? 'btn-primary' : 'btn-outline-secondary']"
                    @click="receiptSize = 'a4'"
                  >
                    A4 (PDF)
                  </button>
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2 justify-content-center">
                <button
                  v-if="receiptSize !== 'a4'"
                  type="button"
                  class="btn btn-sm btn-primary d-flex align-items-center gap-1"
                  @click="handlePrintThermal(lastSale)"
                >
                  <i class="mdi mdi-printer-pos-outline fs-15"></i>
                  <span>Cetak Struk ({{ receiptSize }})</span>
                </button>
                <button
                  type="button"
                  class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1"
                  :disabled="pdfLoading"
                  @click="handlePdfReceipt(lastSale, false)"
                >
                  <i class="mdi mdi-file-pdf-box fs-15"></i>
                  <span>Preview PDF</span>
                </button>
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"
                  :disabled="pdfLoading"
                  @click="handlePdfReceipt(lastSale, true)"
                >
                  <i class="mdi mdi-download fs-15"></i>
                  <span>Unduh PDF</span>
                </button>
              </div>
            </div>

            <div class="d-flex gap-2 justify-content-center">
              <router-link to="/sales" class="btn btn-outline-primary">
                <i class="mdi mdi-receipt-text-outline me-1"></i> Riwayat Nota
              </router-link>
              <button
                ref="newTxBtnRef"
                type="button"
                class="btn btn-success fw-semibold px-4"
                @click="closeSuccessModal"
              >
                <i class="mdi mdi-plus-circle-outline me-1"></i> Transaksi Baru
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL 3: KAMERA BARCODE SCANNER (HTML5-QRCODE) -->
    <BarcodeScannerModal
      :show="showScannerModal"
      @close="closeScannerModal"
      @detected="handleCameraDetected"
    />

  </PosLayout>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import api from '../../api/axios';
import BarcodeScannerModal from '../../components/pos/BarcodeScannerModal.vue';
import { useUsbBarcodeScanner } from '../../composables/useUsbBarcodeScanner';
import PosLayout from '../../layouts/PosLayout.vue';
import { useAlertStore } from '../../stores/alert';
import { useAuthStore } from '../../stores/auth';
import { useCartStore } from '../../stores/cart';
import { fetchReceiptPdf, printThermalReceipt } from '../../utils/receipt';

const authStore = useAuthStore();
const cartStore = useCartStore();
const alertStore = useAlertStore();

const catalog = ref([]);
const branches = ref([]);
const categories = ref([]);
const activeBranch = ref(null);
const selectedBranchId = ref(authStore.user?.branch_id || null);
const selectedCategoryId = ref('');
const searchQuery = ref('');

const loadingCatalog = ref(false);
const toastMessage = ref('');
const toastType = ref('success');

const showPaymentModal = ref(false);
const showSuccessModal = ref(false);
const showScannerModal = ref(false);
const checkoutError = ref('');
const lastSale = ref(null);
const pdfLoading = ref(false);

const receiptSize = ref(localStorage.getItem('pos_receipt_size') || '80mm');
const autoPrintReceipt = ref(localStorage.getItem('pos_auto_print') === 'true');

watch(receiptSize, (val) => localStorage.setItem('pos_receipt_size', val));
watch(autoPrintReceipt, (val) => localStorage.setItem('pos_auto_print', String(val)));

// USB Hardware Barcode Scanner Listener (ketika kursor sedang tidak di input text)
useUsbBarcodeScanner({
  onScan: (code) => processBarcodeScan(code, { clearSearch: false }),
  isSuspended: () => showPaymentModal.value || showSuccessModal.value || showScannerModal.value,
});

const searchInputRef = ref(null);
const cashInputRef = ref(null);
const newTxBtnRef = ref(null);

const paymentMethods = [
  { value: 'cash', label: 'Tunai', icon: 'mdi mdi-cash' },
  { value: 'qris', label: 'QRIS', icon: 'mdi mdi-qrcode-scan' },
  { value: 'transfer', label: 'Transfer', icon: 'mdi mdi-bank-transfer' },
  { value: 'debit', label: 'Debit', icon: 'mdi mdi-credit-card-outline' },
];

const filteredVariants = computed(() => {
  const kw = searchQuery.value.trim().toLowerCase();
  return catalog.value.filter((v) => {
    if (selectedCategoryId.value && Number(v.product?.category_id) !== Number(selectedCategoryId.value)) {
      return false;
    }
    if (!kw) return true;

    const pName = (v.product?.name || '').toLowerCase();
    const vName = (v.variant_name || '').toLowerCase();
    const sku = (v.sku || '').toLowerCase();
    const barcode = (v.barcode || '').toLowerCase();

    return pName.includes(kw) || vName.includes(kw) || sku.includes(kw) || barcode.includes(kw);
  });
});

function remainingStockFor(variant) {
  const stockQty = Number(variant.branch_stock?.quantity || 0);
  const inCartBaseQty = cartStore.getReservedBaseQtyForVariant(variant.id);
  return Math.max(0, Number((stockQty - inCartBaseQty).toFixed(2)));
}

function stockBadgeClass(variant) {
  const rem = remainingStockFor(variant);
  const minAlert = Number(variant.branch_stock?.min_stock_alert || 10);
  if (rem <= 0) return 'bg-danger text-white';
  if (rem <= minAlert) return 'bg-warning text-dark';
  return 'bg-success-subtle text-success';
}

function getRetailPrice(variant) {
  const prices = variant.prices || [];
  const retail = prices.find((p) => p.price_type === 'retail') || prices[0];
  return retail ? Number(retail.selling_price) : 0;
}

function getWholesaleHint(variant) {
  const prices = variant.prices || [];
  const wholesale = prices.find((p) => p.price_type === 'wholesale');
  if (!wholesale) return '';
  return `Grosir ≥${wholesale.min_quantity}: ${formatCurrency(wholesale.selling_price)}`;
}

async function fetchInitialData() {
  try {
    const [catRes, brRes] = await Promise.all([
      api.get('/categories'),
      api.get('/branches'),
    ]);
    categories.value = catRes.data.data || [];
    branches.value = (brRes.data.data || []).filter((b) => b.is_active);

    if (authStore.isBranchCashier) {
      selectedBranchId.value = authStore.user?.branch_id;
    } else if (!selectedBranchId.value && branches.value.length > 0) {
      const storeBranch = branches.value.find((b) => !b.is_central_warehouse) || branches.value[0];
      selectedBranchId.value = storeBranch.id;
    }

    if (selectedBranchId.value) {
      cartStore.setBranch(selectedBranchId.value);
      await fetchCatalog();
    }
  } catch (err) {
    showToast('Gagal memuat data awal POS.', 'danger');
  }
}

async function fetchCatalog() {
  if (!selectedBranchId.value) return;
  loadingCatalog.value = true;
  try {
    const res = await api.get('/pos/catalog', {
      params: { branch_id: selectedBranchId.value },
    });
    activeBranch.value = res.data.branch;
    catalog.value = res.data.data || [];
  } catch (err) {
    showToast(err.response?.data?.message || 'Gagal memuat katalog stok cabang.', 'danger');
  } finally {
    loadingCatalog.value = false;
  }
}

function onBranchChange() {
  cartStore.setBranch(selectedBranchId.value);
  fetchCatalog();
}

function handleAddVariant(variant) {
  const result = cartStore.addVariant(variant);
  if (!result.success) {
    showToast(result.message, 'warning');
  }
}

function processBarcodeScan(rawCode, { clearSearch = true, allowFilteredFallback = false } = {}) {
  const kw = String(rawCode || '').trim().toLowerCase();
  if (!kw) return;

  // Prioritaskan kecocokan exact barcode atau exact SKU
  let matched = catalog.value.find(
    (v) =>
      (v.barcode && v.barcode.toLowerCase() === kw) ||
      (v.sku && v.sku.toLowerCase() === kw)
  );

  if (!matched && allowFilteredFallback && filteredVariants.value.length === 1) {
    matched = filteredVariants.value[0];
  }

  if (matched) {
    const result = cartStore.addVariant(matched);
    if (result.success) {
      showToast(`Scan berhasil: ${matched.product?.name} (${matched.variant_name})`, 'success');
      if (clearSearch) searchQuery.value = '';
    } else {
      showToast(result.message, 'warning');
      if (clearSearch) searchInputRef.value?.select();
    }
  } else {
    showToast(`Barcode / SKU "${rawCode}" tidak ditemukan di katalog cabang.`, 'warning');
  }
}

function handleBarcodeOrSearchEnter() {
  processBarcodeScan(searchQuery.value, { clearSearch: true, allowFilteredFallback: true });
}

function openScannerModal() {
  showScannerModal.value = true;
}

function closeScannerModal() {
  showScannerModal.value = false;
  nextTick(() => searchInputRef.value?.focus());
}

function handleCameraDetected(code) {
  processBarcodeScan(code, { clearSearch: false, allowFilteredFallback: false });
}

function clearSearch() {
  searchQuery.value = '';
  searchInputRef.value?.focus();
}

function changeQty(idx, nextQty) {
  const res = cartStore.updateItemQuantity(idx, nextQty);
  if (!res.success && res.message) {
    showToast(res.message, 'warning');
  }
}

function onQtyInput(idx, event) {
  const val = Number(event.target.value);
  const res = cartStore.updateItemQuantity(idx, val);
  if (!res.success && res.message) {
    showToast(res.message, 'warning');
    event.target.value = cartStore.items[idx]?.quantity || 1;
  }
}

function changeUnit(idx, unitId) {
  const res = cartStore.updateItemUnit(idx, unitId);
  if (!res.success && res.message) {
    showToast(res.message, 'warning');
  }
}

function confirmResetCart() {
  if (cartStore.items.length === 0) return;
  if (confirm('Kosongkan seluruh item di keranjang belanja?')) {
    cartStore.clearCart();
    searchInputRef.value?.focus();
  }
}

async function openPaymentModal() {
  if (cartStore.items.length === 0) return;
  checkoutError.value = '';
  cartStore.paymentMethod = 'cash';
  cartStore.paidAmount = cartStore.finalAmount;
  showPaymentModal.value = true;

  await nextTick();
  cashInputRef.value?.focus();
  cashInputRef.value?.select();
}

function closePaymentModal() {
  showPaymentModal.value = false;
  nextTick(() => searchInputRef.value?.focus());
}

async function selectPaymentMethod(method) {
  cartStore.paymentMethod = method;
  if (method === 'cash') {
    cartStore.paidAmount = cartStore.finalAmount;
    await nextTick();
    cashInputRef.value?.focus();
    cashInputRef.value?.select();
  } else {
    cartStore.paidAmount = cartStore.finalAmount;
  }
}

async function submitTransaction() {
  checkoutError.value = '';
  const result = await cartStore.submitCheckout();

  if (result.success) {
    lastSale.value = result.data;
    showPaymentModal.value = false;
    showSuccessModal.value = true;

    // Segarkan katalog stok cabang & status alert safety stock secara paralel
    fetchCatalog();
    alertStore.fetchSummaryPreview();

    if (autoPrintReceipt.value) {
      const thermalSize = receiptSize.value === '58mm' ? '58mm' : '80mm';
      printThermalReceipt(result.data, thermalSize);
    }

    await nextTick();
    newTxBtnRef.value?.focus();
  } else {
    checkoutError.value = result.message;
  }
}

function handlePrintThermal(sale) {
  const thermalSize = receiptSize.value === '58mm' ? '58mm' : '80mm';
  printThermalReceipt(sale, thermalSize);
}

async function handlePdfReceipt(sale, download = false) {
  if (!sale) return;
  pdfLoading.value = true;
  try {
    await fetchReceiptPdf(sale.id, sale.invoice_number, {
      size: receiptSize.value,
      download,
    });
  } catch (err) {
    showToast('Gagal menghasilkan PDF nota transaksi.', 'danger');
  } finally {
    pdfLoading.value = false;
  }
}

function closeSuccessModal() {
  showSuccessModal.value = false;
  lastSale.value = null;
  nextTick(() => searchInputRef.value?.focus());
}

function handleGlobalKeydown(event) {
  if (event.key === 'F2') {
    event.preventDefault();
    if (!showPaymentModal.value && !showSuccessModal.value && !showScannerModal.value) {
      searchInputRef.value?.focus();
      searchInputRef.value?.select();
    }
  } else if (event.key === 'F4') {
    event.preventDefault();
    if (!showPaymentModal.value && !showSuccessModal.value) {
      showScannerModal.value ? closeScannerModal() : openScannerModal();
    }
  } else if (event.key === 'F8') {
    event.preventDefault();
    if (!showPaymentModal.value && !showSuccessModal.value && !showScannerModal.value && cartStore.items.length > 0) {
      openPaymentModal();
    }
  } else if (event.key === 'Escape') {
    if (showScannerModal.value) {
      event.preventDefault();
      closeScannerModal();
    } else if (showPaymentModal.value) {
      event.preventDefault();
      closePaymentModal();
    } else if (showSuccessModal.value) {
      event.preventDefault();
      closeSuccessModal();
    } else if (searchQuery.value) {
      event.preventDefault();
      clearSearch();
    }
  }
}

function showToast(msg, type = 'success') {
  toastMessage.value = msg;
  toastType.value = type;
  setTimeout(() => {
    if (toastMessage.value === msg) {
      toastMessage.value = '';
    }
  }, 3500);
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
  fetchInitialData();
  window.addEventListener('keydown', handleGlobalKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleGlobalKeydown);
});
</script>

<style scoped>
.product-card {
  transition: transform 0.15s ease, box-shadow 0.15s ease;
  cursor: pointer;
}
.product-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08) !important;
}
.btn-soft-primary {
  background-color: rgba(64, 81, 137, 0.1);
  color: #405189;
  border: none;
}
.btn-soft-primary:hover:not(:disabled) {
  background-color: #405189;
  color: #fff;
}
.cart-row:hover {
  background-color: rgba(64, 81, 137, 0.02);
}
</style>
