<template>
  <div
    v-if="show"
    class="modal fade show d-block"
    tabindex="-1"
    style="background-color: rgba(0, 0, 0, 0.6);"
  >
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden">
        <div class="modal-header bg-primary text-white py-3">
          <div>
            <h5 class="modal-title fw-bold text-white mb-0">
              <i class="mdi mdi-camera-iris me-2"></i> Scanner Barcode &amp; QR Kamera
            </h5>
            <small class="text-white-50 fs-11">
              Arahkan barcode produk (EAN-13, Code 128, QR) ke kotak kamera
            </small>
          </div>
          <button type="button" class="btn-close btn-close-white" @click="closeModal"></button>
        </div>

        <div class="modal-body p-3">
          <!-- Pilih Kamera -->
          <div v-if="cameras.length > 1" class="mb-2">
            <label class="form-label fs-12 fw-semibold text-muted mb-1">Pilih Perangkat Kamera:</label>
            <select
              class="form-select form-select-sm"
              v-model="selectedCameraId"
              @change="restartCamera"
            >
              <option v-for="cam in cameras" :key="cam.id" :value="cam.id">
                {{ cam.label || `Kamera ${cam.id}` }}
              </option>
            </select>
          </div>

          <!-- Area Viewfinder Kamera -->
          <div class="position-relative bg-dark rounded-3 overflow-hidden mb-3" style="min-height: 250px;">
            <div :id="scannerElementId" class="w-100"></div>

            <div
              v-if="initializing"
              class="position-absolute top-50 start-50 translate-middle text-center text-white"
            >
              <div class="spinner-border text-light mb-2"></div>
              <div class="fs-12">Mengakses kamera perangkat...</div>
            </div>
          </div>

          <!-- Pesan Error Kamera / Info -->
          <div v-if="cameraError" class="alert alert-warning py-2 px-3 fs-12 mb-3">
            <i class="mdi mdi-camera-off-outline me-1"></i>
            {{ cameraError }}
          </div>

          <!-- Hasil Terakhir -->
          <div v-if="lastScanned" class="alert alert-success py-2 px-3 fs-12 mb-3 d-flex align-items-center justify-content-between">
            <span>
              <i class="mdi mdi-barcode-scan me-1"></i>
              Terdeteksi: <strong class="font-monospace">{{ lastScanned }}</strong>
            </span>
            <span class="badge bg-success">OK</span>
          </div>

          <!-- Opsi Mode & Fallback Scan Gambar / Uji Kode -->
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="form-check form-switch mb-0">
              <input
                class="form-check-input"
                type="checkbox"
                id="continuousScanSwitch"
                v-model="continuousMode"
              />
              <label class="form-check-label fs-12 fw-semibold" for="continuousScanSwitch">
                Scan berkelanjutan (kamera tetap terbuka)
              </label>
            </div>

            <label class="btn btn-sm btn-outline-primary mb-0 cursor-pointer">
              <i class="mdi mdi-image-search-outline me-1"></i> Scan dari Gambar
              <input type="file" accept="image/*" class="d-none" @change="handleFileScan" />
            </label>
          </div>

          <!-- Fallback Simulasi Jika PC Tanpa Webcam -->
          <div class="border-top pt-2">
            <label class="form-label fs-11 text-muted mb-1">
              Tidak ada webcam? Uji input kode barcode manual di sini:
            </label>
            <div class="input-group input-group-sm">
              <input
                type="text"
                class="form-control font-monospace"
                v-model="manualCode"
                @keydown.enter.prevent="submitManualCode"
                placeholder="Contoh: 8991001001 atau TSH-BLK-M"
              />
              <button
                type="button"
                class="btn btn-secondary"
                @click="submitManualCode"
                :disabled="!manualCode.trim()"
              >
                Kirim Kode
              </button>
            </div>
          </div>
        </div>

        <div class="modal-footer bg-light py-2 px-3">
          <button type="button" class="btn btn-light border btn-sm" @click="closeModal">
            Tutup Scanner
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['close', 'detected']);

const scannerElementId = 'pos-camera-barcode-reader';
const cameras = ref([]);
const selectedCameraId = ref('');
const initializing = ref(false);
const cameraError = ref('');
const lastScanned = ref('');
const continuousMode = ref(false);
const manualCode = ref('');

let html5Qr = null;
let lastScanTimestamp = 0;
let lastScannedCode = '';

const supportedFormats = [
  Html5QrcodeSupportedFormats.EAN_13,
  Html5QrcodeSupportedFormats.EAN_8,
  Html5QrcodeSupportedFormats.CODE_128,
  Html5QrcodeSupportedFormats.CODE_39,
  Html5QrcodeSupportedFormats.UPC_A,
  Html5QrcodeSupportedFormats.UPC_E,
  Html5QrcodeSupportedFormats.QR_CODE,
];

function emitDetected(code) {
  const cleanCode = String(code || '').trim();
  if (!cleanCode) return;

  const now = Date.now();
  // Debounce 1.5 detik agar satu barcode tidak terbaca berulang kali secara tidak sengaja
  if (cleanCode === lastScannedCode && now - lastScanTimestamp < 1500) {
    return;
  }

  lastScannedCode = cleanCode;
  lastScanTimestamp = now;
  lastScanned.value = cleanCode;
  emit('detected', cleanCode);

  if (!continuousMode.value) {
    closeModal();
  }
}

async function startScanner() {
  cameraError.value = '';
  lastScanned.value = '';
  initializing.value = true;

  await nextTick();

  try {
    if (!html5Qr) {
      html5Qr = new Html5Qrcode(scannerElementId, {
        formatsToSupport: supportedFormats,
        verbose: false,
      });
    }

    const devices = await Html5Qrcode.getCameras();
    cameras.value = devices || [];

    if (cameras.value.length === 0) {
      cameraError.value = 'Kamera tidak terdeteksi di perangkat ini. Gunakan scan gambar atau input barcode manual.';
      return;
    }

    if (!selectedCameraId.value) {
      // Utamakan kamera belakang (back / environment) jika tersedia di HP/tablet
      const backCam = cameras.value.find((c) => /back|rear|environment/i.test(c.label));
      selectedCameraId.value = backCam ? backCam.id : cameras.value[0].id;
    }

    await html5Qr.start(
      selectedCameraId.value,
      {
        fps: 10,
        qrbox: { width: 250, height: 140 },
        aspectRatio: 1.5,
      },
      (decodedText) => {
        emitDetected(decodedText);
      },
      () => {
        // Frame tanpa barcode terdeteksi diabaikan
      }
    );
  } catch (err) {
    cameraError.value =
      'Gagal mengakses kamera (pastikan izin kamera browser diberikan atau gunakan HTTPS/localhost).';
    console.warn('Barcode camera init error:', err);
  } finally {
    initializing.value = false;
  }
}

async function stopScanner() {
  if (!html5Qr) return;
  try {
    if (html5Qr.isScanning) {
      await html5Qr.stop();
    }
    html5Qr.clear();
  } catch (err) {
    console.warn('Gagal menghentikan kamera scanner:', err);
  }
}

async function restartCamera() {
  await stopScanner();
  await startScanner();
}

async function handleFileScan(event) {
  const file = event.target.files?.[0];
  if (!file) return;
  cameraError.value = '';

  try {
    if (!html5Qr) {
      html5Qr = new Html5Qrcode(scannerElementId, {
        formatsToSupport: supportedFormats,
        verbose: false,
      });
    }
    // Hentikan live stream dulu bila sedang berjalan sebelum scanFile
    if (html5Qr.isScanning) {
      await html5Qr.stop();
    }
    const decodedText = await html5Qr.scanFile(file, true);
    emitDetected(decodedText);
  } catch (err) {
    cameraError.value = 'Tidak ditemukan barcode/QR yang terbaca pada gambar tersebut.';
  } finally {
    event.target.value = '';
  }
}

function submitManualCode() {
  if (!manualCode.value.trim()) return;
  emitDetected(manualCode.value.trim());
  manualCode.value = '';
}

async function closeModal() {
  await stopScanner();
  emit('close');
}

watch(
  () => props.show,
  async (val) => {
    if (val) {
      await startScanner();
    } else {
      await stopScanner();
    }
  }
);

onBeforeUnmount(async () => {
  await stopScanner();
  html5Qr = null;
});
</script>
