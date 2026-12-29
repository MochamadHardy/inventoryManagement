import api from '../api/axios';

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function formatRp(val) {
  return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
}

function formatQty(val) {
  return Number(val || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatDateTime(dt) {
  if (!dt) return '-';
  return new Date(dt).toLocaleString('id-ID', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/**
 * Render HTML struk termal compact 58mm atau 80mm untuk direct browser print.
 */
export function buildThermalReceiptHtml(sale, size = '80mm') {
  const widthCss = size === '58mm' ? '58mm' : '80mm';
  const bodyWidth = size === '58mm' ? '50mm' : '72mm';
  const fontSize = size === '58mm' ? '11px' : '12px';

  const itemsHtml = (sale.items || [])
    .map((item) => {
      const productName = escapeHtml(item.variant?.product?.name || 'Produk');
      const variantName = escapeHtml(item.variant?.variant_name || '');
      const unitShort = escapeHtml(item.unit?.short_name || 'pcs');
      const discountLine =
        Number(item.discount_per_item) > 0
          ? `<div class="muted small">Diskon item: -${formatRp(item.discount_per_item)}/unit</div>`
          : '';

      return `
        <div class="item">
          <div class="bold">${productName}${variantName ? ' - ' + variantName : ''}</div>
          <div class="row">
            <span>${formatQty(item.quantity)} ${unitShort} x ${formatRp(item.unit_price)}</span>
            <span class="bold">${formatRp(item.subtotal)}</span>
          </div>
          ${discountLine}
        </div>
      `;
    })
    .join('');

  const invoiceDiscountRow =
    Number(sale.discount_amount) > 0
      ? `<div class="row"><span>Diskon Nota</span><span>-${formatRp(sale.discount_amount)}</span></div>`
      : '';

  const notesHtml = sale.notes
    ? `<div class="muted small" style="margin-top: 4px;">Catatan: ${escapeHtml(sale.notes)}</div>`
    : '';

  return `
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8" />
      <title>Struk ${escapeHtml(sale.invoice_number)}</title>
      <style>
        @page {
          size: ${widthCss} auto;
          margin: 2mm;
        }
        * { box-sizing: border-box; }
        body {
          font-family: 'Courier New', Courier, monospace;
          font-size: ${fontSize};
          width: ${bodyWidth};
          margin: 0 auto;
          padding: 4px 0;
          color: #000;
          line-height: 1.35;
        }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .muted { color: #333; }
        .small { font-size: 10px; }
        .store-name { font-size: 14px; font-weight: bold; text-transform: uppercase; }
        .divider { border-top: 1px dashed #000; margin: 6px 0; }
        .row {
          display: flex;
          justify-content: space-between;
          gap: 6px;
        }
        .meta { margin: 2px 0; }
        .item { margin-bottom: 5px; }
        .total-box {
          border-top: 1px dashed #000;
          border-bottom: 1px dashed #000;
          padding: 4px 0;
          margin: 4px 0;
          font-size: 13px;
          font-weight: bold;
        }
        .footer {
          text-align: center;
          margin-top: 8px;
          font-size: 10px;
        }
      </style>
    </head>
    <body>
      <div class="center">
        <div class="store-name">${escapeHtml(sale.branch?.name || 'Multi-Branch POS')}</div>
        ${sale.branch?.code ? `<div class="small">[${escapeHtml(sale.branch.code)}]</div>` : ''}
        ${sale.branch?.address ? `<div class="small">${escapeHtml(sale.branch.address)}</div>` : ''}
        ${sale.branch?.phone ? `<div class="small">Telp: ${escapeHtml(sale.branch.phone)}</div>` : ''}
      </div>

      <div class="divider"></div>

      <div class="meta row"><span>No. Nota</span><span class="bold">${escapeHtml(sale.invoice_number)}</span></div>
      <div class="meta row"><span>Tanggal</span><span>${formatDateTime(sale.created_at)}</span></div>
      <div class="meta row"><span>Kasir</span><span>${escapeHtml(sale.cashier?.name || '-')}</span></div>
      <div class="meta row"><span>Pelanggan</span><span>${escapeHtml(sale.customer_name || 'Pelanggan Umum')}</span></div>

      <div class="divider"></div>

      ${itemsHtml}

      <div class="divider"></div>

      <div class="row"><span>Subtotal</span><span>${formatRp(sale.subtotal)}</span></div>
      ${invoiceDiscountRow}
      <div class="row total-box"><span>TOTAL</span><span>${formatRp(sale.final_amount)}</span></div>
      <div class="row"><span>Bayar (${escapeHtml((sale.payment_method || 'cash').toUpperCase())})</span><span>${formatRp(sale.paid_amount)}</span></div>
      <div class="row bold"><span>Kembali</span><span>${formatRp(sale.change_amount)}</span></div>
      ${notesHtml}

      <div class="divider"></div>

      <div class="footer">
        <div class="bold">Terima Kasih Atas Kunjungan Anda!</div>
        <div>Barang yang sudah dibeli tidak dapat ditukar kecuali ada perjanjian.</div>
      </div>
    </body>
    </html>
  `;
}

/**
 * Cetak langsung struk kasir ukuran 58mm atau 80mm melalui iframe tersembunyi (anti-popup blocker).
 */
export function printThermalReceipt(sale, size = '80mm') {
  if (!sale) return;

  const html = buildThermalReceiptHtml(sale, size);
  const iframe = document.createElement('iframe');
  iframe.style.position = 'fixed';
  iframe.style.right = '0';
  iframe.style.bottom = '0';
  iframe.style.width = '0';
  iframe.style.height = '0';
  iframe.style.border = '0';

  document.body.appendChild(iframe);

  const doc = iframe.contentWindow?.document;
  if (!doc) {
    document.body.removeChild(iframe);
    return;
  }

  doc.open();
  doc.write(html);
  doc.close();

  const triggerPrint = () => {
    try {
      iframe.contentWindow.focus();
      iframe.contentWindow.print();
    } finally {
      setTimeout(() => {
        if (iframe.parentNode) {
          iframe.parentNode.removeChild(iframe);
        }
      }, 1500);
    }
  };

  setTimeout(triggerPrint, 250);
}

/**
 * Ambil PDF nota yang di-render oleh DomPDF backend (/api/pos/sales/{id}/receipt-pdf).
 */
export async function fetchReceiptPdf(saleId, invoiceNumber, { size = '80mm', download = false } = {}) {
  const res = await api.get(`/pos/sales/${saleId}/receipt-pdf`, {
    params: {
      size,
      download: download ? 1 : 0,
    },
    responseType: 'blob',
  });

  const blob = new Blob([res.data], { type: 'application/pdf' });
  const blobUrl = URL.createObjectURL(blob);

  if (download) {
    const link = document.createElement('a');
    link.href = blobUrl;
    link.download = `nota-${invoiceNumber || saleId}-${size}.pdf`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(blobUrl), 3000);
  } else {
    window.open(blobUrl, '_blank', 'noopener,noreferrer');
    setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
  }
}
