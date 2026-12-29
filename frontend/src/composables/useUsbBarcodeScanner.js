import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Composable pendeteksi scanner barcode USB fisik (mode keyboard-wedge).
 * Scanner USB mengetik karakter sangat cepat (< 65ms antar tombol) lalu diakhiri Enter,
 * sehingga dapat terdeteksi meskipun kursor sedang tidak berada di kolom input pencarian.
 */
export function useUsbBarcodeScanner({ onScan, isSuspended = () => false, minLength = 4 } = {}) {
  const lastScannedAt = ref(null);
  let buffer = '';
  let lastKeyTime = 0;

  function isEditableTarget(target) {
    if (!target) return false;
    const tag = (target.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
  }

  function handleKeyDown(event) {
    if (isSuspended()) {
      buffer = '';
      return;
    }

    // Jika fokus sudah di input/select/textarea, biarkan input tersebut yang memproses ketikan/Enter
    if (isEditableTarget(event.target)) {
      buffer = '';
      return;
    }

    if (event.ctrlKey || event.altKey || event.metaKey) return;

    const now = Date.now();
    if (now - lastKeyTime > 70) {
      buffer = '';
    }
    lastKeyTime = now;

    if (event.key === 'Enter') {
      if (buffer.length >= minLength) {
        event.preventDefault();
        const scannedCode = buffer.trim();
        buffer = '';
        lastScannedAt.value = new Date();
        if (typeof onScan === 'function') {
          onScan(scannedCode);
        }
      } else {
        buffer = '';
      }
      return;
    }

    if (event.key.length === 1) {
      buffer += event.key;
    }
  }

  onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
  });

  onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown);
  });

  return {
    lastScannedAt,
  };
}
